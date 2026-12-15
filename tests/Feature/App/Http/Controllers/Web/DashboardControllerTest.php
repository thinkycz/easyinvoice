<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoicePaymentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\InvoiceItemFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Support\Typer;

\test('guest can open onboarding without creating an account', function (): void {
    $this->get('/')->assertRedirect('/invoices/create');
    $this->get('/dashboard', $this->inertiaHeaders())->assertOk()
        ->assertJsonPath('component', 'invoicing/Dashboard')
        ->assertJsonPath('props.auth.user', null)
        ->assertJsonPath('props.company_onboarding_required', true);
    $this->assertDatabaseCount('users', 0);
});

\test('dashboard unpaid and overdue metrics use outstanding balances', function (): void {
    Carbon::setTestNow('2026-09-20 12:00:00');
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $overdue = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609201', 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00',
        'issue_date' => '2026-09-01', 'due_date' => '2026-09-10', 'issued_at' => '2026-09-01 10:00:00',
    ]), Invoice::class);
    InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2610001', 'status' => InvoiceStatusEnum::PAID->value, 'total_with_vat' => '55.00',
        'issue_date' => '2026-10-01', 'due_date' => '2026-10-15', 'issued_at' => '2026-10-01 10:00:00',
    ]);
    $current = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609202', 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '200.00',
        'issue_date' => '2026-09-15', 'due_date' => '2026-09-30', 'issued_at' => '2026-09-15 10:00:00',
    ]), Invoice::class);
    InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609203', 'document_type' => InvoiceDocumentTypeEnum::CREDIT_NOTE->value,
        'corrected_invoice_id' => $current->getKey(), 'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '-20.00', 'issue_date' => '2026-09-16', 'due_date' => null, 'issued_at' => '2026-09-16 10:00:00',
    ]);
    InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609204', 'status' => InvoiceStatusEnum::CANCELLED->value, 'total_with_vat' => '500.00',
        'issue_date' => '2026-09-17', 'cancelled_at' => '2026-09-18 10:00:00', 'issued_at' => '2026-09-17 10:00:00',
    ]);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '92609001', 'variable_symbol' => '92609001',
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'tax_date' => null,
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_without_vat' => '82.64',
        'total_vat' => '17.36', 'total_with_vat' => '100.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => null], 'bank_snapshot' => [],
        'issue_date' => '2026-09-18', 'due_date' => '2026-09-30', 'issued_at' => '2026-09-18 10:00:00',
    ]), Invoice::class);
    InvoiceItemFactory::new()->createOne([
        'invoice_id' => $proforma->getKey(), 'unit_price_without_vat' => '82.64',
        'total_without_vat' => '82.64', 'total_vat' => '17.36', 'total_with_vat' => '100.00',
    ]);
    $service = new InvoicePaymentService();
    $service->record($overdue, $company, $user, '40.00', '2026-09-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $service->record($current, $company, $user, '50.00', '2026-09-16', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $service->record($proforma, $company, $user, '25.00', '2026-09-18', InvoicePaymentSourceEnum::MANUAL, null, null, null);

    $response = $this->be($user, 'users')->get('/dashboard', $this->inertiaHeaders());
    $response->assertOk();
    $response->assertJsonPath('props.metrics.current_month_issued', '280.00');
    $response->assertJsonPath('props.metrics.unpaid', '190.00');
    $response->assertJsonPath('props.metrics.overdue', '60.00');
    $response->assertJsonPath('props.metrics.overdue_count', 1);
    $response->assertJsonPath('props.metrics.open_proformas', '75.00');
    $response->assertJsonPath('props.metrics.open_proformas_count', 1);
    $response->assertJsonPath('props.metrics.advance_tax_compliance_count', 1);
    $response->assertJsonPath('props.history.5.received', 115);
    $this->get('/dashboard?search=2609201', $this->inertiaHeaders())->assertOk()->assertJsonPath('props.matches.0.label', '2609201');
    $this->get('/invoices?view=overdue&from=2026-09-01&to=2026-09-30', $this->inertiaHeaders())->assertOk()->assertJsonPath('props.invoices.data.0.number', '2609201');
    Carbon::setTestNow();
});

\test('authenticated user can view dashboard', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    $response = $this->be($user, 'users')->get('/dashboard', $this->inertiaHeaders());
    $response->assertOk();
    $response->assertJsonPath('component', 'invoicing/Dashboard');
    $response->assertJsonPath('props.company_onboarding_required', true);
    $response->assertJsonPath('props.auth.user.email', $user->getEmail());
});
