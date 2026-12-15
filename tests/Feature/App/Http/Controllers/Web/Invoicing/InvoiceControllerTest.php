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
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Storage;
use Thinkycz\LaravelCore\Support\Typer;

\test('invoice list filters by derived settlement state', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $unpaid = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609101', 'issue_date' => '2026-09-01', 'due_date' => '2026-09-15', 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-09-01 10:00:00',
    ]), Invoice::class);
    $partial = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609102', 'issue_date' => '2026-09-02', 'due_date' => '2026-09-09', 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-09-01 10:00:00',
    ]), Invoice::class);
    $service = new InvoicePaymentService();
    $service->record($partial, $company, $user, '25.00', '2026-09-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2609103', 'issue_date' => '2026-09-03', 'document_type' => InvoiceDocumentTypeEnum::CREDIT_NOTE->value,
        'corrected_invoice_id' => $partial->getKey(), 'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '-20.00', 'due_date' => null, 'issued_at' => '2026-09-03 10:00:00',
    ]);

    $response = $this->be($user, 'users')->get('/invoices?settlement=partial', $this->inertiaHeaders());
    $response->assertOk();
    $response->assertJsonPath('props.filters.settlement', 'partial');
    $response->assertJsonPath('props.summaries.open.0.records', 2);
    \expect(Typer::mustParseFloat($response->json('props.summaries.open.0.amount')))->toBe(155.0);
    $response->assertJsonCount(1, 'props.invoices.data');
    $response->assertJsonPath('props.invoices.data.0.id', $partial->getKey());
    $response->assertJsonPath('props.invoices.data.0.payment_summary.amount_due', '55.00');
    \expect($unpaid->getKey())->not->toBe($partial->getKey());

    $this->get('/invoices?sort=oldest', $this->inertiaHeaders())->assertJsonPath('props.invoices.data.0.id', $unpaid->getKey());
    $this->get('/invoices?sort=due', $this->inertiaHeaders())->assertJsonPath('props.invoices.data.2.document_type', 'credit_note');
    $this->get('/invoices?sort=other', $this->inertiaHeaders())->assertJsonPath('props.filters.sort', 'latest');

    $credits = $this->be($user, 'users')->get('/invoices?document_type=credit_note', $this->inertiaHeaders());
    $credits->assertOk()->assertJsonCount(1, 'props.invoices.data');
    $credits->assertJsonPath('props.invoices.data.0.document_type', InvoiceDocumentTypeEnum::CREDIT_NOTE->value);
});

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
    \expect($invoice->getNumber())->toBe('2608001')->and($invoice->getCompanySnapshot())->not->toBeNull()->and($invoice->getCompanySnapshot()['template_version'] ?? null)->toBe(3);
    $pdfBeforePayment = $this->be($user, 'users')->get('/invoices/' . $invoice->getKey() . '/pdf');
    $pdfBeforePayment->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/mark-paid', ['paid_at' => '2026-08-10'])->assertRedirect();
    \expect($invoice->fresh()?->getStatus()->value)->toBe('paid');
    $pdfAfterPayment = $this->be($user, 'users')->get('/invoices/' . $invoice->getKey() . '/pdf');
    $pdfAfterPayment->assertOk();
    \expect($pdfAfterPayment->getContent())->toBe($pdfBeforePayment->getContent());
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/undo-payment')->assertRedirect();
    \expect($invoice->fresh()?->getStatus()->value)->toBe('issued');
    $pdfAfterReversal = $this->be($user, 'users')->get('/invoices/' . $invoice->getKey() . '/pdf');
    \expect($pdfAfterReversal->getContent())->toBe($pdfBeforePayment->getContent());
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
