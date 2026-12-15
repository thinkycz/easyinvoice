<?php

declare(strict_types=1);

use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Services\InvoicePaymentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

\test('user records a partial payment and invoice detail exposes its audit history', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609001', 'variable_symbol' => '2609001', 'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '1210.00', 'issued_at' => '2026-09-01 10:00:00',
        'company_snapshot' => ['legal_name' => 'Issuer s.r.o.'],
        'client_snapshot' => ['name' => 'Client s.r.o.', 'email' => 'client@example.test'],
    ]), Invoice::class);

    foreach ([1, 2] as $attempt) {
        $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments', [
            'submission_id' => 'bb865fac-0111-4f2a-8230-123456789012', 'amount' => '210.25', 'paid_on' => '2026-09-05', 'variable_symbol' => '2609001',
            'reference' => 'BANK-123', 'note' => 'First installment',
        ])->assertRedirect('/invoices/' . $invoice->getKey());
    }
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments', [
        'amount' => '10.00', 'paid_on' => '2026-09-06', 'variable_symbol' => '2609001',
    ])->assertRedirect('/invoices/' . $invoice->getKey());

    $payment = Typer::assertInstance(InvoicePayment::query()->first(), InvoicePayment::class);
    \expect($payment->getCompanyId())->toBe($company->getKey())
        ->and($payment->getRecordedByUserId())->toBe($user->getKey())
        ->and($payment->getReference())->toBe('BANK-123');

    $response = $this->be($user, 'users')->get('/invoices/' . $invoice->getKey(), $this->inertiaHeaders());
    $response->assertOk();
    $response->assertJsonPath('props.invoice.payment_summary.amount_paid', '220.25');
    $response->assertJsonPath('props.invoice.payment_summary.amount_due', '989.75');
    $response->assertJsonPath('props.invoice.payment_summary.state', InvoicePaymentStateEnum::PARTIAL->value);
    $response->assertJsonPath('props.invoice.payments.0.amount', '10.00');
    $response->assertJsonPath('props.invoice.payments.1.reference', 'BANK-123');
    $response->assertJsonPath('props.invoice.payments.0.recorded_by', $user->getEmail());
    \expect(Typer::assertString($response->json('props.email_defaults.body')))->toContain('989,75');
});

\test('payment validation rejects invalid entries and drafts', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $draft = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'total_with_vat' => '100.00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $draft->getKey() . '/payments', [
        'amount' => '0.00', 'paid_on' => 'invalid',
    ])->assertUnprocessable();
    $this->assertDatabaseCount('invoice_payments', 0);

    $this->be($user, 'users')->post('/invoices/' . $draft->getKey() . '/payments', [
        'amount' => '10.00', 'paid_on' => '2026-09-05',
    ])->assertConflict();
});

\test('payment reversal is audited and company scoped', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $otherCompany = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609002', 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00',
        'issued_at' => '2026-09-01 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments', [
        'amount' => '100.00', 'paid_on' => '2026-09-05',
    ])->assertRedirect();
    $payment = Typer::assertInstance(InvoicePayment::query()->first(), InvoicePayment::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments/' . $payment->getKey() . '/reverse', [
        'reason' => 'Entered twice',
    ])->assertRedirect();
    \expect($payment->fresh()?->getReversalReason())->toBe('Entered twice')
        ->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::ISSUED);

    $otherClient = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $otherCompany->getKey()]), Client::class);
    $otherInvoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $otherCompany->getKey(), 'client_id' => $otherClient->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-09-01 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $otherInvoice->getKey() . '/payments', [
        'amount' => '10.00', 'paid_on' => '2026-09-05',
    ])->assertNotFound();

    $otherPayment = Typer::assertInstance(InvoicePayment::query()->create([
        'company_id' => $otherCompany->getKey(), 'invoice_id' => $otherInvoice->getKey(),
        'recorded_by_user_id' => $user->getKey(), 'amount' => '10.00', 'paid_on' => '2026-09-05',
        'source' => InvoicePaymentSourceEnum::MANUAL->value,
    ]), InvoicePayment::class);
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments/' . $otherPayment->getKey() . '/reverse', [
        'reason' => 'Crafted identifier',
    ])->assertNotFound();

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments/' . $payment->getKey() . '/reverse', [
        'reason' => 'Entered twice again',
    ])->assertConflict();
});

\test('paid invoices accept an overpayment and shortcut undo is rejected for mixed payments', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609003', 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00',
        'issued_at' => '2026-09-01 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments', [
        'amount' => '25.00', 'paid_on' => '2026-09-05',
    ])->assertRedirect();
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/mark-paid', [
        'paid_at' => '2026-09-06',
    ])->assertRedirect();
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/payments', [
        'amount' => '5.00', 'paid_on' => '2026-09-07',
    ])->assertRedirect();

    \expect(Resolver::resolve(InvoicePaymentService::class)->summary($invoice->refresh()))->toMatchArray([
        'amount_paid' => '105.00', 'amount_due' => '0.00', 'overpaid_amount' => '5.00',
        'state' => InvoicePaymentStateEnum::OVERPAID->value,
    ]);
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/undo-payment')->assertConflict();
});
