<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoicePaymentRefundService;
use App\Services\InvoicePaymentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Thinkycz\LaravelCore\Support\Typer;

\test('user completes the proforma draft issue payment and conversion workflow', function (): void {
    Notification::fake();
    Storage::fake('private');
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => true]), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);

    $this->be($user, 'users')->get('/proformas/create', $this->inertiaHeaders())
        ->assertOk()->assertJsonPath('props.document_type', InvoiceDocumentTypeEnum::PROFORMA->value);
    $this->be($user, 'users')->post('/proformas', [
        'client_id' => $client->getKey(),
        'project_id' => null,
        'issue_date' => '2026-08-08',
        'due_date' => '2026-08-22',
        'notes' => 'Deposit',
        'items' => [[
            'description' => 'Advance',
            'quantity' => '1.000',
            'unit' => 'ks',
            'unit_price_without_vat' => '100.00',
            'vat_rate' => '21.00',
        ]],
    ])->assertRedirect();
    $proforma = Typer::assertInstance(Invoice::query()->firstOrFail(), Invoice::class);
    \expect($proforma->getDocumentType())->toBe(InvoiceDocumentTypeEnum::PROFORMA)
        ->and($proforma->getTaxDate())->toBeNull();

    $this->be($user, 'users')->post('/proformas/' . $proforma->getKey() . '/issue')->assertRedirect();
    $proforma->refresh();
    \expect($proforma->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($proforma->getNumber())->toBe('92608001');
    $originalPdf = $this->be($user, 'users')->get('/invoices/' . $proforma->getKey() . '/pdf')->getContent();

    $payment = (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '60.00',
        '2026-08-10',
        InvoicePaymentSourceEnum::MANUAL,
        $proforma->getVariableSymbol(),
        null,
        null,
    );
    (new InvoicePaymentRefundService())->record(
        $proforma,
        $payment,
        $company,
        $user,
        '10.00',
        '2026-08-10',
        'Partial refund',
        null,
        null,
    );
    $this->be($user, 'users')->get('/proformas/' . $proforma->getKey() . '/convert', $this->inertiaHeaders())
        ->assertOk()->assertJsonPath('props.proforma.id', $proforma->getKey())
        ->assertJsonPath('props.proforma.payment_summary.amount_paid', '60.00')
        ->assertJsonPath('props.proforma.payment_summary.net_paid', '50.00');
    $this->be($user, 'users')->post('/proformas/' . $proforma->getKey() . '/convert', [
        'issue_date' => '2026-08-11',
        'tax_date' => '2026-08-11',
        'due_date' => '2026-08-25',
    ])->assertRedirect();
    $final = Typer::assertInstance(Invoice::query()->where('source_proforma_id', $proforma->getKey())->firstOrFail(), Invoice::class);
    \expect($final->getStatus())->toBe(InvoiceStatusEnum::DRAFT)
        ->and($final->getClientId())->toBe($client->getKey());
    \expect($this->be($user, 'users')->get('/invoices/' . $proforma->getKey() . '/pdf')->getContent())->toBe($originalPdf);

    $this->be($user, 'users')->post('/proformas/' . $proforma->getKey() . '/convert', [
        'issue_date' => '2026-08-11',
        'tax_date' => '2026-08-11',
        'due_date' => '2026-08-25',
    ])->assertConflict();
    $this->be($user, 'users')->delete('/invoices/' . $final->getKey())->assertRedirect('/invoices');
    $this->be($user, 'users')->post('/proformas/' . $proforma->getKey() . '/convert', [
        'issue_date' => '2026-08-12',
        'tax_date' => '2026-08-12',
        'due_date' => '2026-08-26',
    ])->assertRedirect();
    \expect(Invoice::query()->where('source_proforma_id', $proforma->getKey())->sole()->getKey())->not->toBe($final->getKey());
});

\test('proforma routes hide another company document', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $other = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $other->getKey()]), Client::class);
    $proforma = Typer::assertInstance(Invoice::query()->create([
        'company_id' => $other->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'issue_date' => '2026-08-08',
        'tax_date' => null,
        'due_date' => '2026-08-22',
        'currency' => 'CZK',
        'total_without_vat' => '0.00',
        'total_vat' => '0.00',
        'total_with_vat' => '0.00',
        'status' => InvoiceStatusEnum::DRAFT->value,
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
    ]), Invoice::class);

    $this->be($user, 'users')->get('/proformas/' . $proforma->getKey() . '/edit')->assertNotFound();
});
