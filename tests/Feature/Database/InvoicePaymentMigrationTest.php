<?php

declare(strict_types=1);

use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Migrations\Migration;
use Thinkycz\LaravelCore\Support\Typer;

\test('payment migration backfills existing paid invoices without lifecycle drift', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608009', 'variable_symbol' => '2608009', 'status' => InvoiceStatusEnum::PAID->value,
        'total_with_vat' => '1234.56', 'issued_at' => '2026-08-01 10:00:00', 'paid_at' => '2026-08-15',
    ]), Invoice::class);
    $this->assertDatabaseCount('invoice_payments', 0);

    $migration = require \database_path('migrations/2026_08_08_044209_create_invoice_payments_table.php');
    \expect($migration)->toBeInstanceOf(Migration::class);
    static::assertIsCallable([$migration, 'backfill']);
    $migration->backfill();

    $payment = Typer::assertInstance(InvoicePayment::query()->sole(), InvoicePayment::class);
    \expect($payment->getCompanyId())->toBe($company->getKey())
        ->and($payment->getInvoiceId())->toBe($invoice->getKey())
        ->and($payment->getRecordedByUserId())->toBe($user->getKey())
        ->and($payment->getAmount())->toBe('1234.56')
        ->and($payment->getPaidOn()->toDateString())->toBe('2026-08-15')
        ->and($payment->getSource())->toBe(InvoicePaymentSourceEnum::MARK_PAID)
        ->and($payment->getVariableSymbol())->toBe('2608009')
        ->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::PAID)
        ->and($invoice->refresh()->getPaidAt()?->toDateString())->toBe('2026-08-15');
});
