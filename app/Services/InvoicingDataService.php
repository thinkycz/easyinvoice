<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceAllocation;
use App\Models\InvoiceAdvanceTaxCorrection;
use App\Models\InvoiceAdvanceTaxDocument;
use App\Models\InvoiceAdvanceTaxLine;
use App\Models\InvoiceItem;
use App\Models\InvoicePaymentRefund;
use App\Models\InvoiceVatSettlementLine;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class InvoicingDataService
{
    /**
     * @return array<string, bool|int|string|null>
     */
    public function company(Company $company): array
    {
        return [
            'id' => $company->getKey(), 'legal_name' => $company->getLegalName(), 'display_name' => $company->getDisplayName(),
            'document_language' => $company->getDocumentLanguage(), 'bic' => $company->getBic(), 'register_entry' => $company->getRegisterEntry(), 'registration_number' => $company->getRegistrationNumber(), 'vat_number' => $company->getVatNumber(),
            'is_vat_payer' => $company->isVatPayer(), 'street' => $company->getStreet(), 'city' => $company->getCity(),
            'postal_code' => $company->getPostalCode(), 'country_code' => $company->getCountryCode(), 'email' => $company->getEmail(),
            'phone' => $company->getPhone(), 'bank_account' => $company->getBankAccount(), 'bank_code' => $company->getBankCode(),
            'default_due_days' => $company->getDefaultDueDays(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function client(Client $client): array
    {
        return [
            'id' => $client->getKey(), 'name' => $client->getName(), 'registration_number' => $client->getRegistrationNumber(),
            'vat_number' => $client->getVatNumber(), 'street' => $client->getStreet(), 'city' => $client->getCity(),
            'postal_code' => $client->getPostalCode(), 'country_code' => $client->getCountryCode(), 'email' => $client->getEmail(),
            'phone' => $client->getPhone(), 'payment_due_days' => $client->getPaymentDueDays(), 'notes' => $client->getNotes(),
            'archived_at' => $client->getArchivedAt()?->toJSON(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function project(Project $project): array
    {
        $client = Typer::assertInstance($project->client()->firstOrFail(), Client::class);

        return [
            'id' => $project->getKey(), 'client_id' => $project->getClientId(), 'client_name' => $client->getName(),
            'name' => $project->getName(), 'project_number' => $project->getProjectNumber(), 'contract_number' => $project->getContractNumber(),
            'hourly_rate' => $project->getHourlyRate(), 'payment_due_days' => $project->getPaymentDueDays(),
            'status' => $project->getStatus()->value, 'notes' => $project->getNotes(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function invoice(Invoice $invoice, bool $withItems = false): array
    {
        $client = Typer::assertInstance($invoice->client()->firstOrFail(), Client::class);
        $project = $invoice->getProjectId() === null ? null : Typer::assertInstance($invoice->project()->first(), Project::class);
        $paymentSummary = \in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true) &&
            \in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)
            ? Resolver::resolve(InvoicePaymentService::class)->summary($invoice)
            : null;
        $correctedInvoice = $invoice->getCorrectedInvoiceId() === null ? null : Typer::assertInstance($invoice->correctedInvoice()->first(), Invoice::class);
        $sourceProforma = $invoice->getSourceProformaId() === null ? null : Typer::assertInstance($invoice->sourceProforma()->first(), Invoice::class);
        $finalInvoice = $invoice->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA
            ? $invoice->finalInvoices()->first()
            : null;
        $currentAdvanceCorrection = InvoiceAdvanceTaxCorrection::query()->where('company_id', $invoice->getCompanyId())
            ->where('correction_document_id', $invoice->getKey())->first();
        $advanceTaxLink = $currentAdvanceCorrection === null
            ? InvoiceAdvanceTaxDocument::query()->where('company_id', $invoice->getCompanyId())
                ->where(static function (Builder $query) use ($invoice): void {
                    $query->where('tax_document_id', $invoice->getKey())->orWhere('correction_document_id', $invoice->getKey());
                })->first()
            : $currentAdvanceCorrection->advanceTaxDocument()->first();
        $advanceTaxSource = null;
        if ($advanceTaxLink !== null) {
            $proforma = Typer::assertInstance($advanceTaxLink->proforma()->firstOrFail(), Invoice::class);
            $payment = $advanceTaxLink->invoicePayment()->firstOrFail();
            $originalDocument = Typer::assertInstance($advanceTaxLink->taxDocument()->firstOrFail(), Invoice::class);
            $correctionHistory = $this->advanceTaxCorrections($advanceTaxLink);
            $firstCorrection = $correctionHistory[0] ?? null;
            $currentlyCorrected = $currentAdvanceCorrection === null
                ? null
                : Typer::assertInstance($currentAdvanceCorrection->correctsDocument()->firstOrFail(), Invoice::class);
            $currentRefund = $currentAdvanceCorrection?->getInvoicePaymentRefundId() === null
                ? null
                : Typer::assertInstance($currentAdvanceCorrection->invoicePaymentRefund()->firstOrFail(), InvoicePaymentRefund::class);
            $advanceTaxSource = [
                'proforma_id' => $proforma->getKey(), 'proforma_number' => $proforma->getNumber(),
                'payment_id' => $payment->getKey(), 'paid_on' => $payment->getPaidOn()->toDateString(),
                'original_document_id' => $originalDocument->getKey(), 'original_document_number' => $originalDocument->getNumber(),
                'correction_document_id' => $firstCorrection['correction_document_id'] ?? null,
                'correction_document_number' => $firstCorrection['correction_document_number'] ?? null,
                'current_correction_cause' => $currentAdvanceCorrection?->getCause()->value,
                'current_refund_id' => $currentAdvanceCorrection?->getInvoicePaymentRefundId(),
                'current_refund_reason' => $currentRefund?->getReason(),
                'current_refund_reference' => $currentRefund?->getReference(),
                'current_refund_reversal_reason' => $currentRefund?->getReversalReason(),
                'current_corrects_document_id' => $currentlyCorrected?->getKey(),
                'current_corrects_document_number' => $currentlyCorrected?->getNumber(),
                'corrections' => $correctionHistory,
            ];
        }
        $dueDate = $invoice->getDueDate();
        $data = [
            'id' => $invoice->getKey(), 'client_id' => $invoice->getClientId(), 'client_name' => $client->getName(),
            'project_id' => $invoice->getProjectId(), 'project_name' => $project?->getName(), 'number' => $invoice->getNumber(),
            'variable_symbol' => $invoice->getVariableSymbol(), 'issue_date' => $invoice->getIssueDate()->toDateString(),
            'tax_date' => $invoice->getTaxDate()?->toDateString(), 'due_date' => $dueDate?->toDateString(),
            'payment_qr' => $withItems && $paymentSummary !== null ? Resolver::resolve(PaymentQrService::class)->image($invoice, $paymentSummary['amount_due']) : null,
            'exchange_rate' => $invoice->getExchangeRate(), 'rate_source' => $invoice->getRateSource(), 'rate_date' => $invoice->getRateDate(),
            'currency' => $invoice->getCurrency(), 'notes' => $invoice->getNotes(), 'total_without_vat' => $invoice->getTotalWithoutVat(),
            'total_vat' => $invoice->getTotalVat(), 'total_with_vat' => $invoice->getTotalWithVat(), 'status' => $invoice->getStatus()->value,
            'document_type' => $invoice->getDocumentType()->value,
            'source_proforma_id' => $invoice->getSourceProformaId(),
            'source_proforma_number' => $sourceProforma?->getNumber(),
            'final_invoice_id' => $finalInvoice?->getKey(),
            'final_invoice_number' => $finalInvoice?->getNumber(),
            'final_invoice_status' => $finalInvoice?->getStatus()->value,
            'advance_applied_amount' => $invoice->getAdvanceAppliedAmount(),
            'corrected_invoice_id' => $invoice->getCorrectedInvoiceId(), 'corrected_invoice_number' => $correctedInvoice?->getNumber(),
            'correction_reason' => $invoice->getCorrectionReason(), 'correction_date' => $invoice->getCorrectionDate()?->toDateString(),
            'issued_at' => $invoice->getIssuedAt()?->toJSON(), 'paid_at' => $invoice->getPaidAt()?->toDateString(),
            'cancelled_at' => $invoice->getCancelledAt()?->toJSON(), 'cancellation_reason' => $invoice->getCancellationReason(),
            'can_cancel' => Resolver::resolve(InvoiceCancellationService::class)->canCancel($invoice),
            'overdue' => $invoice->getStatus() === InvoiceStatusEnum::ISSUED && $dueDate !== null && $dueDate->toDateString() < Carbon::today('Europe/Prague')->toDateString() &&
                $paymentSummary !== null && $paymentSummary['amount_due'] !== '0.00',
            'payment_summary' => $paymentSummary,
            'advance_tax_source' => $advanceTaxSource,
        ];

        if ($withItems) {
            $data['items'] = $invoice->items()->get()->map(static fn(InvoiceItem $item): array => [
                'id' => $item->getKey(), 'corrected_invoice_item_id' => $item->getCorrectedInvoiceItemId(),
                'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
                'unit_price_without_vat' => $item->getUnitPriceWithoutVat(), 'vat_rate' => $item->getVatRateSnapshot(),
                'total_without_vat' => $item->getTotalWithoutVat(), 'total_vat' => $item->getTotalVat(), 'total_with_vat' => $item->getTotalWithVat(),
            ])->all();
            $data['payments'] = \in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true)
                ? $this->paymentHistory($invoice)
                : [];
            $data['advance_allocations'] = $invoice->advanceAllocations()->get()
                ->map(static function (InvoiceAdvanceAllocation $allocation): array {
                    $payment = $allocation->invoicePayment()->firstOrFail();

                    return [
                        'id' => $allocation->getKey(),
                        'amount' => $allocation->getAmount(),
                        'proforma_id' => $allocation->getProformaId(),
                        'payment_id' => $allocation->getInvoicePaymentId(),
                        'paid_on' => $payment->getPaidOn()->toDateString(),
                    ];
                })->all();
            $data['credit_notes'] = $invoice->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE
                ? $invoice->creditNotes()->get()->map(static fn(Invoice $credit): array => [
                    'id' => $credit->getKey(), 'number' => $credit->getNumber(), 'status' => $credit->getStatus()->value,
                    'issue_date' => $credit->getIssueDate()->toDateString(), 'total_with_vat' => $credit->getTotalWithVat(),
                ])->all()
                : [];
            $data['advance_tax_lines'] = $invoice->advanceTaxLines()->get()->map(static fn(InvoiceAdvanceTaxLine $line): array => [
                'vat_rate' => $line->getVatRate(), 'base_amount' => $line->getBaseAmount(),
                'vat_amount' => $line->getVatAmount(), 'gross_amount' => $line->getGrossAmount(),
            ])->all();
            $data['vat_settlement_lines'] = $invoice->vatSettlementLines()->get()->map(static fn(InvoiceVatSettlementLine $line): array => [
                'vat_rate' => $line->getVatRate(), 'supply_base_amount' => $line->getSupplyBaseAmount(),
                'supply_vat_amount' => $line->getSupplyVatAmount(), 'supply_gross_amount' => $line->getSupplyGrossAmount(),
                'advance_base_amount' => $line->getAdvanceBaseAmount(), 'advance_vat_amount' => $line->getAdvanceVatAmount(),
                'advance_gross_amount' => $line->getAdvanceGrossAmount(), 'difference_base_amount' => $line->getDifferenceBaseAmount(),
                'difference_vat_amount' => $line->getDifferenceVatAmount(), 'difference_gross_amount' => $line->getDifferenceGrossAmount(),
            ])->all();
            $data['advance_tax_documents'] = $invoice->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA
                ? InvoiceAdvanceTaxDocument::query()->where('company_id', $invoice->getCompanyId())->where('proforma_id', $invoice->getKey())
                    ->latest('created_at')->get()->map(static function (InvoiceAdvanceTaxDocument $link): array {
                        $payment = $link->invoicePayment()->firstOrFail();
                        $original = Typer::assertInstance($link->taxDocument()->firstOrFail(), Invoice::class);
                        $corrections = (new InvoicingDataService())->advanceTaxCorrections($link);
                        $firstCorrection = $corrections[0] ?? null;

                        return [
                            'proforma_id' => $link->getProformaId(), 'proforma_number' => null,
                            'payment_id' => $link->getInvoicePaymentId(), 'paid_on' => $payment->getPaidOn()->toDateString(),
                            'original_document_id' => $original->getKey(), 'original_document_number' => $original->getNumber(),
                            'correction_document_id' => $firstCorrection['correction_document_id'] ?? null,
                            'correction_document_number' => $firstCorrection['correction_document_number'] ?? null,
                            'current_correction_cause' => null, 'current_refund_id' => null,
                            'current_refund_reason' => null, 'current_refund_reference' => null,
                            'current_refund_reversal_reason' => null,
                            'current_corrects_document_id' => null, 'current_corrects_document_number' => null,
                            'corrections' => $corrections,
                        ];
                    })->all()
                : [];
        }

        return $data;
    }

    /**
     * Return payment history enriched with nested refund audits.
     *
     * @return list<array<string, mixed>>
     */
    protected function paymentHistory(Invoice $invoice): array
    {
        $history = Resolver::resolve(InvoicePaymentService::class)->history($invoice);
        foreach ($history as &$paymentData) {
            $payment = $invoice->payments()->whereKey(Typer::assertInt($paymentData['id']))->firstOrFail();
            $paymentData['refundable_amount'] = (new InvoicePaymentRefundService())->netAmount($payment);
            $paymentData['refunds'] = $payment->refunds()->latest('refunded_on')->latest('id')->get()
                ->map(static function (InvoicePaymentRefund $refund): array {
                    $recordedBy = $refund->recordedByUser()->firstOrFail();
                    $reversedBy = $refund->getReversedByUserId() === null ? null : $refund->reversedByUser()->firstOrFail();
                    $corrections = $refund->advanceTaxCorrections()->get()->map(static function (InvoiceAdvanceTaxCorrection $link): array {
                        $document = Typer::assertInstance($link->correctionDocument()->firstOrFail(), Invoice::class);

                        return [
                            'id' => $link->getKey(), 'cause' => $link->getCause()->value,
                            'document_id' => $document->getKey(), 'document_number' => $document->getNumber(),
                        ];
                    })->all();

                    return [
                        'id' => $refund->getKey(), 'amount' => $refund->getAmount(),
                        'refunded_on' => $refund->getRefundedOn()->toDateString(), 'reason' => $refund->getReason(),
                        'reference' => $refund->getReference(), 'note' => $refund->getNote(),
                        'reversed_at' => $refund->getReversedAt()?->toJSON(), 'reversal_reason' => $refund->getReversalReason(),
                        'recorded_by' => $recordedBy->auditLabel(), 'reversed_by' => $reversedBy?->auditLabel(),
                        'corrections' => $corrections,
                    ];
                })->all();
        }
        unset($paymentData);

        return $history;
    }

    /**
     * Return ordered correction lineage for one original advance document.
     *
     * @return list<array{id:int,cause:string,refund_id:int|null,corrects_document_id:int,correction_document_id:int,correction_document_number:string|null}>
     */
    protected function advanceTaxCorrections(InvoiceAdvanceTaxDocument $link): array
    {
        return \array_values($link->corrections()->oldest('created_at')->oldest('id')->get()
            ->map(static function (InvoiceAdvanceTaxCorrection $correction): array {
                $document = Typer::assertInstance($correction->correctionDocument()->firstOrFail(), Invoice::class);

                return [
                    'id' => $correction->getKey(), 'cause' => $correction->getCause()->value,
                    'refund_id' => $correction->getInvoicePaymentRefundId(),
                    'corrects_document_id' => $correction->getCorrectsDocumentId(),
                    'correction_document_id' => $document->getKey(), 'correction_document_number' => $document->getNumber(),
                ];
            })->all());
    }
}
