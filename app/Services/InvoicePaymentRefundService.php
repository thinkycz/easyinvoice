<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoicePaymentRefundService
{
    /**
     * Record one completed refund and its required VAT correction.
     */
    public function record(
        Invoice $proforma,
        InvoicePayment $payment,
        Company $company,
        User $user,
        string $amount,
        string $refundedOn,
        string $reason,
        string|null $reference,
        string|null $note,
    ): InvoicePaymentRefund {
        return DB::transaction(function () use ($proforma, $payment, $company, $user, $amount, $refundedOn, $reason, $reference, $note): InvoicePaymentRefund {
            [$lockedProforma, $lockedPayment] = $this->lockRefundable($proforma, $payment, $company);
            $amountCents = $this->toCents($amount);
            if ($amountCents <= 0 || $amountCents > $this->netAmountCents($lockedPayment)) {
                throw new ConflictHttpException('Refund exceeds the refundable payment balance.');
            }
            $refund = InvoicePaymentRefund::query()->create([
                'company_id' => $company->getKey(), 'invoice_id' => $lockedProforma->getKey(),
                'invoice_payment_id' => $lockedPayment->getKey(), 'recorded_by_user_id' => $user->getKey(),
                'amount' => $this->formatCents($amountCents), 'refunded_on' => $refundedOn, 'reason' => $reason,
                'reference' => $reference, 'note' => $note,
            ]);
            if ($this->requiresTaxCorrection($lockedProforma, $company)) {
                (new AdvanceTaxDocumentService())->correctForRefund($lockedProforma, $lockedPayment, $refund, $company, $user);
            }
            (new InvoicePaymentService())->recalculate($lockedProforma);

            return Typer::assertInstance($refund->refresh(), InvoicePaymentRefund::class);
        }, 5);
    }

    /**
     * Reverse one erroneous refund and issue an exact positive VAT correction.
     */
    public function reverse(
        Invoice $proforma,
        InvoicePayment $payment,
        InvoicePaymentRefund $refund,
        Company $company,
        User $user,
        string $reason,
    ): InvoicePaymentRefund {
        return DB::transaction(function () use ($proforma, $payment, $refund, $company, $user, $reason): InvoicePaymentRefund {
            [$lockedProforma, $lockedPayment] = $this->lockRefundable($proforma, $payment, $company);
            $lockedRefund = Typer::assertInstance(
                InvoicePaymentRefund::query()->where('company_id', $company->getKey())
                    ->where('invoice_id', $lockedProforma->getKey())->where('invoice_payment_id', $lockedPayment->getKey())
                    ->whereKey($refund->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePaymentRefund::class,
            );
            if ($lockedRefund->getReversedAt() !== null) { throw new ConflictHttpException('Refund is already reversed.'); }
            $lockedRefund->update([
                'reversed_at' => Carbon::now(), 'reversed_by_user_id' => $user->getKey(), 'reversal_reason' => $reason,
            ]);
            if ($this->requiresTaxCorrection($lockedProforma, $company)) {
                (new AdvanceTaxDocumentService())->correctForRefundReversal($lockedProforma, $lockedPayment, $lockedRefund, $company, $user);
            }
            (new InvoicePaymentService())->recalculate($lockedProforma);

            return Typer::assertInstance($lockedRefund->refresh(), InvoicePaymentRefund::class);
        }, 5);
    }

    /**
     * Return the current unrefunded value of one active payment.
     */
    public function netAmount(InvoicePayment $payment): string { return $this->formatCents($this->netAmountCents($payment)); }

    /**
     * Return active refunded cents for one payment.
     */
    public function refundedCents(InvoicePayment $payment): int
    {
        $total = 0;
        foreach ($payment->refunds()->whereNull('reversed_at')->get() as $refund) { $total += $this->toCents($refund->getAmount()); }

        return $total;
    }

    /**
     * Lock and validate the proforma/payment refund boundary.
     *
     * @return array{0:Invoice,1:InvoicePayment}
     */
    protected function lockRefundable(Invoice $proforma, InvoicePayment $payment, Company $company): array
    {
        $lockedProforma = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($proforma->getKey())->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
        if ($lockedProforma->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA ||
            !\in_array($lockedProforma->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only an issued proforma may receive a refund.');
        }
        if ($lockedProforma->finalInvoices()->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value])->exists()) {
            throw new ConflictHttpException('Refunds after final invoice issue require manual reconciliation.');
        }
        $lockedPayment = Typer::assertInstance(
            InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $lockedProforma->getKey())
                ->whereKey($payment->getKey())->lockForUpdate()->firstOrFail(),
            InvoicePayment::class,
        );
        if ($lockedPayment->getReversedAt() !== null || $lockedPayment->advanceAllocations()->exists()) {
            throw new ConflictHttpException('Reversed or allocated payments cannot be refunded.');
        }
        $lockedPayment->refunds()->lockForUpdate()->get();

        return [$lockedProforma, $lockedPayment];
    }

    /**
     * Determine whether immutable VAT correction documents are required.
     */
    protected function requiresTaxCorrection(Invoice $proforma, Company $company): bool
    {
        return (new AdvanceTaxDocumentService())->requiresForPayment($proforma, $company);
    }

    /**
     * Return current unrefunded cents.
     */
    protected function netAmountCents(InvoicePayment $payment): int
    {
        return \max($this->toCents($payment->getAmount()) - $this->refundedCents($payment), 0);
    }

    /**
     * Convert a positive decimal amount to cents.
     */
    protected function toCents(string $amount): int
    {
        if (\preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $amount) !== 1) { throw new InvalidArgumentException('Invalid currency amount.'); }
        [$whole, $fraction] = \array_pad(\explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');
    }

    /**
     * Format integer cents.
     */
    protected function formatCents(int $cents): string
    {
        return \intdiv($cents, 100) . '.' . \mb_str_pad((string) ($cents % 100), 2, '0', \STR_PAD_LEFT);
    }
}
