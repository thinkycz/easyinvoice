<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Services\InvoicePdfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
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
    public function __construct(private readonly int $deliveryId) {}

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
            ->line($delivery->getBody())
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
     * Suppress queued transport after a proforma is cancelled.
     */
    public function shouldSend(mixed $notifiable, string $channel): bool
    {
        $delivery = $this->delivery();
        $invoice = Typer::assertInstance($delivery->invoice()->firstOrFail(), Invoice::class);
        if ($invoice->getStatus() !== InvoiceStatusEnum::CANCELLED) {
            return true;
        }

        $delivery->update([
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

        $this->delivery()->newQuery()->whereKey($this->deliveryId)
            ->where('status', '!=', InvoiceEmailStatusEnum::CANCELLED->value)->update([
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
            'exception' => $throwable,
        ]);
        $this->delivery()->newQuery()->whereKey($this->deliveryId)
            ->where('status', '!=', InvoiceEmailStatusEnum::CANCELLED->value)->update([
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
}
