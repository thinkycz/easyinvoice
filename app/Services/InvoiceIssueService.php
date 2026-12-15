<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceSequenceTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceAllocation;
use App\Models\InvoicePayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceIssueService
{
    /**
     * Issue one company-owned draft atomically.
     */
    public function issue(Invoice $invoice, Company $company): Invoice
    {
        return DB::transaction(function () use ($invoice, $company): Invoice {
            $locked = Typer::assertNullableInstance(
                Invoice::query()
                    ->whereKey($invoice->getKey())
                    ->where('company_id', $company->getKey())
                    ->lockForUpdate()
                    ->first(),
                Invoice::class,
            );

            if ($locked === null ||
                !\in_array($locked->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true) ||
                $locked->getStatus() !== InvoiceStatusEnum::DRAFT) {
                throw new ConflictHttpException('Invoice is not an editable draft.');
            }
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE && $locked->getTaxDate() === null) {
                throw new ConflictHttpException('A final invoice requires a tax date.');
            }
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA && $locked->getTaxDate() !== null) {
                throw new ConflictHttpException('A proforma cannot have a tax date.');
            }

            $items = $locked->items()->get();
            if ($items->isEmpty() || (float) $locked->getTotalWithVat() <= 0) {
                throw new ConflictHttpException('Invoice must contain a positive item total.');
            }

            $client = Typer::assertInstance($locked->client()->firstOrFail(), Client::class);
            $company = Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();
            $rules = new CzechInvoiceRulesService();
            $rules->identity($client->getRegistrationNumber(), $client->getVatNumber(), $client->getCountryCode());
            $rules->check($company, $locked);
            $number = (new InvoiceNumberService())->allocate(
                $company,
                $locked->getIssueDate(),
                $locked->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA
                                ? InvoiceSequenceTypeEnum::PROFORMA
                                : InvoiceSequenceTypeEnum::OFFICIAL,
            );
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE && $locked->getSourceProformaId() !== null) {
                (new InvoiceVatSettlementService())->persistForFinal($locked, $company);
            }
            $advanceApplied = $this->allocateAdvances($locked, $company);
            $locked->update([
                'number' => $number,
                'variable_symbol' => (new InvoiceNumberService())->symbol($company, $number),
                'company_snapshot' => $this->companySnapshot($company),
                'client_snapshot' => $this->clientSnapshot($client),
                'bank_snapshot' => ['account' => $company->getBankAccount(), 'bank_code' => $company->getBankCode(), 'bic' => $company->getBic(), 'iban' => (new PaymentQrService())->iban($company->getBankAccount(), $company->getBankCode())],
                'advance_applied_amount' => $advanceApplied,
                'status' => InvoiceStatusEnum::ISSUED->value,
                'issued_at' => Carbon::now(),
            ]);
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE) {
                (new InvoicePaymentService())->recalculate($locked);
            }

            return $locked->refresh();
        }, 5);
    }

    /**
     * @return array<string, bool|int|string|null>
     */
    public function companySnapshot(Company $company): array
    {
        return [
            'template_version' => 3, 'tax_classification' => $company->isVatPayer() ? 'domestic' : 'non_payer',
            'appearance' => $company->exists ? \json_encode(DB::table('company_preferences')->where('company_id', $company->getKey())->first(), \JSON_THROW_ON_ERROR) : null,
            'legal_name' => $company->getLegalName(), 'display_name' => $company->getDisplayName(),
            'document_language' => $company->getDocumentLanguage(), 'bic' => $company->getBic(), 'register_entry' => $company->getRegisterEntry(), 'registration_number' => $company->getRegistrationNumber(), 'vat_number' => $company->getVatNumber(),
            'is_vat_payer' => $company->isVatPayer(), 'street' => $company->getStreet(), 'city' => $company->getCity(),
            'postal_code' => $company->getPostalCode(), 'country_code' => $company->getCountryCode(),
            'email' => $company->getEmail(), 'phone' => $company->getPhone(), 'default_due_days' => $company->getDefaultDueDays(),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    public function clientSnapshot(Client $client): array
    {
        return [
            'name' => $client->getName(), 'registration_number' => $client->getRegistrationNumber(),
            'vat_number' => $client->getVatNumber(), 'street' => $client->getStreet(), 'city' => $client->getCity(),
            'postal_code' => $client->getPostalCode(), 'country_code' => $client->getCountryCode(),
            'email' => $client->getEmail(), 'phone' => $client->getPhone(),
        ];
    }

    /**
     * Allocate active source-proforma payments oldest-first.
     */
    protected function allocateAdvances(Invoice $invoice, Company $company): string
    {
        $sourceProformaId = $invoice->getSourceProformaId();
        if ($sourceProformaId === null) { return '0.00'; }
        $proforma = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($sourceProformaId)->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
        if ($proforma->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA ||
            !\in_array($proforma->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Source proforma is not active.');
        }
        $payments = InvoicePayment::query()
            ->where('company_id', $company->getKey())->where('invoice_id', $proforma->getKey())
            ->whereNull('reversed_at')->orderBy('paid_on')->orderBy('id')->lockForUpdate()->get();
        $remaining = \min($this->toCents($invoice->getTotalWithVat()), $this->toCents($proforma->getTotalWithVat()));
        $allocated = 0;
        $refunds = new InvoicePaymentRefundService();
        foreach ($payments as $payment) {
            if ($remaining === 0) { break; }
            $amount = \min($remaining, $this->toCents($refunds->netAmount($payment)));
            if ($amount === 0) { continue; }
            InvoiceAdvanceAllocation::query()->create([
                'company_id' => $company->getKey(), 'proforma_id' => $proforma->getKey(),
                'final_invoice_id' => $invoice->getKey(), 'invoice_payment_id' => $payment->getKey(),
                'amount' => $this->formatCents($amount),
            ]);
            $remaining -= $amount;
            $allocated += $amount;
        }
        if ($allocated === 0) { throw new ConflictHttpException('Source proforma has no active payment to allocate.'); }

        return $this->formatCents($allocated);
    }

    /**
     * Convert a positive decimal currency amount to cents.
     */
    protected function toCents(string $amount): int
    {
        if (\preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $amount) !== 1) { throw new InvalidArgumentException('Invalid currency amount.'); }
        [$whole, $fraction] = \array_pad(\explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');
    }

    /**
     * Format integer cents as a currency decimal.
     */
    protected function formatCents(int $cents): string
    {
        return \intdiv($cents, 100) . '.' . \mb_str_pad((string) ($cents % 100), 2, '0', \STR_PAD_LEFT);
    }
}
