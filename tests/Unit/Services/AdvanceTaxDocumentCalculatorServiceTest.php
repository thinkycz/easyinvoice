<?php

declare(strict_types=1);

use App\Services\AdvanceTaxDocumentCalculatorService;

\test('mixed vat payment is allocated proportionally with deterministic cent remainder', function (): void {
    $result = (new AdvanceTaxDocumentCalculatorService())->calculate([
        ['vat_rate' => '21', 'gross_amount' => '121.00'],
        ['vat_rate' => '12', 'gross_amount' => '112.00'],
    ], '50.00');

    \expect($result)->toBe([
        'lines' => [
            ['vat_rate' => '21', 'base_amount' => '21.46', 'vat_amount' => '4.51', 'gross_amount' => '25.97'],
            ['vat_rate' => '12', 'base_amount' => '21.46', 'vat_amount' => '2.57', 'gross_amount' => '24.03'],
        ],
        'totals' => ['base_amount' => '42.92', 'vat_amount' => '7.08', 'gross_amount' => '50.00'],
    ]);
});

\test('one cent and overpayment preserve the complete gross amount', function (): void {
    $calculator = new AdvanceTaxDocumentCalculatorService();
    $buckets = [
        ['vat_rate' => '21', 'gross_amount' => '121.00'],
        ['vat_rate' => '12', 'gross_amount' => '112.00'],
    ];

    \expect($calculator->calculate($buckets, '0.01')['lines'])->toBe([
        ['vat_rate' => '21', 'base_amount' => '0.01', 'vat_amount' => '0.00', 'gross_amount' => '0.01'],
        ['vat_rate' => '12', 'base_amount' => '0.00', 'vat_amount' => '0.00', 'gross_amount' => '0.00'],
    ])->and($calculator->calculate($buckets, '300.00')['totals']['gross_amount'])->toBe('300.00');
});

\test('zero vat payment remains entirely in the tax base', function (): void {
    $result = (new AdvanceTaxDocumentCalculatorService())->calculate([
        ['vat_rate' => '0', 'gross_amount' => '250.00'],
    ], '100.00');

    \expect($result['lines'][0])->toBe([
        'vat_rate' => '0', 'base_amount' => '100.00', 'vat_amount' => '0.00', 'gross_amount' => '100.00',
    ]);
});

\test('large advances retain exact cents when the ratio numerator exceeds native integer range', function (): void {
    $result = (new AdvanceTaxDocumentCalculatorService())->calculate([
        ['vat_rate' => '21', 'gross_amount' => '50000000.00'],
        ['vat_rate' => '12', 'gross_amount' => '50000000.00'],
    ], '99999999.99');

    \expect(\array_column($result['lines'], 'gross_amount'))->toBe(['50000000.00', '49999999.99']);
});
