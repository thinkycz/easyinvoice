<?php

declare(strict_types=1);

use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Storage;
use Thinkycz\LaravelCore\Support\Typer;

\test('invoice completes draft issue pdf paid and reversal lifecycle', function (): void {
    Storage::fake('private');
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['legal_name' => 'Issuer s.r.o.', 'is_vat_payer' => true]), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey(), 'name' => 'Customer s.r.o.']), Client::class);

    $this->be($user, 'users')->post('/invoices', [
        'client_id' => $client->getKey(), 'project_id' => null, 'issue_date' => '2026-08-08', 'tax_date' => '2026-08-08',
        'due_date' => '2026-08-22', 'notes' => null, 'total_with_vat' => '1.00',
        'items' => [['description' => 'Consulting', 'quantity' => '1.500', 'unit' => 'h', 'unit_price_without_vat' => '1000.00', 'vat_rate' => '21.00']],
    ])->assertRedirect();
    $invoice = Typer::assertInstance(Invoice::query()->firstOrFail(), Invoice::class);
    \expect($invoice->getTotalWithoutVat())->toBe('1500.00')->and($invoice->getTotalWithVat())->toBe('1815.00');

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/issue')->assertRedirect();
    $invoice->refresh();
    \expect($invoice->getNumber())->toBe('2608001')->and($invoice->getCompanySnapshot())->not->toBeNull();
    $this->be($user, 'users')->get('/invoices/' . $invoice->getKey() . '/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/mark-paid', ['paid_at' => '2026-08-10'])->assertRedirect();
    \expect($invoice->fresh()?->getStatus()->value)->toBe('paid');
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/undo-payment')->assertRedirect();
    \expect($invoice->fresh()?->getStatus()->value)->toBe('issued');
});

\test('invoice identifiers are hidden across companies', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $other = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $other->getKey()]), Client::class);
    $invoice = Typer::assertInstance(Invoice::query()->create([
        'company_id' => $other->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(), 'issue_date' => '2026-08-08',
        'tax_date' => '2026-08-08', 'due_date' => '2026-08-22', 'currency' => 'CZK', 'total_without_vat' => 0, 'total_vat' => 0,
        'total_with_vat' => 0, 'status' => 'draft',
    ]), Invoice::class);

    $this->be($user, 'users')->get('/invoices/' . $invoice->getKey())->assertNotFound();
});
