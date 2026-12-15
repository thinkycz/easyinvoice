<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CompanyAccessService;
use Database\Factories\ClientFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Thinkycz\LaravelCore\Support\Typer;

\test('user can create the first company transactionally', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $response = $this->be($user, 'users')->post('/invoicing/company', \guestCompanyPayload());

    $response->assertRedirect('/dashboard');
    $this->assertDatabaseHas('companies', ['legal_name' => 'Test s.r.o.']);
    $this->assertDatabaseHas('company_user', ['user_id' => $user->getKey()]);
    \expect($user->fresh()?->getActiveCompanyId())->not->toBeNull();
});

\test('only a valid company save grants temporary browser access without login', function (): void {
    $cookie = CompanyAccessService::GUEST_COOKIE;
    $this->post('/invoicing/company', [])->assertUnprocessable()->assertCookieMissing($cookie);
    $this->assertDatabaseCount('users', 0);
    $response = $this->post('/invoicing/company', \guestCompanyPayload())->assertRedirect('/dashboard');
    $key = Typer::assertString($response->getCookie($cookie)?->getValue());
    \expect($response->getCookie($cookie)?->isHttpOnly())->toBeTrue();
    $this->assertDatabaseHas('users', ['email' => null, 'password' => null, 'guest_access_hash' => \hash('sha256', $key)]);
    $this->assertDatabaseCount('database_tokens', 0);
    $this->withCookie($cookie, $key)->get('/dashboard', $this->inertiaHeaders())
        ->assertJsonPath('props.active_company.legal_name', 'Test s.r.o.')->assertJsonPath('props.auth.user', null);
    $this->get('/settings')->assertRedirect('/login');
    $this->get('/assistant')->assertRedirect('/login');
    $this->travel(91)->days();
    $this->get('/dashboard', $this->inertiaHeaders())->assertJsonPath('props.active_company', null);
    $this->get('/clients')->assertNotFound();
});

\test('guest proforma payments produce VAT documents without sending email', function (): void {
    Notification::fake();
    Storage::fake('private');
    $cookie = CompanyAccessService::GUEST_COOKIE;
    $response = $this->post('/invoicing/company', \guestCompanyPayload());
    $this->withCookie($cookie, Typer::assertString($response->getCookie($cookie)?->getValue()));
    $client = ClientFactory::new()->createOne(['company_id' => Company::query()->sole()->getKey(), 'email' => 'recipient@example.test']);
    $this->post('/proformas', [
        'client_id' => $client->getKey(), 'project_id' => null, 'issue_date' => '2026-08-08', 'due_date' => '2026-08-20', 'notes' => null,
        'items' => [['description' => 'Advance', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ])->assertSessionHasNoErrors();
    $id = Invoice::query()->sole()->getKey();
    $this->post("/proformas/{$id}/issue")->assertRedirect();
    $this->post("/invoices/{$id}/mark-paid", ['paid_at' => '2026-08-10'])->assertRedirect();
    $this->post("/invoices/{$id}/emails")->assertRedirect('/login');
    $this->assertDatabaseCount('invoice_advance_tax_documents', 1);
    $this->assertDatabaseCount('invoice_email_deliveries', 0);
    Notification::assertNothingSent();
    $this->post('/guest/workspace/delete', ['confirmed' => true])->assertRedirect('/');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('invoice_advance_tax_documents', 0);
});
