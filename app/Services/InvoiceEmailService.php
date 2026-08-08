<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\User;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceEmailService
{
    /**
     * Build Czech composer defaults from immutable issue-time snapshots.
     *
     * @return array{recipient:string,subject:string,body:string}
     */
    public function defaults(Invoice $invoice): array
    {
        $company = Typer::assertArray($invoice->getCompanySnapshot());
        $client = Typer::assertArray($invoice->getClientSnapshot());
        $companyName = Typer::assertString($company['legal_name'] ?? null);
        $number = Typer::assertString($invoice->getNumber());
        if ($invoice->getDocumentType() === InvoiceDocumentTypeEnum::CREDIT_NOTE) {
            return [
                'recipient' => Typer::assertNullableString($client['email'] ?? null) ?? '',
                'subject' => Typer::assertString(\__('Opravný doklad :number – :company', ['number' => $number, 'company' => $companyName])),
                'body' => Typer::assertString(\__('Credit note email default body.', [
                    'number' => $number,
                    'original_number' => Typer::assertInstance($invoice->correctedInvoice()->firstOrFail(), Invoice::class)->getNumber(),
                    'total' => \number_format(\abs((float) $invoice->getTotalWithVat()), 2, ',', ' '),
                    'company' => $companyName,
                ])),
            ];
        }

        $summary = Resolver::resolve(InvoicePaymentService::class)->summary($invoice);
        $isPartial = $summary['state'] === InvoicePaymentStateEnum::PARTIAL->value;

        return [
            'recipient' => Typer::assertNullableString($client['email'] ?? null) ?? '',
            'subject' => Typer::assertString(\__('Faktura :number – :company', [
                'number' => $number,
                'company' => $companyName,
            ])),
            'body' => Typer::assertString(\__($isPartial ? 'Invoice email default body outstanding.' : 'Invoice email default body.', [
                'number' => $number,
                'total' => \number_format((float) $invoice->getTotalWithVat(), 2, ',', ' '),
                'remaining' => \number_format((float) $summary['amount_due'], 2, ',', ' '),
                'due_date' => Typer::assertInstance($invoice->getDueDate(), Carbon::class)->format('d. m. Y'),
                'company' => $companyName,
            ])),
        ];
    }

    /**
     * Return newest-first delivery history for one company-owned invoice.
     *
     * @return list<array{id:int,recipient:string,subject:string,status:string,queued_at:string,sent_at:string|null,failed_at:string|null,failure_summary:string|null,sent_by:string}>
     */
    public function deliveries(Invoice $invoice): array
    {
        $deliveries = InvoiceEmailDelivery::query()
            ->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())
            ->latest('created_at')
            ->get();
        $result = [];

        foreach ($deliveries as $delivery) {
            $user = Typer::assertInstance($delivery->sentByUser()->firstOrFail(), User::class);

            $result[] = [
                'id' => $delivery->getKey(),
                'recipient' => $delivery->getRecipient(),
                'subject' => $delivery->getSubject(),
                'status' => $delivery->getStatus()->value,
                'queued_at' => $delivery->getQueuedAt()->toJSON(),
                'sent_at' => $delivery->getSentAt()?->toJSON(),
                'failed_at' => $delivery->getFailedAt()?->toJSON(),
                'failure_summary' => $delivery->getFailureSummary(),
                'sent_by' => $user->getEmail(),
            ];
        }

        return $result;
    }
}
