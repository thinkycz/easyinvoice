<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceAllocation;
use App\Models\InvoiceAdvanceTaxDocument;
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
        string|null $submissionId = null,
    ): InvoicePayment {
        return DB::transaction(function () use ($invoice, $company, $user, $amount, $paidOn, $source, $variableSymbol, $reference, $note, $submissionId): InvoicePayment {
            $locked = $this->lockInvoice($invoice, $company);
            if ($submissionId !== null) {
                $previous = InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $locked->getKey())->where('submission_id', $submissionId)->first();
                if ($previous !== null) {
                    if ($previous->getRecordedByUserId() !== $user->getKey() || $previous->getAmount() !== $this->formatCents($this->toCents($amount)) ||
                        $paidOn !== $previous->getPaidOn()->toDateString() || $reference !== $previous->getReference() || $note !== $previous->getNote() || $variableSymbol !== $previous->getVariableSymbol()) {
                        throw new ConflictHttpException();
                    }

                    return $previous;
                }
            }
            $this->assertPayable($locked);
            $advanceTaxDocuments = new AdvanceTaxDocumentService();
            $requiresAdvanceTaxDocument = $advanceTaxDocuments->requiresForPayment($locked, $company);
            if ($this->toCents($amount) <= 0) { throw new ConflictHttpException('Payment amount must be positive.'); }

            $payment = InvoicePayment::query()->create([
                'company_id' => $company->getKey(), 'invoice_id' => $locked->getKey(),
                'recorded_by_user_id' => $user->getKey(), 'amount' => $this->formatCents($this->toCents($amount)),
                'paid_on' => $paidOn, 'source' => $source->value, 'variable_symbol' => $variableSymbol,
                'submission_id' => $submissionId, 'reference' => $reference, 'note' => $note,
            ]);
            if ($requiresAdvanceTaxDocument) {
                $advanceTaxDocuments->issueForPayment($locked, $payment, $company, $user);
            }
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
            $advanceTaxDocuments = new AdvanceTaxDocumentService();
            $requiresAdvanceTaxDocument = $advanceTaxDocuments->requiresForPayment($locked, $company);
            $summary = $this->summary($locked);
            $amountDue = $this->toCents($summary['amount_due']);
            if ($amountDue <= 0) { throw new ConflictHttpException('Invoice has no outstanding balance.'); }

            $payment = InvoicePayment::query()->create([
                'company_id' => $company->getKey(), 'invoice_id' => $locked->getKey(),
                'recorded_by_user_id' => $user->getKey(), 'amount' => $this->formatCents($amountDue),
                'paid_on' => $paidOn, 'source' => InvoicePaymentSourceEnum::MARK_PAID->value,
                'variable_symbol' => $locked->getVariableSymbol(), 'reference' => null, 'note' => null,
            ]);
            if ($requiresAdvanceTaxDocument) {
                $advanceTaxDocuments->issueForPayment($locked, $payment, $company, $user);
            }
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
            $this->assertPayable($lockedInvoice);
            $lockedPayment = Typer::assertInstance(
                InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $lockedInvoice->getKey())
                    ->whereKey($payment->getKey())->lockForUpdate()->firstOrFail(),
                InvoicePayment::class,
            );
            if ($lockedPayment->getReversedAt() !== null) { throw new ConflictHttpException('Payment is already reversed.'); }
            if ($lockedPayment->advanceAllocations()->exists()) {
                throw new ConflictHttpException('A payment allocated to a final invoice cannot be reversed.');
            }
            if ($lockedPayment->refunds()->whereNull('reversed_at')->exists()) {
                throw new ConflictHttpException('A payment with an active refund cannot be reversed.');
            }

            $lockedPayment->update([
                'reversed_at' => Carbon::now(), 'reversed_by_user_id' => $user->getKey(), 'reversal_reason' => $reason,
            ]);
            if (InvoiceAdvanceTaxDocument::query()->where('invoice_payment_id', $lockedPayment->getKey())->exists()) {
                (new AdvanceTaxDocumentService())->correctForReversal($lockedInvoice, $lockedPayment, $company, $user);
            }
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
            $this->assertPayable($lockedInvoice);
            $payments = InvoicePayment::query()->where('company_id', $company->getKey())
                ->where('invoice_id', $lockedInvoice->getKey())->whereNull('reversed_at')->lockForUpdate()->get();
            if ($payments->count() !== 1) { throw new ConflictHttpException('Undo payment is available only for one shortcut payment.'); }
            $payment = Typer::assertInstance($payments->first(), InvoicePayment::class);
            if ($payment->getSource() !== InvoicePaymentSourceEnum::MARK_PAID) {
                throw new ConflictHttpException('Undo payment is available only for a shortcut payment.');
            }
            if ($payment->advanceAllocations()->exists()) {
                throw new ConflictHttpException('A payment allocated to a final invoice cannot be reversed.');
            }
            if ($payment->refunds()->whereNull('reversed_at')->exists()) {
                throw new ConflictHttpException('A payment with an active refund cannot be reversed.');
            }
            $payment->update([
                'reversed_at' => Carbon::now(), 'reversed_by_user_id' => $user->getKey(),
                'reversal_reason' => Typer::assertString(\__('Payment reversed with invoice shortcut.')),
            ]);
            if (InvoiceAdvanceTaxDocument::query()->where('invoice_payment_id', $payment->getKey())->exists()) {
                (new AdvanceTaxDocumentService())->correctForReversal($lockedInvoice, $payment, $company, $user);
            }
            $this->synchronize($lockedInvoice);

            return Typer::assertInstance($payment->refresh(), InvoicePayment::class);
        }, 5);
    }

    /**
     * Return the balance printed at issue, independent of later payments and credits.
     */
    public function amountDueAtIssue(Invoice $invoice): string
    {
        return $this->formatCents(\max(0, $this->toCents($invoice->getTotalWithVat()) - $this->toCents($invoice->getAdvanceAppliedAmount())));
    }

    /**
     * Calculate active settlement totals for one invoice.
     *
     * @return array{original_amount:string,credited_amount:string,adjusted_amount:string,advance_applied_amount:string,amount_paid:string,amount_refunded:string,net_paid:string,amount_covered:string,amount_due:string,overpaid_amount:string,state:string,can_undo_mark_paid:bool}
     */
    public function summary(Invoice $invoice): array
    {
        $totalCents = $this->toCents($invoice->getTotalWithVat());
        $creditedCents = $this->creditedCents($invoice);
        $adjustedCents = \max($totalCents - $creditedCents, 0);
        $advanceCents = $this->advanceAppliedCents($invoice);
        $active = InvoicePayment::query()->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())->whereNull('reversed_at')->orderBy('paid_on')->orderBy('id')->get();
        $paidCents = 0;
        $refundedCents = 0;
        $refunds = new InvoicePaymentRefundService();
        foreach ($active as $payment) {
            $paidCents += $this->toCents($payment->getAmount());
            $refundedCents += $refunds->refundedCents($payment);
        }
        $netPaidCents = \max($paidCents - $refundedCents, 0);
        $coveredCents = $advanceCents + $netPaidCents;
        $state = match (true) {
            $coveredCents === 0 && $adjustedCents > 0 => InvoicePaymentStateEnum::UNPAID,
            $coveredCents < $adjustedCents => InvoicePaymentStateEnum::PARTIAL,
            $coveredCents === $adjustedCents => InvoicePaymentStateEnum::SETTLED,
            default => InvoicePaymentStateEnum::OVERPAID,
        };
        $sole = $active->count() === 1 ? Typer::assertInstance($active->first(), InvoicePayment::class) : null;

        return [
            'original_amount' => $this->formatCents($totalCents),
            'credited_amount' => $this->formatCents($creditedCents),
            'adjusted_amount' => $this->formatCents($adjustedCents),
            'advance_applied_amount' => $this->formatCents($advanceCents),
            'amount_paid' => $this->formatCents($paidCents),
            'amount_refunded' => $this->formatCents($refundedCents),
            'net_paid' => $this->formatCents($netPaidCents),
            'amount_covered' => $this->formatCents($coveredCents),
            'amount_due' => $this->formatCents(\max($adjustedCents - $coveredCents, 0)),
            'overpaid_amount' => $this->formatCents(\max($coveredCents - $adjustedCents, 0)),
            'state' => $state->value,
            'can_undo_mark_paid' => $advanceCents === 0 && $refundedCents === 0 &&
                $sole?->getSource() === InvoicePaymentSourceEnum::MARK_PAID && !$this->hasIssuedFinal($invoice),
        ];
    }

    /**
     * Return newest-first payment audit history.
     *
     * @return list<array{id:int,amount:string,paid_on:string,source:string,variable_symbol:string|null,reference:string|null,note:string|null,reversed_at:string|null,reversal_reason:string|null,allocated:bool,recorded_by:string,reversed_by:string|null}>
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
                'allocated' => $payment->advanceAllocations()->exists(),
                'recorded_by' => $recordedBy->auditLabel(), 'reversed_by' => $reversedBy?->auditLabel(),
            ];
        }

        return $result;
    }

    /**
     * Sum outstanding balances for an invoice query without floating-point arithmetic.
     *
     * @param Builder<Invoice> $query
     *
     * @return array{count:int,total:string}
     */
    public function balances(Builder $query): array
    {
        ['adjusted' => $total,'covered' => $paid] = $this->balanceExpressions();
        $due = "ROUND(({$total}) - ({$paid}), 2)";
        $rows = $query->toBase()->selectRaw("{$due} AS due");
        $values = DB::query()->fromSub($rows, 'balances')->where('due', '>', 0)
            ->selectRaw('COUNT(*) AS entries, COALESCE(SUM(due),0) AS balance')->first();

        return ['count' => Typer::assertInt($values->entries ?? 0), 'total' => \number_format(Typer::mustParseFloat($values->balance ?? 0), 2, '.', '')];
    }

    /**
     * @return array{adjusted:literal-string,covered:literal-string}
     */
    public function balanceExpressions(): array
    {
        $paid = '(SELECT COALESCE(SUM(invoice_payments.amount), 0) FROM invoice_payments WHERE invoice_payments.invoice_id = invoices.id AND invoice_payments.company_id = invoices.company_id AND invoice_payments.reversed_at IS NULL)';
        $refunded = '(SELECT COALESCE(SUM(r.amount), 0) FROM invoice_payment_refunds AS r JOIN invoice_payments AS p ON p.id = r.invoice_payment_id AND p.company_id = r.company_id AND p.invoice_id = r.invoice_id WHERE r.invoice_id = invoices.id AND r.company_id = invoices.company_id AND r.reversed_at IS NULL AND p.reversed_at IS NULL)';
        $advance = '(SELECT COALESCE(SUM(invoice_advance_allocations.amount), 0) FROM invoice_advance_allocations WHERE invoice_advance_allocations.final_invoice_id = invoices.id AND invoice_advance_allocations.company_id = invoices.company_id)';
        $credited = '(SELECT COALESCE(-SUM(credit_notes.total_with_vat), 0) FROM invoices AS credit_notes WHERE credit_notes.corrected_invoice_id = invoices.id AND credit_notes.company_id = invoices.company_id AND credit_notes.document_type = \'credit_note\' AND credit_notes.status = \'issued\')';
        $adjusted = 'ROUND(CASE WHEN invoices.total_with_vat > ' . $credited . ' THEN invoices.total_with_vat - ' . $credited . ' ELSE 0 END, 2)';
        $covered = 'ROUND(' . $paid . ' - ' . $refunded . ' + ' . $advance . ', 2)';

        return ['adjusted' => $adjusted, 'covered' => $covered];
    }

    /**
     * @param Builder<Invoice> $query
     */
    public function outstandingTotal(Builder $query): string
    {
        $invoices = $query->get();
        $outstandingCents = 0;
        foreach ($invoices as $invoice) {
            $outstandingCents += $this->toCents($this->summary($invoice)['amount_due']);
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
        if (!\in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true) ||
            !\in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only issued or paid invoices accept payments.');
        }
        if ($this->hasIssuedFinal($invoice)) {
            throw new ConflictHttpException('Payments must be recorded on the issued final invoice.');
        }
    }

    /**
     * Final VAT settlement includes even receipts above the allocation cap.
     */
    protected function hasIssuedFinal(Invoice $invoice): bool
    {
        return $invoice->getDocumentType() === InvoiceDocumentTypeEnum::PROFORMA &&
            $invoice->finalInvoices()->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value])->exists();
    }

    /**
     * Synchronize lifecycle status and deterministic settlement date.
     */
    protected function synchronize(Invoice $invoice): void
    {
        $totalCents = $this->adjustedTotalCents($invoice);
        $coveredCents = 0;
        $settledOn = null;
        $events = [];
        $allocations = InvoiceAdvanceAllocation::query()
            ->where('company_id', $invoice->getCompanyId())->where('final_invoice_id', $invoice->getKey())->get();
        foreach ($allocations as $allocation) {
            $payment = Typer::assertInstance($allocation->invoicePayment()->firstOrFail(), InvoicePayment::class);
            $events[] = [
                'date' => $payment->getPaidOn()->toDateString(), 'order' => 'a-' . $payment->getKey(),
                'amount' => $this->toCents($allocation->getAmount()),
            ];
        }
        $payments = InvoicePayment::query()->where('company_id', $invoice->getCompanyId())
            ->where('invoice_id', $invoice->getKey())->whereNull('reversed_at')->orderBy('paid_on')->orderBy('id')->get();
        foreach ($payments as $payment) {
            $events[] = [
                'date' => $payment->getPaidOn()->toDateString(), 'order' => 'p-' . $payment->getKey(),
                'amount' => $this->toCents($payment->getAmount()),
            ];
            foreach ($payment->refunds()->whereNull('reversed_at')->get() as $refund) {
                $events[] = [
                    'date' => $refund->getRefundedOn()->toDateString(), 'order' => 'r-' . $refund->getKey(),
                    'amount' => -$this->toCents($refund->getAmount()),
                ];
            }
        }
        \usort($events, static fn(array $left, array $right): int => [$left['date'], $left['order']] <=> [$right['date'], $right['order']]);
        foreach ($events as $event) {
            $coveredCents += Typer::assertInt($event['amount']);
            if ($settledOn === null && $coveredCents >= $totalCents) { $settledOn = Typer::assertString($event['date']); }
            if ($coveredCents < $totalCents) { $settledOn = null; }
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
     * Sum persisted allocations applied to one final invoice.
     */
    protected function advanceAppliedCents(Invoice $invoice): int
    {
        $allocated = 0;
        $allocations = InvoiceAdvanceAllocation::query()
            ->where('company_id', $invoice->getCompanyId())->where('final_invoice_id', $invoice->getKey())->get();
        foreach ($allocations as $allocation) { $allocated += $this->toCents($allocation->getAmount()); }

        return $allocated;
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
