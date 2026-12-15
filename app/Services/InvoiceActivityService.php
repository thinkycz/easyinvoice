<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceActivityService
{
    /**
     * Listen to document transitions within the originating transaction.
     */
    public static function register(): void
    {
        Invoice::updating(static function (Invoice $invoice): void {
            if ($invoice->getRawOriginal('issued_at') !== null && \array_diff(\array_keys($invoice->getDirty()), ['status', 'paid_at', 'cancelled_at', 'cancelled_by_user_id', 'cancellation_reason', 'pdf_path', 'pdf_generated_at', 'updated_at']) !== []){
                throw new ConflictHttpException('Issued document content is immutable.');
            }
        });
        Invoice::created(static function (Invoice $invoice): void {
            if (\array_key_exists('issued_at', $invoice->getAttributes()) && $invoice->getIssuedAt() !== null){self::issued($invoice); }
        });
        Invoice::updated(static function (Invoice $invoice): void {
            if ($invoice->wasChanged('issued_at') && $invoice->getIssuedAt() !== null){self::issued($invoice); }
            if ($invoice->wasChanged('cancelled_at') && $invoice->getCancelledAt() !== null){self::append($invoice, 'cancelled'); }
        });
        InvoicePayment::created(static function (InvoicePayment $payment): void {self::append($payment, 'payment'); });
        InvoicePaymentRefund::created(static function (InvoicePaymentRefund $refund): void {self::append($refund, 'refund'); });
        InvoicePayment::updated(static function (InvoicePayment $payment): void {
            if ($payment->wasChanged('reversed_at')){self::append($payment, 'payment_reversal'); }
        });
        InvoicePaymentRefund::updated(static function (InvoicePaymentRefund $refund): void {
            if ($refund->wasChanged('reversed_at')){self::append($refund, 'refund_reversal'); }
        });
        InvoiceEmailDelivery::created(static function (InvoiceEmailDelivery $delivery): void {self::append($delivery, 'email_queued'); });
        InvoiceEmailDelivery::updated(static function (InvoiceEmailDelivery $delivery): void {
            if ($delivery->wasChanged('status')){self::append($delivery, 'email_' . $delivery->getStatus()->value); }
        });
    }

    /**
     * Internal notes are never written to invoice snapshots.
     */
    public static function append(Invoice|InvoiceEmailDelivery|InvoicePayment|InvoicePaymentRefund $record, string $event, string|null $note = null): void
    {
        DB::table('invoice_activities')->insert([
            'company_id' => $record->getCompanyId(), 'invoice_id' => $record instanceof Invoice ? Typer::assertInt($record->getKey()) : $record->getInvoiceId(),
            'event' => $event, 'source_id' => $record->getKey(), 'note' => $note, 'created_at' => \now(),
        ]);
    }

    /**
     * Record both sides of a corrective document.
     */
    private static function issued(Invoice $invoice): void
    {
        self::append($invoice, 'issued');
        if (\array_key_exists('corrected_invoice_id', $invoice->getAttributes()) && $invoice->getCorrectedInvoiceId() !== null){
            $original = Invoice::query()->where('company_id', $invoice->getCompanyId())->whereKey($invoice->getCorrectedInvoiceId())->firstOrFail();
            self::append($original, 'corrected', $invoice->getNumber());
        }
    }
}
