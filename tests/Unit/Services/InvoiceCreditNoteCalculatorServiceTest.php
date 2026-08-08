<?php

declare(strict_types=1);

use App\Services\InvoiceCreditNoteCalculatorService;

\test('credit note calculator accepts positive entry and persists negative differences', function (): void {
    $calculation = (new InvoiceCreditNoteCalculatorService())->calculate([
        [
            'corrected_invoice_item_id' => 41,
            'description' => 'Returned consulting hours',
            'quantity' => '0.333',
            'unit' => 'hour',
            'unit_price_without_vat' => '100.00',
            'vat_rate' => '21.00',
        ],
    ], true);

    \expect($calculation['items'][0])->toMatchArray([
        'corrected_invoice_item_id' => 41,
        'quantity' => '0.333',
        'unit_price_without_vat' => '-100.00',
        'vat_rate_snapshot' => '21.00',
        'total_without_vat' => '-33.30',
        'total_vat' => '-6.99',
        'total_with_vat' => '-40.29',
    ])->and($calculation['totals'])->toBe([
        'without_vat' => '-33.30',
        'vat' => '-6.99',
        'with_vat' => '-40.29',
    ]);
});

\test('credit note calculator forces zero vat for a non vat payer', function (): void {
    $calculation = (new InvoiceCreditNoteCalculatorService())->calculate([
        [
            'corrected_invoice_item_id' => 12,
            'description' => 'Price correction',
            'quantity' => '1.000',
            'unit' => 'item',
            'unit_price_without_vat' => '25.50',
            'vat_rate' => '21.00',
        ],
    ], false);

    \expect($calculation['totals'])->toBe([
        'without_vat' => '-25.50',
        'vat' => '0.00',
        'with_vat' => '-25.50',
    ]);
});
