<?php

declare(strict_types=1);

use App\Services\InvoiceCalculatorService;

\test('invoice calculator rounds each line and forces zero vat for non payers', function (): void {
    $items = [
        ['description' => 'A', 'quantity' => '0.333', 'unit' => 'ks', 'unit_price_without_vat' => '10.00', 'vat_rate' => '21.00'],
        ['description' => 'B', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '12.00'],
    ];
    $vat = (new InvoiceCalculatorService())->calculate($items, true);
    $nonVat = (new InvoiceCalculatorService())->calculate($items, false);

    \expect($vat['items'][0]['total_without_vat'])->toBe('3.33')
        ->and($vat['items'][0]['total_vat'])->toBe('0.70')
        ->and($vat['totals'])->toBe(['without_vat' => '103.33', 'vat' => '12.70', 'with_vat' => '116.03'])
        ->and($nonVat['totals']['vat'])->toBe('0.00');
});
