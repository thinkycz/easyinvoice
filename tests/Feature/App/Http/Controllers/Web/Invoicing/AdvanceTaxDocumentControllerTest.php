<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use App\Models\User;
use App\Services\AdvanceTaxDocumentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\InvoiceItemFactory;
use Database\Factories\InvoicePaymentFactory;
use Database\Factories\InvoicePaymentRefundFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Thinkycz\LaravelCore\Support\Typer;

/**
 * Create an authenticated company and one historical VAT proforma payment.
 *
 * @return array{0:User,1:Company,2:Invoice,3:InvoicePayment}
 */
function advanceTaxControllerFixture(bool $reversed = false): array
{
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => true]), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne([
        'company_id' => $company->getKey(), 'email' => 'client@example.test',
    ]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '92608010', 'variable_symbol' => '92608010', 'tax_date' => null,
        'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => 'client@example.test'], 'bank_snapshot' => [],
        'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    InvoiceItemFactory::new()->createOne(['invoice_id' => $proforma->getKey()]);
    $payment = Typer::assertInstance(InvoicePaymentFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(), 'recorded_by_user_id' => $user->getKey(),
        'amount' => '60.50', 'paid_on' => '2026-08-03',
        'reversed_at' => $reversed ? '2026-08-04 10:00:00' : null,
        'reversed_by_user_id' => $reversed ? $user->getKey() : null,
        'reversal_reason' => $reversed ? 'Historical refund' : null,
    ]), InvoicePayment::class);

    return [$user, $company, $proforma, $payment];
}

\test('compliance page lists eligible uncovered historical payments', function (): void {
    [$user, $company, $proforma, $payment] = \advanceTaxControllerFixture();

    $response = $this->be($user, 'users')->get('/advance-tax-documents', $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('component', 'advance-tax-documents/Index');
    $response->assertJsonPath('props.compliance_items.0.proforma_id', $proforma->getKey());
    $response->assertJsonPath('props.compliance_items.0.payment_id', $payment->getKey());
    $response->assertJsonPath('props.compliance_items.0.state', 'eligible');
    $response->assertJsonPath('props.compliance_count', 1);
    \expect($company->getKey())->toBeGreaterThan(0);
});

\test('eligible historical payment can explicitly generate original and reversal correction', function (): void {
    Notification::fake();
    [$user, $company, $proforma, $payment] = \advanceTaxControllerFixture(true);

    $response = $this->be($user, 'users')->post(
        '/proformas/' . $proforma->getKey() . '/payments/' . $payment->getKey() . '/advance-tax-document',
    );

    $response->assertRedirect('/advance-tax-documents');
    $this->assertDatabaseCount('invoice_advance_tax_documents', 1);
    $this->assertDatabaseCount('invoice_advance_tax_lines', 2);
    $this->assertDatabaseCount('invoice_email_deliveries', 2);
    $this->assertDatabaseHas('invoices', ['document_type' => InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT->value]);
    $this->assertDatabaseHas('invoices', ['document_type' => InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION->value]);
    \expect($company->getKey())->toBeGreaterThan(0);
});

\test('historical payment already linked to an issued final is review only', function (): void {
    [$user, $company, $proforma, $payment] = \advanceTaxControllerFixture();
    InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $proforma->getClientId(), 'created_by' => $user->getKey(),
        'source_proforma_id' => $proforma->getKey(), 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '2608099', 'total_with_vat' => '121.00', 'issued_at' => '2026-08-05 10:00:00',
    ]);

    $response = $this->be($user, 'users')->get('/advance-tax-documents', $this->inertiaHeaders());
    $response->assertJsonPath('props.compliance_items.0.state', 'manual_review');

    $this->be($user, 'users')->post(
        '/proformas/' . $proforma->getKey() . '/payments/' . $payment->getKey() . '/advance-tax-document',
    )->assertConflict();
    $this->assertDatabaseCount('invoice_advance_tax_documents', 0);
});

\test('advance tax generation hides another company payment identifier', function (): void {
    [$user] = \advanceTaxControllerFixture();
    [, , $otherProforma, $otherPayment] = \advanceTaxControllerFixture();

    $this->be($user, 'users')->post(
        '/proformas/' . $otherProforma->getKey() . '/payments/' . $otherPayment->getKey() . '/advance-tax-document',
    )->assertNotFound();
    $this->assertDatabaseCount('invoice_advance_tax_documents', 0);
});

\test('compliance page exposes historical refunds with incomplete correction lineage', function (): void {
    Notification::fake();
    [$user, $company, $proforma, $payment] = \advanceTaxControllerFixture();
    (new AdvanceTaxDocumentService())->issueForPayment($proforma, $payment, $company, $user);
    $refund = Typer::assertInstance(InvoicePaymentRefundFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(),
        'invoice_payment_id' => $payment->getKey(), 'recorded_by_user_id' => $user->getKey(),
        'amount' => '10.00', 'refunded_on' => '2026-08-05',
    ]), InvoicePaymentRefund::class);

    $response = $this->be($user, 'users')->get('/advance-tax-documents', $this->inertiaHeaders());

    $response->assertJsonPath('props.refund_issues.0.refund_id', $refund->getKey());
    $response->assertJsonPath('props.refund_issues.0.state', 'missing_refund_correction');
});
