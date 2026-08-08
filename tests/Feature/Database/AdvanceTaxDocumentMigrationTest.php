<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use Illuminate\Support\Facades\Schema;

\test('advance tax document migration adds immutable lineage and vat snapshot tables without backfill', function (): void {
    \expect(Schema::hasColumns('invoice_advance_tax_documents', [
        'company_id', 'proforma_id', 'invoice_payment_id', 'tax_document_id', 'correction_document_id',
    ]))->toBeTrue()
        ->and(Schema::hasColumns('invoice_advance_tax_lines', [
            'company_id', 'invoice_id', 'vat_rate', 'base_amount', 'vat_amount', 'gross_amount',
        ]))->toBeTrue()
        ->and(Schema::hasColumns('invoice_vat_settlement_lines', [
            'company_id', 'invoice_id', 'vat_rate', 'supply_base_amount', 'advance_base_amount', 'difference_base_amount',
        ]))->toBeTrue()
        ->and(\max(\array_map(\mb_strlen(...), InvoiceDocumentTypeEnum::values())))->toBeLessThanOrEqual(32)
        ->and(App\Models\InvoiceAdvanceTaxDocument::query()->count())->toBe(0);
});
