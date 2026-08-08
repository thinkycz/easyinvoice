<?php

declare(strict_types=1);

use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Typer;

\test('user internally cancels an eligible company invoice with a required reason', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608001', 'status' => InvoiceStatusEnum::ISSUED->value, 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/cancel', [])->assertUnprocessable();
    $response = $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/cancel', ['reason' => 'Issued for the wrong client']);

    $response->assertRedirect('/invoices/' . $invoice->getKey());
    \expect($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::CANCELLED)
        ->and($invoice->getCancellationReason())->toBe('Issued for the wrong client');
});

\test('invoice cancellation hides another company identifier', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $other = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $other->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $other->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/cancel', ['reason' => 'Wrong'])->assertNotFound();
});
