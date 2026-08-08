<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

\test('refund migration adds audited ledger and normalized correction lineage', function (): void {
    \expect(Schema::hasColumns('invoice_payment_refunds', [
        'company_id', 'invoice_id', 'invoice_payment_id', 'recorded_by_user_id', 'amount', 'refunded_on',
        'reason', 'reference', 'note', 'reversed_at', 'reversed_by_user_id', 'reversal_reason',
    ]))->toBeTrue()->and(Schema::hasColumns('invoice_advance_tax_corrections', [
        'company_id', 'invoice_advance_tax_document_id', 'invoice_payment_refund_id', 'corrects_document_id',
        'correction_document_id', 'cause', 'event_key',
    ]))->toBeTrue()->and(App\Models\InvoicePaymentRefund::query()->count())->toBe(0);
});
