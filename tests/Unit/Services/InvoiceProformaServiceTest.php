<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceSequenceTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\InvoiceSequence;
use App\Models\User;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceProformaService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceSequenceFactory;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Typer;

\test('proforma draft issues with an independent prefixed sequence and null tax date', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    InvoiceSequenceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'period' => '202608',
        'sequence_type' => InvoiceSequenceTypeEnum::OFFICIAL->value, 'last_number' => 7,
    ]);
    $service = new InvoiceProformaService();
    $proforma = $service->create(
        $company,
        $user,
        $client,
        null,
        '2026-08-08',
        '2026-08-15',
        'Advance request',
        [[
            'description' => 'Consulting advance', 'quantity' => '1.000', 'unit' => 'ks',
            'unit_price_without_vat' => '100.00', 'vat_rate' => '21',
        ]],
    );
    $issued = $service->issue($proforma, $company);

    \expect($issued->getDocumentType())->toBe(InvoiceDocumentTypeEnum::PROFORMA)
        ->and($issued->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($issued->getNumber())->toBe('92608001')
        ->and($issued->getVariableSymbol())->toBe('92608001')
        ->and($issued->getTaxDate())->toBeNull()
        ->and(InvoiceSequence::query()->where('sequence_type', InvoiceSequenceTypeEnum::OFFICIAL->value)->firstOrFail()->getLastNumber())->toBe(7)
        ->and(InvoiceSequence::query()->where('sequence_type', InvoiceSequenceTypeEnum::PROFORMA->value)->firstOrFail()->getLastNumber())->toBe(1);
});

\test('proforma settlement derives partial settled and overpaid states', function (string $payment, string $state, string $due, string $overpaid): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proformaService = new InvoiceProformaService();
    $proforma = $proformaService->issue($proformaService->create(
        $company,
        $user,
        $client,
        null,
        '2026-08-08',
        '2026-08-15',
        null,
        [[
            'description' => 'Advance', 'quantity' => '1.000', 'unit' => 'ks',
            'unit_price_without_vat' => '100.00', 'vat_rate' => '21',
        ]],
    ), $company);
    $payments = new InvoicePaymentService();
    $payments->record($proforma, $company, $user, $payment, '2026-08-10', InvoicePaymentSourceEnum::MANUAL, null, null, null);

    \expect($payments->summary($proforma->refresh()))->toMatchArray([
        'state' => $state,
        'amount_due' => $due,
        'overpaid_amount' => $overpaid,
    ]);
})->with([
    'partial' => ['40.00', 'partial', '81.00', '0.00'],
    'settled' => ['121.00', 'settled', '0.00', '0.00'],
    'overpaid' => ['150.00', 'overpaid', '0.00', '29.00'],
]);
