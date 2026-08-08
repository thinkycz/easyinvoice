<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoicePaymentService
{
    /**
     * Record one payment and synchronize invoice settlement.
     */
    public function record(
        Invoice $invoice,
        Company $company,
        User $user,
        string $amount,
        string $paidOn,
        InvoicePaymentSourceEnum $source,
        string|null $variableSymbol,
        string|null $reference,
        string|null $note,
    ): InvoicePayment {
        return DB::transaction(function () use ($invoice, $company, $user, $amount, $paidOn, $source, $variableSymbol, $reference, $note): InvoicePayment {
            $locked = $this->lockInvoice($invoice, $company);
            $this->assertPayable($locked);
            if ($this->toCents($amount) <= 0) { throw new ConflictHttpException('Payment amount must be positive.'); }

            $payment = InvoicePayment::query()->create([
                'company_id' => $company->getKey(), 'invoice_id' => $locked->getKey(),
                'recorded_by_user_id' => $user->getKey(), 'amount' => $this->formatCents($this->toCents($amount)),
                'paid_on' => $paidOn, 'source' => $source->value, 'variable_symbol' => $variableSymbol,
                'reference' => $reference, 'note' => $note,
            ]);
            $this->synchronize($locked);

            return Typer::assertInstance($payment->refresh(), InvoicePayment::class);
        }, 5);
    }

    /**
     * Record the exact outstanding balance through the convenience action.
     */
    public function markPaid(Invoice $invoice, Company $company, User $user, string $paidOn): InvoicePayment
    {
        return DB::transaction(function () use ($invoice, $company, $user, $paidOn): InvoicePayment {
            $locked = $this->lockInvoice($invoice, $company);
            $this->assertPayable($locked);
            $summary = $this->summary($locked);
            $amountDue = $this->toCents($summary['amount_due']);
            if ($amountDue <= 0) { throw new ConflictHttpException('Invoice has no outstanding balance.'); }

            $payment = InvoicePayment::query()->create([
                'company_id' => $company->getKey(), 'invoice_id' => $locked->getKey(),
                'recorded_by_user_id' => $user->getKey(), 'amount' => $this->formatCents($amountDue),
                'paid_on' => $paidOn, 'source' => InvoicePaymentSourceEnum::MARK_PAID->value,
                'variable_symbol' => $locked->getVariableSymbol(), 'reference' => null, 'note' => null,
            ]);
            $this->synchronize($locked);

            return Typer::assertInstance($payment->refresh(), InvoicePayment::class);
        }, 5);
    }

    /**
     * Reverse a specific active company-owned payment.
     */
    public function reverse(Invoice $invoice, InvoicePayment $payment, Company $company, User $user, string $reason): InvoicePayment
    {
        return DB::transaction(function () use ($invoice, $payment, $company, $user, $reason): InvoicePayment {
            $lockedInvoice = $this->lockInvoice($invoice, $company);
            $lockedPayment = Typer::assertInstance(
                InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $lockedInvoice->getKey())
                    ->whereKey($payment->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePayment::class,
            );
            if ($lockedPayment->getReversedAt() !== null) { throw new ConflictHttpException('Payment is already reversed.'); }

            $lockedPayment->update([
                'reversed_at' => Carbon::now(), 'reversed_by_user_id' => $user->getKey(), 'reversal_reason' => $reason,
            ]);
            $this->synchronize($lockedInvoice);

            return Typer::assertInstance($lockedPayment->refresh(), InvoicePayment::class);
        }, 5);
    }

    /**
     * Reverse the only active payment when it came from the mark-paid shortcut.
     */
    public function undoMarkPaid(Invoice $invoice, Company $company, User $user): InvoicePayment
    {
        return DB::transaction(function () use ($invoice, $company, $user): InvoicePayment {
            $lockedInvoice = $this->lockInvoice($invoice, $company);
            $payments = InvoicePayment::query()->where('company_id', $company->getKey())
                ->where('invoice_id', $lockedInvoice->getKey())->whereNull('reversed_at')->lockForUpdate()->get();
            if ($payments->count() !== 1) { throw new ConflictHttpException('Undo payment is available only for one shortcut payment.'); }
            $payment = Typer::assertInstance($payments->first(), InvoicePayment::class);
            if ($payment->getSource() !== InvoicePaymentSourceEnum::MARK_PAID) {
                throw new ConflictHttpException('Undo payment is available only for a shortcut payment.');
            }
            $payment->update([
                'reversed_at' => Carbon::now(), 'reversed_by_user_id' => $user->getKey(),
                'reversal_reason' => Typer::assertString(\__('Payment reversed with invoice shortcut.')),
            ]);
            $this->synchronize($lockedInvoice);

            return Typer::assertInstance($payment->refresh(), InvoicePayment::class);
        }, 5);
    }

    /**
     * Calculate active settlement totals for one invoice.
     *
     * @return array{original_amount:string,credited_amount:string,adjusted_amount:string,amount_paid:string,amount_due:string,overpaid_amount:string,state:string,can_undo_mark_paid:bool}
     */
    public function summary(Invoice $invoice): array
    {
        $totalCents = $this->toCents($invoice->getTotalWithVat());
        $creditedCents = $this->creditedCents($invoice);
        $adjustedCents = \max($totalCents - $creditedCents, 0);
        $active = InvoicePayment::query()->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())->whereNull('reversed_at')->orderBy('paid_on')->orderBy('id')->get();
        $paidCents = 0;
        foreach ($active as $payment) { $paidCents += $this->toCents($payment->getAmount()); }
        $state = match (true) {
            $paidCents === 0 && $adjustedCents > 0 => InvoicePaymentStateEnum::UNPAID,
            $paidCents < $adjustedCents => InvoicePaymentStateEnum::PARTIAL,
            $paidCents === $adjustedCents => InvoicePaymentStateEnum::SETTLED,
            default => InvoicePaymentStateEnum::OVERPAID,
        };
        $sole = $active->count() === 1 ? Typer::assertInstance($active->first(), InvoicePayment::class) : null;

        return [
            'original_amount' => $this->formatCents($totalCents),
            'credited_amount' => $this->formatCents($creditedCents),
            'adjusted_amount' => $this->formatCents($adjustedCents),
            'amount_paid' => $this->formatCents($paidCents),
            'amount_due' => $this->formatCents(\max($adjustedCents - $paidCents, 0)),
            'overpaid_amount' => $this->formatCents(\max($paidCents - $adjustedCents, 0)),
            'state' => $state->value,
            'can_undo_mark_paid' => $sole?->getSource() === InvoicePaymentSourceEnum::MARK_PAID,
        ];
    }

    /**
     * Return newest-first payment audit history.
     *
     * @return list<array{id:int,amount:string,paid_on:string,source:string,variable_symbol:string|null,reference:string|null,note:string|null,reversed_at:string|null,reversal_reason:string|null,recorded_by:string,reversed_by:string|null}>
     */
    public function history(Invoice $invoice): array
    {
        $result = [];
        $payments = InvoicePayment::query()->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())->latest('paid_on')->latest('id')->get();
        foreach ($payments as $payment) {
            $recordedBy = Typer::assertInstance($payment->recordedByUser()->firstOrFail(), User::class);
            $reversedBy = $payment->getReversedByUserId() === null ? null : Typer::assertInstance($payment->reversedByUser()->firstOrFail(), User::class);
            $result[] = [
                'id' => $payment->getKey(), 'amount' => $payment->getAmount(), 'paid_on' => $payment->getPaidOn()->toDateString(),
                'source' => $payment->getSource()->value, 'variable_symbol' => $payment->getVariableSymbol(),
                'reference' => $payment->getReference(), 'note' => $payment->getNote(),
                'reversed_at' => $payment->getReversedAt()?->toJSON(), 'reversal_reason' => $payment->getReversalReason(),
                'recorded_by' => $recordedBy->getEmail(), 'reversed_by' => $reversedBy?->getEmail(),
            ];
        }

        return $result;
    }

    /**
     * Sum outstanding balances for an invoice query without floating-point arithmetic.
     *
     * @param Builder<Invoice> $query
     */
    public function outstandingTotal(Builder $query): string
    {
        $invoices = $query->get();
        $ids = $invoices->map(static fn(Invoice $invoice): int => $invoice->getKey())->all();
        $paidByInvoice = [];
        if ($ids !== []) {
            $payments = InvoicePayment::query()->whereIn('invoice_id', $ids)->whereNull('reversed_at')->get();
            foreach ($payments as $payment) {
                $paidByInvoice[$payment->getInvoiceId()] = ($paidByInvoice[$payment->getInvoiceId()] ?? 0) + $this->toCents($payment->getAmount());
            }
        }
        $outstandingCents = 0;
        foreach ($invoices as $invoice) {
            $outstandingCents += \max($this->adjustedTotalCents($invoice) - ($paidByInvoice[$invoice->getKey()] ?? 0), 0);
        }

        return $this->formatCents($outstandingCents);
    }

    /**
     * Recalculate lifecycle fields after a correction changes the adjusted total.
     */
    public function recalculate(Invoice $invoice): void
    {
        $this->synchronize($invoice);
    }

    /**
     * Lock one invoice through its active company.
     */
    protected function lockInvoice(Invoice $invoice, Company $company): Invoice
    {
        return Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
    }

    /**
     * Reject payment mutations for drafts.
     */
    protected function assertPayable(Invoice $invoice): void
    {
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE ||
            !\in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only issued or paid invoices accept payments.');
        }
    }

    /**
     * Synchronize lifecycle status and deterministic settlement date.
     */
    protected function synchronize(Invoice $invoice): void
    {
        $totalCents = $this->adjustedTotalCents($invoice);
        $paidCents = 0;
        $settledOn = null;
        $payments = InvoicePayment::query()->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())->whereNull('reversed_at')->orderBy('paid_on')->orderBy('id')->get();
        foreach ($payments as $payment) {
            $paidCents += $this->toCents($payment->getAmount());
            if ($settledOn === null && $paidCents >= $totalCents) { $settledOn = $payment->getPaidOn()->toDateString(); }
        }
        $invoice->update([
            'status' => $settledOn === null ? InvoiceStatusEnum::ISSUED->value : InvoiceStatusEnum::PAID->value,
            'paid_at' => $settledOn,
        ]);
    }

    /**
     * Return the original total after all issued corrective documents.
     */
    protected function adjustedTotalCents(Invoice $invoice): int
    {
        return \max($this->toCents($invoice->getTotalWithVat()) - $this->creditedCents($invoice), 0);
    }

    /**
     * Sum absolute issued credit-note totals linked to one invoice.
     */
    protected function creditedCents(Invoice $invoice): int
    {
        $credited = 0;
        $credits = Invoice::query()
            ->where('company_id', $invoice->getCompanyId())
            ->where('corrected_invoice_id', $invoice->getKey())
            ->where('document_type', InvoiceDocumentTypeEnum::CREDIT_NOTE->value)
            ->where('status', InvoiceStatusEnum::ISSUED->value)
            ->get();
        foreach ($credits as $credit) { $credited += \abs($this->toSignedCents($credit->getTotalWithVat())); }

        return $credited;
    }

    /**
     * Convert a signed decimal currency amount to cents.
     */
    protected function toSignedCents(string $amount): int
    {
        $negative = \str_starts_with($amount, '-');
        $cents = $this->toCents(\mb_ltrim($amount, '-'));

        return $negative ? -$cents : $cents;
    }

    /**
     * Convert a positive decimal string with at most two decimals to cents.
     */
    protected function toCents(string $amount): int
    {
        $normalized = \mb_trim($amount);
        if (\preg_match('/^\\d+(?:\\.\\d{1,2})?$/', $normalized) !== 1) { throw new InvalidArgumentException('Invalid payment amount.'); }
        [$whole, $fraction] = \array_pad(\explode('.', $normalized, 2), 2, '');

        return ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');
    }

    /**
     * Format integer cents as a currency decimal string.
     */
    protected function formatCents(int $cents): string
    {
        return \intdiv($cents, 100) . '.' . \mb_str_pad((string) ($cents % 100), 2, '0', \STR_PAD_LEFT);
    }
}
