<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceAllocation;
use App\Models\InvoiceItem;
use App\Models\Project;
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
            'registration_number' => $company->getRegistrationNumber(), 'vat_number' => $company->getVatNumber(),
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
        $dueDate = $invoice->getDueDate();
        $data = [
            'id' => $invoice->getKey(), 'client_id' => $invoice->getClientId(), 'client_name' => $client->getName(),
            'project_id' => $invoice->getProjectId(), 'project_name' => $project?->getName(), 'number' => $invoice->getNumber(),
            'variable_symbol' => $invoice->getVariableSymbol(), 'issue_date' => $invoice->getIssueDate()->toDateString(),
            'tax_date' => $invoice->getTaxDate()?->toDateString(), 'due_date' => $dueDate?->toDateString(),
            'currency' => $invoice->getCurrency(), 'notes' => $invoice->getNotes(), 'total_without_vat' => $invoice->getTotalWithoutVat(),
            'total_vat' => $invoice->getTotalVat(), 'total_with_vat' => $invoice->getTotalWithVat(), 'status' => $invoice->getStatus()->value,
            'document_type' => $invoice->getDocumentType()->value,
            'source_proforma_id' => $invoice->getSourceProformaId(),
            'source_proforma_number' => $sourceProforma?->getNumber(),
            'final_invoice_id' => $finalInvoice?->getKey(),
            'final_invoice_number' => $finalInvoice?->getNumber(),
            'advance_applied_amount' => $invoice->getAdvanceAppliedAmount(),
            'corrected_invoice_id' => $invoice->getCorrectedInvoiceId(), 'corrected_invoice_number' => $correctedInvoice?->getNumber(),
            'correction_reason' => $invoice->getCorrectionReason(), 'correction_date' => $invoice->getCorrectionDate()?->toDateString(),
            'issued_at' => $invoice->getIssuedAt()?->toJSON(), 'paid_at' => $invoice->getPaidAt()?->toDateString(),
            'cancelled_at' => $invoice->getCancelledAt()?->toJSON(), 'cancellation_reason' => $invoice->getCancellationReason(),
            'can_cancel' => Resolver::resolve(InvoiceCancellationService::class)->canCancel($invoice),
            'overdue' => $invoice->getStatus() === InvoiceStatusEnum::ISSUED && $dueDate?->lt(Carbon::today()) === true &&
                $paymentSummary !== null && $paymentSummary['amount_due'] !== '0.00',
            'payment_summary' => $paymentSummary,
        ];

        if ($withItems) {
            $data['items'] = $invoice->items()->get()->map(static fn(InvoiceItem $item): array => [
                'id' => $item->getKey(), 'corrected_invoice_item_id' => $item->getCorrectedInvoiceItemId(),
                'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
                'unit_price_without_vat' => $item->getUnitPriceWithoutVat(), 'vat_rate' => $item->getVatRateSnapshot(),
                'total_without_vat' => $item->getTotalWithoutVat(), 'total_vat' => $item->getTotalVat(), 'total_with_vat' => $item->getTotalWithVat(),
            ])->all();
            $data['payments'] = \in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true)
                ? Resolver::resolve(InvoicePaymentService::class)->history($invoice)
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
        }

        return $data;
    }
}
