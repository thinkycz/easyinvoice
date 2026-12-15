<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceAdvanceTaxCorrectionCauseEnum;
use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceSequenceTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxCorrection;
use App\Models\InvoiceAdvanceTaxDocument;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class AdvanceTaxDocumentService
{
    /**
     * Determine whether one proforma payment requires an automatic VAT document.
     */
    public function requiresForPayment(Invoice $invoice, Company $company): bool
    {
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA) {
            return false;
        }
        $snapshot = Typer::assertArray($invoice->getCompanySnapshot());
        $snapshotVatPayer = Typer::assertBool($snapshot['is_vat_payer'] ?? null);
        if ($snapshotVatPayer !== $company->isVatPayer()) {
            throw new ConflictHttpException('Company VAT status differs from the issued proforma.');
        }

        return $snapshotVatPayer;
    }

    /**
     * Issue and queue one immutable tax document for a received proforma payment.
     */
    public function issueForPayment(Invoice $proforma, InvoicePayment $payment, Company $company, User $user, bool $historical = false): Invoice
    {
        return DB::transaction(function () use ($proforma, $payment, $company, $user, $historical): Invoice {
            $lockedProforma = $this->lockProforma($proforma, $company, $historical);
            $lockedPayment = Typer::assertInstance(
                InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $lockedProforma->getKey())
                    ->whereKey($payment->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePayment::class,
            );
            if (InvoiceAdvanceTaxDocument::query()->where('invoice_payment_id', $lockedPayment->getKey())->exists()) {
                throw new ConflictHttpException('Advance payment already has a tax document.');
            }
            $this->assertVatStatusMatches($lockedProforma, $company);
            $calculation = (new AdvanceTaxDocumentCalculatorService())->calculate(
                $this->vatBuckets($lockedProforma),
                $lockedPayment->getAmount(),
            );
            $document = $this->createDocument(
                $lockedProforma,
                $company,
                $user,
                InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT,
                $lockedPayment->getPaidOn(),
                $calculation['totals']['base_amount'],
                $calculation['totals']['vat_amount'],
                $calculation['totals']['gross_amount'],
            );
            foreach ($calculation['lines'] as $line) {
                $document->advanceTaxLines()->create(['company_id' => $company->getKey()] + $line);
            }
            InvoiceAdvanceTaxDocument::query()->create([
                'company_id' => $company->getKey(), 'proforma_id' => $lockedProforma->getKey(),
                'invoice_payment_id' => $lockedPayment->getKey(), 'tax_document_id' => $document->getKey(),
                'correction_document_id' => null,
            ]);
            (new InvoiceEmailService())->queueAutomatic($document, $company, $user);

            return Typer::assertInstance($document->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Issue one exact negative correction for a reversed documented payment.
     */
    public function correctForReversal(Invoice $proforma, InvoicePayment $payment, Company $company, User $user): Invoice
    {
        return DB::transaction(function () use ($proforma, $payment, $company, $user): Invoice {
            $lockedProforma = $this->lockProforma($proforma, $company, true);
            $lockedPayment = Typer::assertInstance(
                InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $lockedProforma->getKey())
                    ->whereKey($payment->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePayment::class,
            );
            if ($lockedPayment->getReversedAt() === null) {
                throw new ConflictHttpException('Only a reversed payment may receive a correction.');
            }
            $link = Typer::assertInstance(
                InvoiceAdvanceTaxDocument::query()->where('company_id', $company->getKey())
                    ->where('invoice_payment_id', $lockedPayment->getKey())->lockForUpdate()->firstOrFail(),
                InvoiceAdvanceTaxDocument::class,
            );
            if ($link->getCorrectionDocumentId() !== null) {
                throw new ConflictHttpException('Advance payment already has a corrective tax document.');
            }
            $original = Typer::assertInstance($link->taxDocument()->firstOrFail(), Invoice::class);
            $correction = $this->createDocument(
                $lockedProforma,
                $company,
                $user,
                InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION,
                $lockedPayment->getReversedAt(),
                $this->negate($original->getTotalWithoutVat()),
                $this->negate($original->getTotalVat()),
                $this->negate($original->getTotalWithVat()),
            );
            foreach ($original->advanceTaxLines()->get() as $line) {
                $correction->advanceTaxLines()->create([
                    'company_id' => $company->getKey(), 'vat_rate' => $line->getVatRate(),
                    'base_amount' => $this->negate($line->getBaseAmount()),
                    'vat_amount' => $this->negate($line->getVatAmount()),
                    'gross_amount' => $this->negate($line->getGrossAmount()),
                ]);
            }
            $link->update(['correction_document_id' => $correction->getKey()]);
            InvoiceAdvanceTaxCorrection::query()->create([
                'company_id' => $company->getKey(), 'invoice_advance_tax_document_id' => $link->getKey(),
                'invoice_payment_refund_id' => null, 'corrects_document_id' => $original->getKey(),
                'correction_document_id' => $correction->getKey(),
                'cause' => InvoiceAdvanceTaxCorrectionCauseEnum::PAYMENT_REVERSAL->value,
                'event_key' => 'payment-reversal:' . $lockedPayment->getKey(),
            ]);
            (new InvoiceEmailService())->queueAutomatic($correction, $company, $user);

            return Typer::assertInstance($correction->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Issue one negative correction for a completed partial or full refund.
     */
    public function correctForRefund(
        Invoice $proforma,
        InvoicePayment $payment,
        InvoicePaymentRefund $refund,
        Company $company,
        User $user,
    ): Invoice {
        return DB::transaction(function () use ($proforma, $payment, $refund, $company, $user): Invoice {
            $lockedProforma = $this->lockProforma($proforma, $company, true);
            $lockedPayment = Typer::assertInstance(
                InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $lockedProforma->getKey())
                    ->whereKey($payment->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePayment::class,
            );
            $lockedRefund = Typer::assertInstance(
                InvoicePaymentRefund::query()->where('company_id', $company->getKey())->where('invoice_payment_id', $lockedPayment->getKey())
                    ->whereKey($refund->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePaymentRefund::class,
            );
            $link = Typer::assertInstance(
                InvoiceAdvanceTaxDocument::query()->where('company_id', $company->getKey())
                    ->where('invoice_payment_id', $lockedPayment->getKey())->lockForUpdate()->firstOrFail(),
                InvoiceAdvanceTaxDocument::class,
            );
            $eventKey = 'refund:' . $lockedRefund->getKey();
            if (InvoiceAdvanceTaxCorrection::query()->where('event_key', $eventKey)->exists()) {
                throw new ConflictHttpException('Refund already has a corrective tax document.');
            }
            $calculation = (new AdvanceTaxDocumentCalculatorService())->calculate($this->remainingRefundBuckets($link), $lockedRefund->getAmount());
            $correction = $this->createDocument(
                $lockedProforma,
                $company,
                $user,
                InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION,
                $lockedRefund->getRefundedOn(),
                $this->negate($calculation['totals']['base_amount']),
                $this->negate($calculation['totals']['vat_amount']),
                $this->negate($calculation['totals']['gross_amount']),
            );
            foreach ($calculation['lines'] as $line) {
                $correction->advanceTaxLines()->create([
                    'company_id' => $company->getKey(), 'vat_rate' => $line['vat_rate'],
                    'base_amount' => $this->negate($line['base_amount']), 'vat_amount' => $this->negate($line['vat_amount']),
                    'gross_amount' => $this->negate($line['gross_amount']),
                ]);
            }
            InvoiceAdvanceTaxCorrection::query()->create([
                'company_id' => $company->getKey(), 'invoice_advance_tax_document_id' => $link->getKey(),
                'invoice_payment_refund_id' => $lockedRefund->getKey(), 'corrects_document_id' => $link->getTaxDocumentId(),
                'correction_document_id' => $correction->getKey(), 'cause' => InvoiceAdvanceTaxCorrectionCauseEnum::REFUND->value,
                'event_key' => $eventKey,
            ]);
            (new InvoiceEmailService())->queueAutomatic($correction, $company, $user);

            return Typer::assertInstance($correction->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Issue an exact positive correction for an erroneously recorded refund.
     */
    public function correctForRefundReversal(
        Invoice $proforma,
        InvoicePayment $payment,
        InvoicePaymentRefund $refund,
        Company $company,
        User $user,
    ): Invoice {
        return DB::transaction(function () use ($proforma, $payment, $refund, $company, $user): Invoice {
            $lockedProforma = $this->lockProforma($proforma, $company, true);
            $link = Typer::assertInstance(
                InvoiceAdvanceTaxDocument::query()->where('company_id', $company->getKey())
                    ->where('invoice_payment_id', $payment->getKey())->lockForUpdate()->firstOrFail(),
                InvoiceAdvanceTaxDocument::class,
            );
            $refundCorrection = Typer::assertInstance(
                InvoiceAdvanceTaxCorrection::query()->where('company_id', $company->getKey())
                    ->where('invoice_advance_tax_document_id', $link->getKey())
                    ->where('event_key', 'refund:' . $refund->getKey())->lockForUpdate()->firstOrFail(),
                InvoiceAdvanceTaxCorrection::class,
            );
            $eventKey = 'refund-reversal:' . $refund->getKey();
            if (InvoiceAdvanceTaxCorrection::query()->where('event_key', $eventKey)->exists()) {
                throw new ConflictHttpException('Refund already has a reversal correction.');
            }
            $negative = Typer::assertInstance($refundCorrection->correctionDocument()->firstOrFail(), Invoice::class);
            $correction = $this->createDocument(
                $lockedProforma,
                $company,
                $user,
                InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION,
                Typer::assertInstance($refund->getReversedAt(), Carbon::class),
                $this->negate($negative->getTotalWithoutVat()),
                $this->negate($negative->getTotalVat()),
                $this->negate($negative->getTotalWithVat()),
            );
            foreach ($negative->advanceTaxLines()->get() as $line) {
                $correction->advanceTaxLines()->create([
                    'company_id' => $company->getKey(), 'vat_rate' => $line->getVatRate(),
                    'base_amount' => $this->negate($line->getBaseAmount()), 'vat_amount' => $this->negate($line->getVatAmount()),
                    'gross_amount' => $this->negate($line->getGrossAmount()),
                ]);
            }
            InvoiceAdvanceTaxCorrection::query()->create([
                'company_id' => $company->getKey(), 'invoice_advance_tax_document_id' => $link->getKey(),
                'invoice_payment_refund_id' => $refund->getKey(), 'corrects_document_id' => $negative->getKey(),
                'correction_document_id' => $correction->getKey(), 'cause' => InvoiceAdvanceTaxCorrectionCauseEnum::REFUND_REVERSAL->value,
                'event_key' => $eventKey,
            ]);
            (new InvoiceEmailService())->queueAutomatic($correction, $company, $user);

            return Typer::assertInstance($correction->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Return remaining immutable VAT buckets after all issued refund corrections.
     *
     * @return list<array{vat_rate:string,gross_amount:string,remaining_base_cents:int}>
     */
    protected function remainingRefundBuckets(InvoiceAdvanceTaxDocument $link): array
    {
        $original = Typer::assertInstance($link->taxDocument()->firstOrFail(), Invoice::class);
        $buckets = [];
        foreach ($original->advanceTaxLines()->get() as $line) {
            $buckets[$line->getVatRate()] = [
                'vat_rate' => $line->getVatRate(),
                'gross' => $this->toSignedCents($line->getGrossAmount()),
                'base' => $this->toSignedCents($line->getBaseAmount()),
            ];
        }
        foreach ($link->corrections()->whereIn('cause', [
            InvoiceAdvanceTaxCorrectionCauseEnum::REFUND->value,
            InvoiceAdvanceTaxCorrectionCauseEnum::REFUND_REVERSAL->value,
        ])->get() as $correctionLink) {
            $document = Typer::assertInstance($correctionLink->correctionDocument()->firstOrFail(), Invoice::class);
            foreach ($document->advanceTaxLines()->get() as $line) {
                $rate = $line->getVatRate();
                if (!isset($buckets[$rate])) {
                    throw new ConflictHttpException('Correction VAT rate is missing from the original document.');
                }
                $buckets[$rate]['gross'] += $this->toSignedCents($line->getGrossAmount());
                $buckets[$rate]['base'] += $this->toSignedCents($line->getBaseAmount());
            }
        }
        $result = [];
        foreach ($buckets as $bucket) {
            if ($bucket['gross'] > 0) {
                $result[] = [
                    'vat_rate' => $bucket['vat_rate'],
                    'gross_amount' => $this->formatCents($bucket['gross']),
                    'remaining_base_cents' => $bucket['base'],
                ];
            }
        }

        return $result;
    }

    /**
     * Create the immutable invoice record shared by advance tax documents.
     */
    protected function createDocument(
        Invoice $proforma,
        Company $company,
        User $user,
        InvoiceDocumentTypeEnum $documentType,
        Carbon $taxDate,
        string $baseAmount,
        string $vatAmount,
        string $grossAmount,
    ): Invoice {
        $issueDate = Carbon::today('Europe/Prague');
        $number = (new InvoiceNumberService())->allocate($company, $issueDate, InvoiceSequenceTypeEnum::OFFICIAL, $documentType === InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION);

        return Typer::assertInstance(Invoice::query()->create([
            'company_id' => $company->getKey(), 'client_id' => $proforma->getClientId(), 'project_id' => $proforma->getProjectId(),
            'created_by' => $user->getKey(), 'number' => $number, 'variable_symbol' => (new InvoiceNumberService())->symbol($company, $number),
            'issue_date' => $issueDate->toDateString(), 'tax_date' => $taxDate->toDateString(), 'due_date' => null,
            'currency' => 'CZK', 'notes' => null, 'total_without_vat' => $baseAmount, 'total_vat' => $vatAmount,
            'total_with_vat' => $grossAmount, 'status' => InvoiceStatusEnum::ISSUED->value,
            'document_type' => $documentType->value, 'company_snapshot' => $proforma->getCompanySnapshot(),
            'client_snapshot' => $proforma->getClientSnapshot(), 'bank_snapshot' => $proforma->getBankSnapshot(),
            'advance_applied_amount' => '0.00', 'issued_at' => Carbon::now(),
        ]), Invoice::class);
    }

    /**
     * Lock one active company-owned proforma.
     */
    protected function lockProforma(Invoice $proforma, Company $company, bool $allowCancelled): Invoice
    {
        $locked = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($proforma->getKey())->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
        $statuses = [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID];
        if ($allowCancelled) {
            $statuses[] = InvoiceStatusEnum::CANCELLED;
        }
        if ($locked->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA || !\in_array($locked->getStatus(), $statuses, true)) {
            throw new ConflictHttpException('Only an active issued proforma may create an advance tax document.');
        }

        return $locked;
    }

    /**
     * Reject VAT-registration changes that make the issued VAT basis unreliable.
     */
    protected function assertVatStatusMatches(Invoice $proforma, Company $company): void
    {
        if (!$this->requiresForPayment($proforma, $company)) {
            throw new ConflictHttpException('Company VAT status differs from the issued proforma.');
        }
    }

    /**
     * Group immutable proforma gross totals by supported VAT rate.
     *
     * @return list<array{vat_rate:string,gross_amount:string}>
     */
    protected function vatBuckets(Invoice $proforma): array
    {
        $buckets = [];
        foreach ($proforma->items()->get() as $item) {
            $rate = \mb_rtrim(\mb_rtrim($item->getVatRateSnapshot(), '0'), '.');
            $buckets[$rate] = ($buckets[$rate] ?? 0) + $this->toCents($item->getTotalWithVat());
        }
        \uksort($buckets, static fn(string $left, string $right): int => (int) $right <=> (int) $left);
        $result = [];
        foreach ($buckets as $rate => $grossCents) {
            $result[] = ['vat_rate' => $rate, 'gross_amount' => $this->formatCents($grossCents)];
        }

        return $result;
    }

    /**
     * Convert a currency decimal to cents.
     */
    protected function toCents(string $amount): int
    {
        [$whole, $fraction] = \array_pad(\explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');
    }

    /**
     * Convert a signed decimal to cents.
     */
    protected function toSignedCents(string $amount): int
    {
        $negative = \str_starts_with($amount, '-');
        $cents = $this->toCents(\mb_ltrim($amount, '-'));

        return $negative ? -$cents : $cents;
    }

    /**
     * Format cents as a currency decimal.
     */
    protected function formatCents(int $cents): string
    {
        return \intdiv($cents, 100) . '.' . \mb_str_pad((string) ($cents % 100), 2, '0', \STR_PAD_LEFT);
    }

    /**
     * Negate one persisted decimal exactly once.
     */
    protected function negate(string $amount): string
    {
        return \str_starts_with($amount, '-') ? \mb_substr($amount, 1) : '-' . $amount;
    }
}
