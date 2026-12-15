<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxDocument;
use App\Models\InvoiceEmailDelivery;
use App\Models\InvoicePaymentRefund;
use Thinkycz\LaravelCore\Support\Typer;

class AdvanceTaxComplianceService
{
    /**
     * Return uncovered historical proforma payments for one company.
     *
     * @return list<array{proforma_id:int,proforma_number:string|null,payment_id:int,amount:string,paid_on:string,reversed_at:string|null,state:string,reason:string|null}>
     */
    public function uncovered(Company $company): array
    {
        $result = [];
        $proformas = Invoice::query()->where('company_id', $company->getKey())
            ->where('document_type', InvoiceDocumentTypeEnum::PROFORMA->value)
            ->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value, InvoiceStatusEnum::CANCELLED->value])
            ->orderByDesc('issue_date')->orderByDesc('id')->get();
        foreach ($proformas as $proforma) {
            foreach ($proforma->payments()->get() as $payment) {
                if (InvoiceAdvanceTaxDocument::query()->where('company_id', $company->getKey())
                    ->where('invoice_payment_id', $payment->getKey())->exists()) {
                    continue;
                }
                [$state, $reason] = $this->eligibility($proforma, $company);
                if ($state === 'not_required') {
                    continue;
                }
                $result[] = [
                    'proforma_id' => $proforma->getKey(), 'proforma_number' => $proforma->getNumber(),
                    'payment_id' => $payment->getKey(), 'amount' => $payment->getAmount(),
                    'paid_on' => $payment->getPaidOn()->toDateString(), 'reversed_at' => $payment->getReversedAt()?->toJSON(),
                    'state' => $state, 'reason' => $reason,
                ];
            }
        }

        return $result;
    }

    /**
     * Return delivery problems for issued advance tax documents.
     *
     * @return list<array{invoice_id:int,number:string|null,document_type:string,state:string}>
     */
    public function deliveryIssues(Company $company): array
    {
        $result = [];
        $documents = Invoice::query()->where('company_id', $company->getKey())
            ->whereIn('document_type', [
                InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT->value,
                InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION->value,
            ])->where('status', InvoiceStatusEnum::ISSUED->value)->get();
        foreach ($documents as $document) {
            $delivery = InvoiceEmailDelivery::query()->where('company_id', $company->getKey())
                ->where('invoice_id', $document->getKey())->latest('created_at')->first();
            if ($delivery !== null && $delivery->getStatus() !== InvoiceEmailStatusEnum::FAILED) {
                continue;
            }
            $result[] = [
                'invoice_id' => $document->getKey(), 'number' => $document->getNumber(),
                'document_type' => $document->getDocumentType()->value,
                'state' => match (true) {
                    $delivery !== null => 'delivery_failed',
                    ($document->getClientSnapshot()['email'] ?? '') === '' => 'missing_recipient',
                    default => 'not_sent',
                },
            ];
        }

        return $result;
    }

    /**
     * Count all actionable or review-only compliance cases.
     */
    public function issueCount(Company $company): int
    {
        return \count($this->uncovered($company)) + \count($this->deliveryIssues($company)) + \count($this->refundIssues($company));
    }

    /**
     * Return refunds whose VAT correction lineage is incomplete.
     *
     * @return list<array{proforma_id:int,proforma_number:string|null,payment_id:int,refund_id:int,amount:string,refunded_on:string,state:string}>
     */
    public function refundIssues(Company $company): array
    {
        $result = [];
        $refunds = InvoicePaymentRefund::query()->where('company_id', $company->getKey())->latest('refunded_on')->latest('id')->get();
        foreach ($refunds as $refund) {
            $proforma = Typer::assertInstance($refund->invoice()->firstOrFail(), Invoice::class);
            $snapshot = $proforma->getCompanySnapshot();
            if ($snapshot === null || !Typer::assertBool($snapshot['is_vat_payer'] ?? false)) { continue; }
            $causes = $refund->advanceTaxCorrections()->pluck('cause')->all();
            $missingRefund = !\in_array('refund', $causes, true);
            $missingReversal = $refund->getReversedAt() !== null && !\in_array('refund_reversal', $causes, true);
            if (!$missingRefund && !$missingReversal) { continue; }
            $result[] = [
                'proforma_id' => $proforma->getKey(), 'proforma_number' => $proforma->getNumber(),
                'payment_id' => $refund->getInvoicePaymentId(), 'refund_id' => $refund->getKey(),
                'amount' => $refund->getAmount(), 'refunded_on' => $refund->getRefundedOn()->toDateString(),
                'state' => $missingRefund ? 'missing_refund_correction' : 'missing_refund_reversal_correction',
            ];
        }

        return $result;
    }

    /**
     * Determine whether a historical payment can be processed automatically.
     *
     * @return array{0:string,1:string|null}
     */
    public function eligibility(Invoice $proforma, Company $company): array
    {
        if ($proforma->finalInvoices()->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value])->exists()) {
            return ['manual_review', 'issued_final'];
        }
        $snapshot = $proforma->getCompanySnapshot();
        if ($snapshot === null || !\array_key_exists('is_vat_payer', $snapshot)) {
            return ['manual_review', 'missing_vat_snapshot'];
        }
        if (Typer::assertBool($snapshot['is_vat_payer']) !== $company->isVatPayer()) {
            return ['manual_review', 'vat_status_mismatch'];
        }
        if (!Typer::assertBool($snapshot['is_vat_payer'])) {
            return ['not_required', null];
        }

        return ['eligible', null];
    }
}
