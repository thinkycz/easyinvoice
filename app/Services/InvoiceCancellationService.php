<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\InvoicePayment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceCancellationService
{
    /**
     * Internally cancel an eligible invoice while preserving its number and artifacts.
     */
    public function cancel(Invoice $invoice, Company $company, User $user, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $company, $user, $reason): Invoice {
            $locked = Typer::assertInstance(
                Invoice::query()->where('company_id', $company->getKey())->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail(),
                Invoice::class,
            );
            if (!\in_array($locked->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true) ||
                $locked->getStatus() !== InvoiceStatusEnum::ISSUED) {
                throw new ConflictHttpException('Only active issued invoices may be cancelled internally.');
            }
            if (\mb_trim($reason) === '') { throw new ConflictHttpException('Cancellation reason is required.'); }
            if ($this->hasNetPayment($locked)) {
                throw new ConflictHttpException('An invoice with payments cannot be cancelled internally.');
            }
            if ($locked->advanceAllocations()->exists()) {
                throw new ConflictHttpException('An invoice with an applied advance cannot be cancelled internally.');
            }
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE &&
                Invoice::query()->where('company_id', $company->getKey())->where('corrected_invoice_id', $locked->getKey())->exists()) {
                throw new ConflictHttpException('An invoice with credit notes cannot be cancelled internally.');
            }
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA && $locked->finalInvoices()->exists()) {
                throw new ConflictHttpException('A proforma with a final invoice cannot be cancelled.');
            }
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE && InvoiceEmailDelivery::query()
                ->where('company_id', $company->getKey())->where('invoice_id', $locked->getKey())
                ->whereIn('status', [InvoiceEmailStatusEnum::QUEUED->value, InvoiceEmailStatusEnum::SENT->value])->exists()) {
                throw new ConflictHttpException('An emailed invoice cannot be cancelled internally.');
            }

            $locked->update([
                'status' => InvoiceStatusEnum::CANCELLED->value,
                'cancelled_at' => Carbon::now(),
                'cancelled_by_user_id' => $user->getKey(),
                'cancellation_reason' => $reason,
            ]);
            if ($locked->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA) {
                InvoiceEmailDelivery::query()->where('company_id', $company->getKey())
                    ->where('invoice_id', $locked->getKey())
                    ->where('status', InvoiceEmailStatusEnum::QUEUED->value)->lockForUpdate()->get()->each(static fn(InvoiceEmailDelivery $delivery): bool => $delivery->update([
                        'status' => InvoiceEmailStatusEnum::CANCELLED->value,
                        'cancelled_at' => Carbon::now(),
                    ]));
            }

            return Typer::assertInstance($locked->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Report whether the invoice currently qualifies for internal cancellation.
     */
    public function canCancel(Invoice $invoice): bool
    {
        if (!\in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true) ||
            $invoice->getStatus() !== InvoiceStatusEnum::ISSUED ||
            $this->hasNetPayment($invoice) ||
            $invoice->advanceAllocations()->exists()) {
            return false;
        }
        if ($invoice->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA) {
            return !$invoice->finalInvoices()->exists();
        }

        return !Invoice::query()->where('company_id', $invoice->getCompanyId())->where('corrected_invoice_id', $invoice->getKey())->exists() &&
            !InvoiceEmailDelivery::query()->where('company_id', $invoice->getCompanyId())->where('invoice_id', $invoice->getKey())
                ->whereIn('status', [InvoiceEmailStatusEnum::QUEUED->value, InvoiceEmailStatusEnum::SENT->value])->exists();
    }

    /**
     * Determine whether an invoice retains commercial payment value after refunds.
     */
    protected function hasNetPayment(Invoice $invoice): bool
    {
        $refunds = new InvoicePaymentRefundService();
        $payments = InvoicePayment::query()->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())->whereNull('reversed_at')->get();
        foreach ($payments as $payment) {
            if ($refunds->netAmount($payment) !== '0.00') { return true; }
        }

        return false;
    }
}
