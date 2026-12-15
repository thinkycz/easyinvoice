<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceSequenceTypeEnum;
use App\Models\Company;
use App\Models\InvoiceSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceNumberService
{
    /**
     * Allocate the next company/month number inside the caller's transaction.
     */
    public function allocate(Company $company, Carbon $issueDate, InvoiceSequenceTypeEnum $type, bool $correction = false): string
    {
        $id = $company->getKey();
        Company::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        $series = DB::table('number_series')->where('company_id', $id)->where('kind', $correction ? 'correction' : $type->value)->lockForUpdate()->first();
        if ($series === null && $correction){
            $series = DB::table('number_series')->where('company_id', $id)->where('kind', 'official')->lockForUpdate()->first();
        }
        if ($series !== null){
            return $this->custom($company, $issueDate, $series);
        }
        $key = ['company_id' => $id, 'sequence_type' => $type->value, 'period' => $issueDate->format('Ym')];
        $sequence = InvoiceSequence::query()->where($key)->lockForUpdate()->first() ?? InvoiceSequence::query()->create([...$key, 'last_number' => 0]);
        $next = $sequence->getLastNumber() + 1;
        do {
            if ($next > 999) { throw new ConflictHttpException('The monthly document sequence is exhausted.'); }
            $number = ($type === InvoiceSequenceTypeEnum::PROFORMA ? '9' : '') . $issueDate->format('ym') . \mb_str_pad((string) $next, 3, '0', \STR_PAD_LEFT);
            ++$next;
        } while ($this->taken($company, $number));
        $sequence->update(['last_number' => $next - 1]);

        return $number;
    }

    /**
     * Numeric payment reference independent of display prefixes and punctuation.
     */
    public function symbol(Company $company, string $number): string
    {
        $digits = \mb_substr(Typer::assertString(\preg_replace('/[^0-9]/', '', $number)), -10);
        while (DB::table('invoices')->where('company_id', $company->getKey())->where('variable_symbol', $digits)->lockForUpdate()->first() !== null){
            $digits = (string) (((int) $digits + 1) % 10000000000);
        }

        return $digits;
    }

    /**
     * Serialize all local and imported numbers against the same company lock.
     */
    private function taken(Company $company, string $number): bool
    {
        foreach (['invoices', 'historical_invoices'] as $table){
            if (DB::table($table)->where('company_id', $company->getKey())->where('number', $number)->lockForUpdate()->first() !== null){return true; }
        }

        return false;
    }

    /**
     * Keep a high-water mark per calendar period, even after format changes.
     */
    private function custom(Company $company, Carbon $date, stdClass $series): string
    {
        $period = $date->format((bool) $series->monthly ? 'Ym' : 'Y');
        $counters = Typer::assertArray(\json_decode(Typer::assertString($series->counters), true, 512, \JSON_THROW_ON_ERROR));
        $next = \max($period === $series->first_period ? Typer::assertInt($series->starting) : 1, Typer::assertInt($counters[$period] ?? 0) + 1);
        do {
            if ($next > 9999999){throw new ConflictHttpException('Number series exhausted.'); }
            $number = Typer::assertString($series->prefix) . $period . ((bool) $series->separator ? '-' : '') . \mb_str_pad((string) $next, Typer::assertInt($series->padding), '0', \STR_PAD_LEFT);
            ++$next;
        } while ($this->taken($company, $number));
        $counters[$period] = $next - 1;
        DB::table('number_series')->where('company_id', $company->getKey())->where('id', $series->id)->update(['counters' => \json_encode($counters, \JSON_THROW_ON_ERROR)]);

        return $number;
    }
}
