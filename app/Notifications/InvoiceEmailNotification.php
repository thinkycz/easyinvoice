<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\User;
use App\Services\InvoicePaymentService;
use App\Services\InvoicePdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;

class InvoiceEmailNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * Maximum queue attempts.
     */
    public int $tries = 3;

    /**
     * Create a queued invoice email.
     */
    public function __construct(private readonly int $deliveryId, private readonly bool $reminder = false) {}

    /**
     * Delivery-id getter for queue assertions and tracking.
     */
    public function getDeliveryId(): int
    {
        return $this->deliveryId;
    }

    /**
     * Get the notification delivery channels.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Build the snapshot-based invoice email.
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        $delivery = $this->delivery();
        $invoice = Typer::assertInstance($delivery->invoice()->firstOrFail(), Invoice::class);
        $config = Config::inject();

        return (new MailMessage())
            ->from($config->assertString('mail.from.address'), $config->assertString('mail.from.name'))
            ->replyTo($delivery->getReplyTo())
            ->subject($delivery->getSubject())
            ->view(['mail.invoice', 'mail.invoice-text'], [
                'issuer' => $invoice->getCompanySnapshot()['legal_name'] ?? $delivery->getReplyTo(),
                'body' => $delivery->getBody(),
                'number' => $invoice->getNumber(),
                'total' => $invoice->getTotalWithVat() . ' ' . $invoice->getCurrency(),
            ])
            ->attachData(
                Resolver::resolve(InvoicePdfService::class)->contents($invoice),
                match ($invoice->getDocumentType()) {
                    InvoiceDocumentTypeEnum::CREDIT_NOTE => 'credit-note-',
                    InvoiceDocumentTypeEnum::PROFORMA => 'proforma-',
                    InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT => 'advance-tax-document-',
                    InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION => 'advance-tax-correction-',
                    InvoiceDocumentTypeEnum::INVOICE => 'invoice-',
                } . $invoice->getNumber() . '.pdf',
                ['mime' => 'application/pdf'],
            );
    }

    /**
     * Skip terminal deliveries, cancelled documents and reminders for settled invoices.
     */
    public function shouldSend(mixed $notifiable, string $channel): bool
    {
        $delivery = $this->delivery();
        if ($channel !== 'mail' || $delivery->getStatus() !== InvoiceEmailStatusEnum::QUEUED) { return false; }
        $invoice = Typer::assertInstance($delivery->invoice()->firstOrFail(), Invoice::class);
        if ($invoice->getStatus() !== InvoiceStatusEnum::CANCELLED &&
            User::query()->whereKey($delivery->getSentByUserId())->whereNotNull('email_verified_at')->exists() &&
            (!$this->reminder || ($invoice->getStatus() === InvoiceStatusEnum::ISSUED &&
            Resolver::resolve(InvoicePaymentService::class)->summary($invoice)['amount_due'] !== '0.00'))) {
            return true;
        }

        $this->transition([
            'status' => InvoiceEmailStatusEnum::CANCELLED->value,
            'cancelled_at' => Carbon::now(),
        ]);

        return false;
    }

    /**
     * Mark the delivery accepted by the configured mail transport.
     */
    public function afterSending(mixed $notifiable, string $channel, mixed $response): void
    {
        if ($channel !== 'mail') {
            return;
        }

        $this->transition([
            'status' => InvoiceEmailStatusEnum::SENT->value,
            'sent_at' => Carbon::now(),
            'failed_at' => null,
            'transport_message_id' => $response instanceof SentMessage
                ? $response->getSymfonySentMessage()->getMessageId()
                : null,
            'failure_summary' => null,
        ]);
    }

    /**
     * Mark a terminal queue failure without exposing transport details.
     */
    public function failed(Throwable $throwable): void
    {
        Resolver::resolveLogManager()->error('Invoice email delivery failed.', [
            'delivery_id' => $this->deliveryId,
            'exception_class' => $throwable::class,
        ]);
        $this->transition([
            'status' => InvoiceEmailStatusEnum::FAILED->value,
            'failed_at' => Carbon::now(),
            'failure_summary' => \__('Invoice email could not be delivered.'),
        ]);
    }

    /**
     * Use bounded retry delays.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * Load the persisted delivery attempt.
     */
    protected function delivery(): InvoiceEmailDelivery
    {
        return Typer::assertInstance(InvoiceEmailDelivery::query()->whereKey($this->deliveryId)->firstOrFail(), InvoiceEmailDelivery::class);
    }

    /** Serialize terminal transitions with the corresponding audit entry.
     * @param array<string,mixed> $values
     */
    private function transition(array $values): void
    {
        DB::transaction(function () use ($values): void {
            InvoiceEmailDelivery::query()->whereKey($this->deliveryId)->where('status', InvoiceEmailStatusEnum::QUEUED->value)->lockForUpdate()->first()?->update($values);
        });
    }
}
