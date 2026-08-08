<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Schema;
use Thinkycz\LaravelCore\Support\Typer;

\test('correction migration keeps legacy invoices standard and permits a null corrective due date', function (): void {
    \expect(Schema::hasColumns('invoices', [
        'document_type', 'corrected_invoice_id', 'correction_reason', 'correction_date',
        'cancelled_at', 'cancelled_by_user_id', 'cancellation_reason',
    ]))->toBeTrue()
        ->and(Schema::hasColumn('invoice_items', 'corrected_invoice_item_id'))->toBeTrue();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(Invoice::query()->create([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'issue_date' => '2026-08-08', 'tax_date' => '2026-08-08', 'due_date' => null,
        'currency' => 'CZK', 'total_without_vat' => '0.00', 'total_vat' => '0.00',
        'total_with_vat' => '0.00', 'status' => 'draft',
    ]), Invoice::class);

    $invoice->refresh();
    \expect($invoice->getDocumentType())->toBe(InvoiceDocumentTypeEnum::INVOICE)
        ->and($invoice->getDueDate())->toBeNull();
});
