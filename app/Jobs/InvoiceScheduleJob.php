<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceDraftService;
use App\Services\InvoiceEmailService;
use App\Services\InvoiceIssueService;
use App\Services\InvoicePaymentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;

class InvoiceScheduleJob implements ShouldQueue
{
    use Queueable;

    /**
     * An occurrence is immutable across queued retries.
     */
    public function __construct(private readonly int|null $id = null, private readonly string|null $occurrence = null) {}

    /**
     * Dispatch due rows individually. A locked row and unique occurrence protect issuance.
     */
    public function handle(): void
    {
        $today = Carbon::today('Europe/Prague')->toDateString();
        if ($this->id === null) {
            foreach (DB::table('invoice_schedules')->where('state', 'active')->where('next_on', '<=', $today)->lazyById() as $row) {
                \dispatch(new self(Typer::assertInt($row->id), Typer::assertString($row->next_on)))->afterCommit();
            }

            return;
        }
        DB::transaction(function () use ($today): void {
            $row = DB::table('invoice_schedules')->where('id', $this->id)->where('state', 'active')->where('next_on', $this->occurrence)->where('next_on', '<=', $today)->lockForUpdate()->first();
            if ($row === null) { return; }
            $date = Carbon::parse(Typer::assertString($row->next_on), 'Europe/Prague');
            $frequency = Typer::assertString($row->frequency);
            $anchor = Carbon::parse(Typer::assertString($row->starts_on))->day;
            $next = $date->copy();
            do {
                if ($frequency === 'weekly' || $frequency === 'once') { $next->addWeek(); } else {
                    $next->startOfMonth()->addMonths(match ($frequency){'yearly' => 12,'quarterly' => 3,default => 1});
                    $next->day(\min($anchor, $next->daysInMonth));
                }
            } while ($today >= $next->toDateString());
            $user = User::query()->whereKey(Typer::assertInt($row->user_id))->whereNotNull('email')->firstOrFail();
            $company = $user->companies()->whereKey(Typer::assertInt($row->company_id))->firstOrFail();
            $source = Invoice::query()->where('company_id', $company->getKey())->whereKey(Typer::assertInt($row->invoice_id))->lockForUpdate()->firstOrFail();
            $mode = Typer::assertString($row->mode);
            $result = 'skipped';
            $target = null;
            if (\in_array($source->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true) && $today === $date->toDateString()) {
                if ($mode === 'reminder') {
                    if ($user->getEmailVerifiedAt() !== null && $source->getStatus() === InvoiceStatusEnum::ISSUED && (new InvoicePaymentService())->summary($source)['amount_due'] !== '0.00') {
                        $target = $source;
                        $result = (new InvoiceEmailService())->queueAutomatic($source, $company, $user, Typer::assertNullableString($row->message), true) === null ? 'skipped' : 'queued';
                    }
                } else {
                    $target = (new InvoiceDraftService())->copy($source, $company, $user, $date);
                    $result = 'draft';
                    if ($mode !== 'draft') {
                        $target = (new InvoiceIssueService())->issue($target, $company);
                        $result = 'issued';
                        if ($mode === 'email') {
                            $result = $user->getEmailVerifiedAt() !== null && (new InvoiceEmailService())->queueAutomatic($target, $company, $user, Typer::assertNullableString($row->message)) !== null ? 'queued' : 'unsent';
                        }
                    }
                }
            }
            DB::table('invoice_schedule_runs')->insert(['invoice_schedule_id' => $this->id, 'occurrence' => $this->occurrence, 'invoice_id' => $target?->getKey(), 'result' => $result, 'created_at' => \now(), 'updated_at' => \now()]);
            $done = $frequency === 'once' || ($row->ends_on !== null && $next->toDateString() > Typer::assertString($row->ends_on));
            DB::table('invoice_schedules')->where('id', $this->id)->update(['state' => $done ? 'finished' : 'active', 'next_on' => $next->toDateString(), 'updated_at' => \now()]);
        }, 3);
    }

    /**
     * Pause failed work to prevent repeated automatic sends.
     */
    public function failed(Throwable $error): void
    {
        if ($this->id !== null) {
            DB::table('invoice_schedules')->where('id', $this->id)->where('next_on', $this->occurrence)->where('state', 'active')->update(['state' => 'paused', 'updated_at' => \now()]);
        }
    }
}
