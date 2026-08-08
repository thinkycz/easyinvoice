<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\InvoiceEmailNotification;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceEmailDeliveryFactory;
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

\test('proforma cancellation suppresses queued mail but preserves sent history', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
        'tax_date' => null,
        'number' => '92608001',
        'status' => InvoiceStatusEnum::ISSUED->value,
        'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $queued = InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'invoice_id' => $proforma->getKey(),
        'sent_by_user_id' => $user->getKey(),
        'status' => InvoiceEmailStatusEnum::QUEUED->value,
    ]);
    $sent = InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'invoice_id' => $proforma->getKey(),
        'sent_by_user_id' => $user->getKey(),
        'status' => InvoiceEmailStatusEnum::SENT->value,
        'sent_at' => '2026-08-01 10:01:00',
    ]);

    $this->be($user, 'users')->post('/invoices/' . $proforma->getKey() . '/cancel', ['reason' => 'Advance no longer required'])
        ->assertRedirect('/invoices/' . $proforma->getKey());

    \expect($proforma->refresh()->getStatus())->toBe(InvoiceStatusEnum::CANCELLED)
        ->and($queued->refresh()->getStatus())->toBe(InvoiceEmailStatusEnum::CANCELLED)
        ->and($queued->getCancelledAt())->not->toBeNull()
        ->and($sent->refresh()->getStatus())->toBe(InvoiceEmailStatusEnum::SENT)
        ->and((new InvoiceEmailNotification($queued->getKey()))->shouldSend(null, 'mail'))->toBeFalse();
});
