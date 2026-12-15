<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxCorrection;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use App\Models\User;
use App\Services\InvoicePaymentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Notification;
use Thinkycz\LaravelCore\Support\Typer;

/**
 * @return array{0:User,1:Company,2:Invoice,3:InvoicePayment}
 */
function refundControllerFixture(): array
{
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => true]), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey(), 'email' => null]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value, 'status' => InvoiceStatusEnum::ISSUED->value,
        'number' => '92608020', 'tax_date' => null, 'total_without_vat' => '100.00', 'total_vat' => '21.00',
        'total_with_vat' => '121.00', 'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => null], 'bank_snapshot' => [], 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $proforma->items()->create([
        'description' => 'Advance', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00',
        'vat_rate_snapshot' => '21.00', 'total_without_vat' => '100.00', 'total_vat' => '21.00',
        'total_with_vat' => '121.00', 'order_index' => 0,
    ]);
    $payment = (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '100.00',
        '2026-08-03',
        InvoicePaymentSourceEnum::MANUAL,
        null,
        null,
        null,
    );

    return [$user, $company, $proforma, $payment];
}

\test('user records and reverses a company scoped completed refund', function (): void {
    Notification::fake();
    $this->travelTo(\now()->setDate(2026, 8, 4)->setTime(22, 30));
    [$user, $company, $proforma, $payment] = \refundControllerFixture();

    $this->be($user, 'users')->post("/proformas/{$proforma->getKey()}/payments/{$payment->getKey()}/refunds", [
        'amount' => '25.50', 'refunded_on' => '2026-08-05', 'reason' => 'Reduced scope',
        'reference' => 'RF-25', 'note' => 'Returned by bank',
    ])->assertRedirect('/invoices/' . $proforma->getKey());
    $refund = Typer::assertInstance(InvoicePaymentRefund::query()->sole(), InvoicePaymentRefund::class);
    \expect($refund->getCompanyId())->toBe($company->getKey())->and($refund->getAmount())->toBe('25.50');
    $detail = $this->be($user, 'users')->get('/invoices/' . $proforma->getKey(), $this->inertiaHeaders());
    $detail->assertJsonPath('props.invoice.payment_summary.amount_paid', '100.00');
    $detail->assertJsonPath('props.invoice.payment_summary.amount_refunded', '25.50');
    $detail->assertJsonPath('props.invoice.payment_summary.net_paid', '74.50');
    $this->get('/dashboard?month=2026-08', $this->inertiaHeaders())->assertJsonPath('props.history.5.received', 74.5);
    $detail->assertJsonPath('props.invoice.payments.0.refundable_amount', '74.50');
    $detail->assertJsonPath('props.invoice.payments.0.refunds.0.reason', 'Reduced scope');
    $detail->assertJsonPath('props.invoice.payments.0.refunds.0.corrections.0.cause', 'refund');
    $refundCorrection = Typer::assertInstance(
        $refund->advanceTaxCorrections()->where('cause', 'refund')->sole(),
        InvoiceAdvanceTaxCorrection::class,
    );
    $correctionDocument = Typer::assertInstance($refundCorrection->correctionDocument()->firstOrFail(), Invoice::class);
    $this->be($user, 'users')->get('/invoices/' . $correctionDocument->getKey(), $this->inertiaHeaders())
        ->assertJsonPath('props.invoice.advance_tax_source.current_refund_reason', 'Reduced scope')
        ->assertJsonPath('props.invoice.advance_tax_source.current_refund_reference', 'RF-25')
        ->assertJsonPath('props.invoice.advance_tax_source.corrections.0.cause', 'refund');

    $this->be($user, 'users')->post("/proformas/{$proforma->getKey()}/payments/{$payment->getKey()}/refunds/{$refund->getKey()}/reverse", [
        'reason' => 'Incorrect bank entry',
    ])->assertRedirect('/invoices/' . $proforma->getKey());
    \expect($refund->fresh()?->getReversalReason())->toBe('Incorrect bank entry');
    $this->get('/dashboard?month=2026-08', $this->inertiaHeaders())->assertJsonPath('props.history.5.received', 100);
    $this->assertDatabaseCount('invoice_advance_tax_corrections', 2);
    $reversalCorrection = Typer::assertInstance(
        $refund->advanceTaxCorrections()->where('cause', 'refund_reversal')->sole(),
        InvoiceAdvanceTaxCorrection::class,
    );
    $reversalDocument = Typer::assertInstance($reversalCorrection->correctionDocument()->firstOrFail(), Invoice::class);
    $this->be($user, 'users')->get('/invoices/' . $reversalDocument->getKey(), $this->inertiaHeaders())
        ->assertJsonPath('props.invoice.advance_tax_source.current_refund_reversal_reason', 'Incorrect bank entry')
        ->assertJsonCount(2, 'props.invoice.advance_tax_source.corrections');
});

\test('refund validation and nested ownership return safe errors', function (): void {
    Notification::fake();
    [$user, , $proforma, $payment] = \refundControllerFixture();
    [, , $otherProforma, $otherPayment] = \refundControllerFixture();

    $this->be($user, 'users')->post("/proformas/{$proforma->getKey()}/payments/{$payment->getKey()}/refunds", [
        'amount' => '0.00', 'refunded_on' => 'bad', 'reason' => '',
    ])->assertUnprocessable();
    $this->be($user, 'users')->post("/proformas/{$otherProforma->getKey()}/payments/{$otherPayment->getKey()}/refunds", [
        'amount' => '1.00', 'refunded_on' => '2026-08-05', 'reason' => 'Crafted',
    ])->assertNotFound();
});

\test('settlement filters follow the net proforma balance across a full refund and reversal', function (): void {
    Notification::fake();
    [$user, , $proforma, $payment] = \refundControllerFixture();
    $path = "/proformas/{$proforma->getKey()}/payments/{$payment->getKey()}/refunds";
    $this->be($user, 'users')->post($path, [
        'amount' => '100.00', 'refunded_on' => '2026-08-03', 'reason' => 'Full return',
    ])->assertRedirect();

    $this->get('/invoices?settlement=unpaid', $this->inertiaHeaders())
        ->assertJsonPath('props.invoices.data.0.id', $proforma->getKey())
        ->assertJsonPath('props.invoices.data.0.payment_summary.state', 'unpaid');
    $this->get('/invoices?settlement=partial', $this->inertiaHeaders())->assertJsonCount(0, 'props.invoices.data');

    $refund = InvoicePaymentRefund::query()->sole();
    $this->post($path . '/' . $refund->getKey() . '/reverse', ['reason' => 'Bank rejected return'])->assertRedirect();
    $this->get('/invoices?settlement=partial', $this->inertiaHeaders())
        ->assertJsonPath('props.invoices.data.0.id', $proforma->getKey());
});

\test('a refund cannot predate the payment or be scheduled in the future', function (): void {
    Notification::fake();
    [$user, , $proforma, $payment] = \refundControllerFixture();
    foreach (['2026-08-02', '2099-12-31'] as $date) {
        $this->be($user, 'users')->post("/proformas/{$proforma->getKey()}/payments/{$payment->getKey()}/refunds", [
            'amount' => '1.00', 'refunded_on' => $date, 'reason' => 'Invalid date',
        ])->assertUnprocessable();
    }
    $this->assertDatabaseCount('invoice_payment_refunds', 0);
    $this->assertDatabaseCount('invoice_advance_tax_corrections', 0);
});
