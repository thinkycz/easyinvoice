<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Services\InvoiceDraftService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\InvoiceItemFactory;
use Database\Factories\InvoiceSequenceFactory;
use Database\Factories\UserFactory;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

\test('user creates edits and issues a company scoped credit note', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608001', 'status' => InvoiceStatusEnum::ISSUED->value, 'issued_at' => '2026-08-01 10:00:00',
        'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client'], 'bank_snapshot' => ['account' => '123', 'bank_code' => '0100'],
    ]), Invoice::class);
    $item = Typer::assertInstance(InvoiceItemFactory::new()->createOne([
        'invoice_id' => $invoice->getKey(), 'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00',
    ]), InvoiceItem::class);
    InvoiceSequenceFactory::new()->createOne(['company_id' => $company->getKey(), 'period' => '202608', 'last_number' => 1]);

    $this->be($user, 'users')->get('/invoices/' . $invoice->getKey() . '/credit-notes/create', $this->inertiaHeaders())
        ->assertOk()->assertJsonPath('component', 'invoices/CreditNoteForm');
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/credit-notes', [
        'issue_date' => '2026-08-08', 'correction_date' => '2026-08-08', 'correction_reason' => 'Reduced scope',
        'items' => [[
            'corrected_invoice_item_id' => $item->getKey(), 'description' => 'Reduced scope',
            'quantity' => '0.500', 'unit' => 'ks', 'unit_price_without_vat' => '100.00',
        ]],
    ])->assertRedirect();
    $credit = Typer::assertInstance(Invoice::query()->where('document_type', InvoiceDocumentTypeEnum::CREDIT_NOTE->value)->firstOrFail(), Invoice::class);
    $this->be($user, 'users')->post('/credit-notes/' . $credit->getKey() . '/issue')->assertRedirect();

    \expect(fn() => (new InvoiceDraftService())->delete($credit, $company, InvoiceDocumentTypeEnum::CREDIT_NOTE))->toThrow(ConflictHttpException::class);
    \expect($credit->items()->count())->toBe(1);
    \expect($credit->refresh()->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($credit->getNumber())->toBe('2608002');
});

\test('another company cannot create or mutate a credit note through crafted identifiers', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $other = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $other->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $other->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'number' => '2608001', 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->get('/invoices/' . $invoice->getKey() . '/credit-notes/create')->assertNotFound();
    $this->be($user, 'users')->post('/credit-notes/' . $invoice->getKey() . '/issue')->assertNotFound();
});
