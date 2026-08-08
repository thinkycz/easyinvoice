<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceSequenceTypeEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceSequence;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Schema;
use Thinkycz\LaravelCore\Support\Typer;

\test('proforma migration preserves official counters and supports allocation lineage', function (): void {
    \expect(Schema::hasColumns('invoices', ['source_proforma_id', 'advance_applied_amount']))->toBeTrue()
        ->and(Schema::hasColumn('invoice_sequences', 'sequence_type'))->toBeTrue()
        ->and(Schema::hasTable('invoice_advance_allocations'))->toBeTrue();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $sequence = Typer::assertInstance(InvoiceSequence::query()->create([
        'company_id' => $company->getKey(), 'period' => '202608', 'last_number' => 3,
    ]), InvoiceSequence::class);
    $proforma = Typer::assertInstance(Invoice::query()->create([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'issue_date' => '2026-08-08', 'tax_date' => null, 'due_date' => '2026-08-15',
        'currency' => 'CZK', 'total_without_vat' => '0.00', 'total_vat' => '0.00',
        'total_with_vat' => '0.00', 'status' => 'draft', 'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
    ]), Invoice::class);

    \expect($sequence->refresh()->getSequenceType())->toBe(InvoiceSequenceTypeEnum::OFFICIAL)
        ->and($proforma->refresh()->getTaxDate())->toBeNull()
        ->and($proforma->getAdvanceAppliedAmount())->toBe('0.00');
});
