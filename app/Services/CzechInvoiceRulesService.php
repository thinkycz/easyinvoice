<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class CzechInvoiceRulesService
{
    /**
     * Preserve leading zeroes when checking an eight-digit Czech business ID.
     */
    public function identity(string|null $ico, string|null $dic, string $country): void
    {
        if ($country !== 'CZ'){
            $this->reject('country_code', 'Only ordinary domestic Czech sales are supported.');
        }
        if ($ico !== null){
            $sum = 0;
            if (\preg_match('/^\\d{8}$/D', $ico) === 1){
                for ($i = 0; $i < 7; ++$i){$sum += (int) $ico[$i] * (8 - $i); }
            }
            if ($sum === 0 || (11 - $sum % 11) % 10 !== (int) $ico[7]){
                $this->reject('registration_number', 'Check the Czech business ID and its check digit.');
            }
        }
        if ($dic !== null && \preg_match('/^CZ[0-9]{8,10}$/D', $dic) !== 1){
            $this->reject('vat_number', 'Use CZ followed by 8 to 10 digits.');
        }
    }

    /** Rates for ordinary domestic supplies from the 2024 rate change.
     * @return list<string>
     */
    public function rates(bool $payer, string $date): array
    {
        return $payer ? ($date >= '2024-01-01' ? ['21.00', '12.00'] : []) : ['0.00'];
    }

    /**
     * Reject special regimes at input and validate saved lines again during issue.
     */
    public function rate(bool $payer, string $date, string $rate, string $classification): string
    {
        if ($classification !== ($payer ? 'domestic' : 'non_payer') || !\in_array($rate, $this->rates($payer, $date), true)){
            $this->reject('items', 'Only ordinary domestic Czech sales are supported.');
        }

        return $rate;
    }

    /**
     * Stop stale drafts and recurring runs before consuming a number.
     */
    public function check(Company $company, Invoice $invoice): void
    {
        $this->identity($company->getRegistrationNumber(), $company->getVatNumber(), $company->getCountryCode());
        if ($company->getRegistrationNumber() === null || $company->getRegisterEntry() === null || ($company->isVatPayer() && $company->getVatNumber() === null)){
            $this->reject('register_entry', 'Complete the company and register details in settings before issuing.');
        }
        $date = ($invoice->getTaxDate() ?? $invoice->getIssueDate())->toDateString();
        $period = DB::table('company_vat_periods')->where('company_id', $company->getKey())->where('effective_on', '<=', $date)->orderByDesc('effective_on')->first();
        $payer = $company->isVatPayer();
        if ($period !== null && $payer !== (bool) $period->payer){
            $this->reject('tax_date', 'VAT status changed. Review the tax date and contact your accountant.');
        }
        foreach ($invoice->items()->get() as $item){
            $this->rate($payer, $date, $item->getVatRateSnapshot(), $payer ? 'domestic' : 'non_payer');
        }
    }

    /**
     * Return a field error to the editor.
     */
    private function reject(string $field, string $message): never
    {
        Thrower::default()->message($field, Typer::assertString(\__($message)))->throw();
    }
}
