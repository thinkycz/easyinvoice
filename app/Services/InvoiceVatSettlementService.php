<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxCorrection;
use App\Models\InvoiceAdvanceTaxDocument;
use App\Models\InvoicePayment;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceVatSettlementService
{
    /**
     * Persist immutable per-rate final VAT settlement lines.
     */
    public function persistForFinal(Invoice $finalInvoice, Company $company): void
    {
        $sourceProformaId = $finalInvoice->getSourceProformaId();
        if ($sourceProformaId === null) {
            return;
        }
        $proforma = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($sourceProformaId)->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
        $snapshot = Typer::assertArray($proforma->getCompanySnapshot());
        $snapshotVatPayer = Typer::assertBool($snapshot['is_vat_payer'] ?? null);
        if ($snapshotVatPayer !== $company->isVatPayer()) {
            throw new ConflictHttpException('Company VAT status differs from the issued proforma.');
        }
        if (!$snapshotVatPayer) {
            return;
        }

        $supply = $this->invoiceBuckets($finalInvoice);
        $advances = [];
        $payments = InvoicePayment::query()->where('company_id', $company->getKey())
            ->where('invoice_id', $proforma->getKey())->whereNull('reversed_at')->orderBy('paid_on')->orderBy('id')->lockForUpdate()->get();
        foreach ($payments as $payment) {
            $link = Typer::assertNullableInstance(
                InvoiceAdvanceTaxDocument::query()->where('company_id', $company->getKey())
                    ->where('invoice_payment_id', $payment->getKey())->lockForUpdate()->first(),
                InvoiceAdvanceTaxDocument::class,
            );
            if ($link === null) {
                throw new ConflictHttpException('Every VAT advance payment requires a tax document before final issue.');
            }
            $document = Typer::assertInstance($link->taxDocument()->firstOrFail(), Invoice::class);
            $this->addDocumentLines($advances, $document);
            $refunds = $payment->refunds()->get();
            foreach ($refunds as $refund) {
                $required = $refund->getReversedAt() === null ? 1 : 2;
                if ($required !== $refund->advanceTaxCorrections()->count()) {
                    throw new ConflictHttpException('Every VAT advance refund requires complete corrective tax-document lineage.');
                }
            }
            $corrections = InvoiceAdvanceTaxCorrection::query()
                ->where('company_id', $company->getKey())->where('invoice_advance_tax_document_id', $link->getKey())->get();
            foreach ($corrections as $correction) {
                $this->addDocumentLines($advances, Typer::assertInstance($correction->correctionDocument()->firstOrFail(), Invoice::class));
            }
        }

        $rates = \array_values(\array_unique([...\array_keys($supply), ...\array_keys($advances)]));
        \usort($rates, static fn(int $left, int $right): int => $right <=> $left);
        foreach ($rates as $rate) {
            $supplyLine = $supply[$rate] ?? ['base' => 0, 'vat' => 0, 'gross' => 0];
            $advanceLine = $advances[$rate] ?? ['base' => 0, 'vat' => 0, 'gross' => 0];
            $finalInvoice->vatSettlementLines()->create([
                'company_id' => $company->getKey(), 'vat_rate' => (string) $rate,
                'supply_base_amount' => $this->formatSignedCents($supplyLine['base']),
                'supply_vat_amount' => $this->formatSignedCents($supplyLine['vat']),
                'supply_gross_amount' => $this->formatSignedCents($supplyLine['gross']),
                'advance_base_amount' => $this->formatSignedCents($advanceLine['base']),
                'advance_vat_amount' => $this->formatSignedCents($advanceLine['vat']),
                'advance_gross_amount' => $this->formatSignedCents($advanceLine['gross']),
                'difference_base_amount' => $this->formatSignedCents($supplyLine['base'] - $advanceLine['base']),
                'difference_vat_amount' => $this->formatSignedCents($supplyLine['vat'] - $advanceLine['vat']),
                'difference_gross_amount' => $this->formatSignedCents($supplyLine['gross'] - $advanceLine['gross']),
            ]);
        }
    }

    /**
     * Group invoice item totals by immutable VAT rate.
     *
     * @return array<int, array{base:int,vat:int,gross:int}>
     */
    protected function invoiceBuckets(Invoice $invoice): array
    {
        $buckets = [];
        foreach ($invoice->items()->get() as $item) {
            $rate = (int) $item->getVatRateSnapshot();
            $buckets[$rate] ??= ['base' => 0, 'vat' => 0, 'gross' => 0];
            $buckets[$rate]['base'] += $this->toSignedCents($item->getTotalWithoutVat());
            $buckets[$rate]['vat'] += $this->toSignedCents($item->getTotalVat());
            $buckets[$rate]['gross'] += $this->toSignedCents($item->getTotalWithVat());
        }

        return $buckets;
    }

    /**
     * Add signed immutable VAT lines to settlement buckets.
     *
     * @param array<int, array{base:int,vat:int,gross:int}> $buckets
     */
    protected function addDocumentLines(array &$buckets, Invoice $document): void
    {
        foreach ($document->advanceTaxLines()->get() as $line) {
            $rate = (int) $line->getVatRate();
            $buckets[$rate] ??= ['base' => 0, 'vat' => 0, 'gross' => 0];
            $buckets[$rate]['base'] += $this->toSignedCents($line->getBaseAmount());
            $buckets[$rate]['vat'] += $this->toSignedCents($line->getVatAmount());
            $buckets[$rate]['gross'] += $this->toSignedCents($line->getGrossAmount());
        }
    }

    /**
     * Convert a signed currency decimal to cents.
     */
    protected function toSignedCents(string $amount): int
    {
        if (\preg_match('/^-?\\d+(?:\\.\\d{1,2})?$/', $amount) !== 1) {
            throw new InvalidArgumentException('Invalid currency amount.');
        }
        $negative = \str_starts_with($amount, '-');
        [$whole, $fraction] = \array_pad(\explode('.', \mb_ltrim($amount, '-'), 2), 2, '');
        $cents = ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');

        return $negative ? -$cents : $cents;
    }

    /**
     * Format signed cents as a currency decimal.
     */
    protected function formatSignedCents(int $cents): string
    {
        $prefix = $cents < 0 ? '-' : '';
        $absolute = \abs($cents);

        return $prefix . \intdiv($absolute, 100) . '.' . \mb_str_pad((string) ($absolute % 100), 2, '0', \STR_PAD_LEFT);
    }
}
