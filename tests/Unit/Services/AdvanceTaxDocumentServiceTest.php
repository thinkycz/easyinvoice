<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxDocument;
use App\Models\InvoiceEmailDelivery;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Notifications\InvoiceEmailNotification;
use App\Services\AdvanceTaxComplianceService;
use App\Services\AdvanceTaxDocumentService;
use App\Services\InvoiceEmailService;
use App\Services\InvoicePaymentService;
use App\Services\InvoicePdfService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\InvoicePaymentFactory;
use Database\Factories\UserFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

/**
 * Create one issued VAT proforma with mixed-rate immutable items.
 *
 * @return array{0:Company,1:User,2:Invoice}
 */
function advanceTaxFixture(string|null $clientEmail = 'client@example.test'): array
{
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => true]), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne([
        'company_id' => $company->getKey(), 'email' => $clientEmail,
    ]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '92608001', 'variable_symbol' => '92608001', 'issue_date' => '2026-08-01', 'tax_date' => null,
        'due_date' => '2026-08-15', 'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_without_vat' => '200.00', 'total_vat' => '33.00',
        'total_with_vat' => '233.00', 'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => $clientEmail], 'bank_snapshot' => [],
        'issued_at' => '2026-08-01 09:00:00',
    ]), Invoice::class);
    $proforma->items()->createMany([
        ['description' => 'Consulting', 'quantity' => '1.000', 'unit' => 'h', 'unit_price_without_vat' => '100.00', 'vat_rate_snapshot' => '21.00', 'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00', 'order_index' => 0],
        ['description' => 'Books', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate_snapshot' => '12.00', 'total_without_vat' => '100.00', 'total_vat' => '12.00', 'total_with_vat' => '112.00', 'order_index' => 1],
    ]);

    return [$company, $user, $proforma];
}

\test('qualifying payment issues one officially numbered immutable tax document and queues delivery', function (): void {
    Notification::fake();
    Storage::fake('private');
    Carbon::setTestNow('2026-08-08 10:00:00');
    [$company, $user, $proforma] = \advanceTaxFixture();
    $payment = Typer::assertInstance(InvoicePaymentFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(),
        'recorded_by_user_id' => $user->getKey(), 'amount' => '50.00', 'paid_on' => '2026-08-05',
    ]), InvoicePayment::class);

    $document = (new AdvanceTaxDocumentService())->issueForPayment($proforma, $payment, $company, $user);

    \expect($document->getDocumentType())->toBe(InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT)
        ->and($document->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($document->getNumber())->toBe('2608001')
        ->and($document->getTaxDate()?->toDateString())->toBe('2026-08-05')
        ->and($document->getTotalWithoutVat())->toBe('42.92')
        ->and($document->getTotalVat())->toBe('7.08')
        ->and($document->getTotalWithVat())->toBe('50.00')
        ->and($document->advanceTaxLines()->count())->toBe(2)
        ->and(InvoiceAdvanceTaxDocument::query()->where('invoice_payment_id', $payment->getKey())->count())->toBe(1);
    $this->assertDatabaseCount('invoice_email_deliveries', 1);
    Notification::assertSentOnDemand(InvoiceEmailNotification::class, static function (
        InvoiceEmailNotification $notification,
        array $channels,
        AnonymousNotifiable $notifiable,
    ): bool {
        return $channels === ['mail'] && $notifiable->routeNotificationFor('mail', $notification) === 'client@example.test';
    });
    $defaults = (new InvoiceEmailService())->defaults($document);
    $delivery = Typer::assertInstance(InvoiceEmailDelivery::query()->sole(), InvoiceEmailDelivery::class);
    $mail = (new InvoiceEmailNotification($delivery->getKey()))->toMail(new AnonymousNotifiable());
    $pdf = (new InvoicePdfService())->contents($document);
    $company->update(['legal_name' => 'Changed issuer']);
    $proforma->client()->update(['name' => 'Changed client']);

    \expect($defaults['subject'])->toBe('Daňový doklad k přijaté platbě 2608001 – Issuer')
        ->and($defaults['body'])->toContain('05. 08. 2026')
        ->and($mail->rawAttachments[0]['name'])->toBe('advance-tax-document-2608001.pdf')
        ->and($mail->rawAttachments[0]['data'])->toStartWith('%PDF-')
        ->and((new InvoicePdfService())->contents($document->refresh()))->toBe($pdf);
});

\test('missing snapshot recipient issues the document without fabricating a delivery', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \advanceTaxFixture(null);
    $payment = Typer::assertInstance(InvoicePaymentFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(),
        'recorded_by_user_id' => $user->getKey(), 'amount' => '10.00', 'paid_on' => '2026-08-05',
    ]), InvoicePayment::class);

    (new AdvanceTaxDocumentService())->issueForPayment($proforma, $payment, $company, $user);

    $this->assertDatabaseCount('invoice_advance_tax_documents', 1);
    $this->assertDatabaseCount('invoice_email_deliveries', 0);
    Notification::assertNothingSent();
});

\test('documented payment reversal issues one exact negative correction', function (): void {
    Notification::fake();
    Carbon::setTestNow('2026-08-08 10:00:00');
    [$company, $user, $proforma] = \advanceTaxFixture();
    $payment = Typer::assertInstance(InvoicePaymentFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(),
        'recorded_by_user_id' => $user->getKey(), 'amount' => '50.00', 'paid_on' => '2026-08-05',
        'reversed_at' => '2026-08-09 12:00:00', 'reversed_by_user_id' => $user->getKey(), 'reversal_reason' => 'Refund',
    ]), InvoicePayment::class);
    $service = new AdvanceTaxDocumentService();
    $original = $service->issueForPayment($proforma, $payment, $company, $user);

    $correction = $service->correctForReversal($proforma, $payment, $company, $user);

    \expect($correction->getDocumentType())->toBe(InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION)
        ->and($correction->getTaxDate()?->toDateString())->toBe('2026-08-09')
        ->and($correction->getTotalWithoutVat())->toBe('-42.92')
        ->and($correction->getTotalVat())->toBe('-7.08')
        ->and($correction->getTotalWithVat())->toBe('-50.00')
        ->and($original->refresh()->getTotalWithVat())->toBe('50.00');
    $link = Typer::assertInstance(InvoiceAdvanceTaxDocument::query()->sole(), InvoiceAdvanceTaxDocument::class);
    \expect($link->getCorrectionDocumentId())->toBe($correction->getKey());
    $this->assertDatabaseHas('invoice_advance_tax_corrections', [
        'invoice_advance_tax_document_id' => $link->getKey(), 'correction_document_id' => $correction->getKey(),
        'cause' => 'payment_reversal', 'event_key' => 'payment-reversal:' . $payment->getKey(),
    ]);
});

\test('vat status mismatch is rejected instead of guessing treatment', function (): void {
    [$company, $user, $proforma] = \advanceTaxFixture();
    $company->update(['is_vat_payer' => false]);
    $payment = Typer::assertInstance(InvoicePaymentFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $proforma->getKey(),
        'recorded_by_user_id' => $user->getKey(), 'amount' => '10.00', 'paid_on' => '2026-08-05',
    ]), InvoicePayment::class);

    (new AdvanceTaxDocumentService())->issueForPayment($proforma, $payment, $company, $user);
})->throws(ConflictHttpException::class);

\test('payment service creates and reverses tax documents in the payment transaction', function (): void {
    Notification::fake();
    Carbon::setTestNow('2026-08-08 10:00:00');
    [$company, $user, $proforma] = \advanceTaxFixture();
    $payments = new InvoicePaymentService();

    $payment = $payments->record(
        $proforma,
        $company,
        $user,
        '50.00',
        '2026-08-05',
        InvoicePaymentSourceEnum::MANUAL,
        $proforma->getVariableSymbol(),
        null,
        null,
    );
    $payments->reverse($proforma, $payment, $company, $user, 'Refunded advance');

    $link = Typer::assertInstance(InvoiceAdvanceTaxDocument::query()->sole(), InvoiceAdvanceTaxDocument::class);
    \expect($link->getCorrectionDocumentId())->not->toBeNull()
        ->and($payment->refresh()->getReversalReason())->toBe('Refunded advance');
    $this->assertDatabaseCount('invoices', 3);
    $this->assertDatabaseCount('invoice_email_deliveries', 2);
});

\test('vat mismatch rolls the attempted payment back completely', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \advanceTaxFixture();
    $company->update(['is_vat_payer' => false]);

    try {
        (new InvoicePaymentService())->record(
            $proforma,
            $company,
            $user,
            '50.00',
            '2026-08-05',
            InvoicePaymentSourceEnum::MANUAL,
            null,
            null,
            null,
        );
    } catch (ConflictHttpException) {
        // Expected conflict proves the enclosing payment transaction rolls back.
    }

    $this->assertDatabaseCount('invoice_payments', 0);
    $this->assertDatabaseCount('invoice_advance_tax_documents', 0);
});

\test('non vat proforma payment keeps the existing ledger behavior without tax documents', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \advanceTaxFixture();
    $company->update(['is_vat_payer' => false]);
    $proforma->update(['company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => false]]);

    (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '50.00',
        '2026-08-05',
        InvoicePaymentSourceEnum::MANUAL,
        null,
        null,
        null,
    );

    $this->assertDatabaseCount('invoice_payments', 1);
    $this->assertDatabaseCount('invoice_advance_tax_documents', 0);
    \expect((new AdvanceTaxComplianceService())->uncovered($company))->toBe([]);
    Notification::assertNothingSent();
});
