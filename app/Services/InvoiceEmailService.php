<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\User;
use App\Notifications\InvoiceEmailNotification;
use Illuminate\Notifications\AnonymousNotifiable;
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
        $defaults = $this->messageDefaults($invoice);
        $defaults['body'] = \str_replace(' CZK', ' ' . $invoice->getCurrency(), $defaults['body']);

        return $defaults;
    }

    /**
     * Queue immutable document delivery when its snapshot contains a recipient.
     */
    public function queueAutomatic(Invoice $invoice, Company $company, User $user, string|null $message = null, bool $reminder = false): InvoiceEmailDelivery|null
    {
        if ($user->isGuestOwner()) {
            return null;
        }

        $defaults = $this->defaults($invoice);
        if ($defaults['recipient'] === '') {
            return null;
        }
        $delivery = InvoiceEmailDelivery::query()->create([
            'company_id' => $company->getKey(), 'invoice_id' => $invoice->getKey(), 'sent_by_user_id' => $user->getKey(),
            'recipient' => $defaults['recipient'], 'reply_to' => $company->getEmail(), 'subject' => $defaults['subject'],
            'body' => $message === null ? $defaults['body'] : \strtr($message, ['{number}' => $invoice->getNumber() ?? '', '{amount}' => (new InvoicePaymentService())->summary($invoice)['amount_due'] . ' ' . $invoice->getCurrency(), '{due}' => $invoice->getDueDate()?->toDateString() ?? '']), 'status' => InvoiceEmailStatusEnum::QUEUED->value, 'queued_at' => Carbon::now(),
        ]);
        Resolver::resolveNotificationFactory()->send(
            (new AnonymousNotifiable())->route('mail', $delivery->getRecipient()),
            new InvoiceEmailNotification($delivery->getKey(), $reminder),
        );

        return $delivery;
    }

    /**
     * Return newest-first delivery history for one company-owned invoice.
     *
     * @return list<array{id:int,recipient:string,subject:string,status:string,queued_at:string,sent_at:string|null,failed_at:string|null,cancelled_at:string|null,failure_summary:string|null,sent_by:string}>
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
                'cancelled_at' => $delivery->getCancelledAt()?->toJSON(),
                'failure_summary' => $delivery->getFailureSummary(),
                'sent_by' => $user->getEmail(),
            ];
        }

        return $result;
    }

    /**
     * @return array{recipient:string,subject:string,body:string}
     */
    private function messageDefaults(Invoice $invoice): array
    {
        $company = Typer::assertArray($invoice->getCompanySnapshot());
        $client = Typer::assertArray($invoice->getClientSnapshot());
        $companyName = Typer::assertString($company['legal_name'] ?? null);
        $number = Typer::assertString($invoice->getNumber());
        if (\in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT, InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION], true)) {
            $isCorrection = $invoice->getDocumentType() === InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION;

            return [
                'recipient' => Typer::assertNullableString($client['email'] ?? null) ?? '',
                'subject' => Typer::assertString(\__($isCorrection
                    ? 'Opravný daňový doklad k přijaté platbě :number – :company'
                    : 'Daňový doklad k přijaté platbě :number – :company', [
                        'number' => $number, 'company' => $companyName,
                    ])),
                'body' => Typer::assertString(\__($isCorrection
                    ? 'Advance tax correction email default body.'
                    : 'Advance tax document email default body.', [
                        'number' => $number,
                        'total' => \number_format(\abs((float) $invoice->getTotalWithVat()), 2, ',', ' '),
                        'tax_date' => Typer::assertInstance($invoice->getTaxDate(), Carbon::class)->format('d. m. Y'),
                        'company' => $companyName,
                    ])),
            ];
        }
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
        if ($invoice->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA) {
            return [
                'recipient' => Typer::assertNullableString($client['email'] ?? null) ?? '',
                'subject' => Typer::assertString(\__('Zálohová faktura :number – :company', [
                    'number' => $number,
                    'company' => $companyName,
                ])),
                'body' => Typer::assertString(\__('Proforma email default body.', [
                    'number' => $number,
                    'total' => \number_format((float) $invoice->getTotalWithVat(), 2, ',', ' '),
                    'due_date' => Typer::assertInstance($invoice->getDueDate(), Carbon::class)->format('d. m. Y'),
                    'company' => $companyName,
                ])),
            ];
        }

        $summary = Resolver::resolve(InvoicePaymentService::class)->summary($invoice);
        $isPartial = $summary['state'] === InvoicePaymentStateEnum::PARTIAL->value;
        $hasAdvance = $summary['advance_applied_amount'] !== '0.00';

        return [
            'recipient' => Typer::assertNullableString($client['email'] ?? null) ?? '',
            'subject' => Typer::assertString(\__('Faktura :number – :company', [
                'number' => $number,
                'company' => $companyName,
            ])),
            'body' => Typer::assertString(\__($hasAdvance ? 'Final invoice email default body.' : ($isPartial ? 'Invoice email default body outstanding.' : 'Invoice email default body.'), [
                'number' => $number,
                'total' => \number_format((float) $invoice->getTotalWithVat(), 2, ',', ' '),
                'advance' => \number_format((float) $summary['advance_applied_amount'], 2, ',', ' '),
                'remaining' => \number_format((float) $summary['amount_due'], 2, ',', ' '),
                'due_date' => Typer::assertInstance($invoice->getDueDate(), Carbon::class)->format('d. m. Y'),
                'company' => $companyName,
            ])),
        ];
    }
}
