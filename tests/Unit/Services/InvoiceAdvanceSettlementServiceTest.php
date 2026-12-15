<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceAllocation;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\InvoiceVatSettlementLine;
use App\Models\User;
use App\Services\InvoiceCancellationService;
use App\Services\InvoiceIssueService;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceProformaService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\InvoiceItemFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

\test('paid proforma converts once and allocates payments without copying them', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => false]), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '92608001', 'variable_symbol' => '92608001', 'tax_date' => null,
        'total_without_vat' => '121.00', 'total_vat' => '0.00', 'total_with_vat' => '121.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => false],
        'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    Typer::assertInstance(InvoiceItemFactory::new()->createOne([
        'invoice_id' => $proforma->getKey(), 'description' => 'Advance', 'quantity' => '1.000',
        'vat_rate_snapshot' => '0.00', 'unit_price_without_vat' => '121.00', 'total_without_vat' => '121.00',
        'total_vat' => '0.00', 'total_with_vat' => '121.00',
    ]), InvoiceItem::class);
    $payments = new InvoicePaymentService();
    $first = $payments->record($proforma, $company, $user, '40.00', '2026-08-03', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $second = $payments->record($proforma, $company, $user, '81.00', '2026-08-04', InvoicePaymentSourceEnum::MANUAL, null, null, null);

    $final = (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20');
    \expect(fn() => (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20'))
        ->toThrow(ConflictHttpException::class);

    $issued = (new InvoiceIssueService())->issue($final, $company);
    $summary = $payments->summary($issued->refresh());

    \expect($issued->getSourceProformaId())->toBe($proforma->getKey())
        ->and($issued->getAdvanceAppliedAmount())->toBe('121.00')
        ->and($issued->getStatus())->toBe(InvoiceStatusEnum::PAID)
        ->and($issued->getPaidAt()?->toDateString())->toBe('2026-08-04')
        ->and($summary)->toMatchArray([
            'advance_applied_amount' => '121.00', 'amount_paid' => '0.00', 'amount_covered' => '121.00',
            'amount_due' => '0.00', 'overpaid_amount' => '0.00',
        ])
        ->and(InvoicePayment::query()->count())->toBe(2)
        ->and(InvoiceAdvanceAllocation::query()->count())->toBe(2)
        ->and((new InvoiceCancellationService())->canCancel($issued))->toBeFalse();

    \expect(fn() => $payments->reverse($proforma, $first, $company, $user, 'Cannot keep allocation'))
        ->toThrow(ConflictHttpException::class)
        ->and(fn() => $payments->reverse($proforma, $second, $company, $user, 'Cannot keep allocation'))
        ->toThrow(ConflictHttpException::class)
        ->and(fn() => (new InvoiceCancellationService())->cancel($issued, $company, $user, 'Cannot cancel covered invoice'))
        ->toThrow(ConflictHttpException::class)
        ->and(fn() => $payments->record(
            $proforma,
            $company,
            $user,
            '1.00',
            '2026-08-12',
            InvoicePaymentSourceEnum::MANUAL,
            null,
            null,
            null,
        ))->toThrow(ConflictHttpException::class);
});

\test('final issue snapshots supply advances and per rate vat differences', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => true]), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '92608003', 'variable_symbol' => '92608003', 'tax_date' => null,
        'total_without_vat' => '200.00', 'total_vat' => '33.00', 'total_with_vat' => '233.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => null], 'bank_snapshot' => [],
        'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $proforma->items()->createMany([
        ['description' => 'A', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate_snapshot' => '21.00', 'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00', 'order_index' => 0],
        ['description' => 'B', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate_snapshot' => '12.00', 'total_without_vat' => '100.00', 'total_vat' => '12.00', 'total_with_vat' => '112.00', 'order_index' => 1],
    ]);
    (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '50.00',
        '2026-08-03',
        InvoicePaymentSourceEnum::MANUAL,
        null,
        null,
        null,
    );
    $final = (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20');

    $issued = (new InvoiceIssueService())->issue($final, $company);

    $lines = InvoiceVatSettlementLine::query()->where('invoice_id', $issued->getKey())->orderByDesc('vat_rate')->get();
    \expect($lines)->toHaveCount(2)
        ->and($lines[0]->getVatRate())->toBe('21')
        ->and($lines[0]->getAdvanceGrossAmount())->toBe('25.97')
        ->and($lines[0]->getDifferenceGrossAmount())->toBe('95.03')
        ->and($lines[1]->getVatRate())->toBe('12')
        ->and($lines[1]->getAdvanceGrossAmount())->toBe('24.03')
        ->and($lines[1]->getDifferenceGrossAmount())->toBe('87.97');
});

\test('final issue rejects a historical vat advance without its tax document', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => true]), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '92608004', 'tax_date' => null, 'total_without_vat' => '100.00', 'total_vat' => '21.00',
        'total_with_vat' => '121.00', 'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => null], 'bank_snapshot' => [], 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    InvoiceItemFactory::new()->createOne(['invoice_id' => $proforma->getKey()]);
    Database\Factories\InvoicePaymentFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(), 'recorded_by_user_id' => $user->getKey(),
        'amount' => '50.00', 'paid_on' => '2026-08-03',
    ]);
    $final = (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20');

    (new InvoiceIssueService())->issue($final, $company);
})->throws(ConflictHttpException::class);

\test('partially covered final invoice accepts a direct remainder payment', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => false]), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '92608002', 'variable_symbol' => '92608002', 'tax_date' => null,
        'total_without_vat' => '121.00', 'total_vat' => '0.00', 'total_with_vat' => '121.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => false],
        'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    InvoiceItemFactory::new()->createOne([
        'invoice_id' => $proforma->getKey(), 'description' => 'Advance', 'quantity' => '1.000',
        'vat_rate_snapshot' => '0.00', 'unit_price_without_vat' => '121.00', 'total_without_vat' => '121.00',
        'total_vat' => '0.00', 'total_with_vat' => '121.00',
    ]);
    $payments = new InvoicePaymentService();
    $payments->record($proforma, $company, $user, '40.00', '2026-08-03', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $final = (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20');
    $issued = (new InvoiceIssueService())->issue($final, $company);

    \expect($issued->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($payments->summary($issued)['amount_due'])->toBe('81.00');
    $payments->markPaid($issued, $company, $user, '2026-08-12');

    \expect($issued->refresh()->getStatus())->toBe(InvoiceStatusEnum::PAID)
        ->and($issued->getPaidAt()?->toDateString())->toBe('2026-08-12')
        ->and($payments->summary($issued))->toMatchArray([
            'advance_applied_amount' => '40.00',
            'amount_paid' => '81.00',
            'amount_covered' => '121.00',
            'amount_due' => '0.00',
        ]);
});
