<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoicePaymentService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class ScheduleController
{
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * Maximum number of recent occurrences displayed.
     */
    public const int TAKE = 50;

    /**
     * Only independent, already-issued invoices may serve as templates.
     */
    public function index(Request $request): Response
    {
        $id = $this->activeCompany()->getKey();
        $reminder = $request->is('reminders');
        $sources = Invoice::query()->where('company_id', $id)->where('document_type', 'invoice')->whereIn('status', ['issued', 'paid'])->whereNull('source_proforma_id')->where('currency', 'CZK');
        if ($reminder){
            ['adjusted' => $total,'covered' => $covered] = Resolver::resolve(InvoicePaymentService::class)->balanceExpressions();
            $sources->where('status', 'issued')->whereRaw($total . ' > ' . $covered);
        }
        $schedules = DB::table('invoice_schedules')->where('company_id', $id)->where('user_id', User::mustAuth()->getKey());

        return Inertia::render('invoicing/Schedules', [
            'sources' => $sources->latest('issue_date')->toBase()->get(['id', 'number', 'due_date']),
            'schedules' => (clone $schedules)->latest('id')->get(),
            'history' => DB::table('invoice_schedule_runs')->whereIn('invoice_schedule_id', $schedules->select('id'))->latest('id')->limit(self::TAKE)->get(),
            'source' => $request->integer('invoice'), 'today' => Carbon::today('Europe/Prague')->toDateString(),
            'reminder' => $reminder,
        ]);
    }

    /**
     * Explicitly opt into one recurrence or one reminder relative to the due date.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateRequest($request, [
            'invoice_id' => ['required', 'integer'], 'frequency' => ['required', 'in:weekly,monthly,quarterly,yearly,once'],
            'mode' => ['required', 'in:draft,issue,email,reminder'], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'], 'offset' => ['required_if:mode,reminder', 'integer', 'min:-60', 'max:180'],
            'message' => ['nullable', 'string', 'max:2500'],
        ]);
        $user = User::mustAuth();
        $company = $this->activeCompany();
        $invoice = Invoice::query()->where('company_id', $company->getKey())->whereKey($data->mustParseInt('invoice_id'))
            ->where('currency', 'CZK')->whereNull('source_proforma_id')->where('document_type', InvoiceDocumentTypeEnum::INVOICE->value)
            ->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value])->firstOrFail();
        $mode = $data->assertString('mode');
        $frequency = $data->assertString('frequency');
        if (($mode === 'reminder') !== ($frequency === 'once') || (\in_array($mode, ['email', 'reminder'], true) && $user->getEmailVerifiedAt() === null)) {
            throw new ConflictHttpException();
        }
        $start = $mode === 'reminder' ? $invoice->getDueDate()?->addDays($data->mustParseInt('offset'))->toDateString() : $data->assertString('starts_on');
        if ($start === null || $start < Carbon::today('Europe/Prague')->toDateString()) {
            Thrower::default()->message($mode === 'reminder' ? 'offset' : 'starts_on', Typer::assertString(\__('Choose today or a later date for the first run.')))->throw();
        }
        if ($mode === 'reminder' && ($invoice->getStatus() !== InvoiceStatusEnum::ISSUED || Resolver::resolve(InvoicePaymentService::class)->summary($invoice)['amount_due'] === '0.00' || ($invoice->getClientSnapshot()['email'] ?? null) === null)) {
            Thrower::default()->message('invoice_id', Typer::assertString(\__('Choose an unpaid invoice with a customer email address.')))->throw();
        }
        if ($mode === 'email' && $invoice->client()->where('company_id', $company->getKey())->firstOrFail()->getEmail() === null) {
            Thrower::default()->message('invoice_id', Typer::assertString(\__('Add an email address to the customer before scheduling delivery.')))->throw();
        }
        $this->hit(Limit::perMinute(15)->by('schedule:' . $user->getKey()));
        DB::table('invoice_schedules')->insert([
            'user_id' => $user->getKey(), 'company_id' => $company->getKey(), 'invoice_id' => $invoice->getKey(), 'mode' => $mode, 'frequency' => $frequency,
            'starts_on' => $start, 'next_on' => $start, 'ends_on' => $mode === 'reminder' ? null : $data->assertNullableString('ends_on'),
            'message' => $data->assertNullableString('message'), 'created_at' => \now(), 'updated_at' => \now(),
        ]);

        return Resolver::resolveRedirector()->to($mode === 'reminder' ? '/reminders' : '/recurring-invoices');
    }

    /**
     * Only the creator may pause, resume or permanently cancel.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $this->validateRequest($request, ['state' => ['required', 'in:active,paused,cancelled']]);
        DB::table('invoice_schedules')->where('company_id', $this->activeCompany()->getKey())->where('user_id', User::mustAuth()->getKey())
            ->where('id', Parser::fromRoute()->mustParseInt('schedule'))->whereIn('state', ['active', 'paused'])
            ->update(['state' => $data->assertString('state'), 'updated_at' => \now()]);

        return Resolver::resolveRedirector()->back();
    }
}
