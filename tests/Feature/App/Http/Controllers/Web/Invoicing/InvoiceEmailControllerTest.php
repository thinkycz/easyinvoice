<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\User;
use App\Notifications\InvoiceEmailNotification;
use App\Services\InvoiceCancellationService;
use App\Services\InvoiceEmailService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceEmailDeliveryFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Thinkycz\LaravelCore\Support\Typer;

\test('issued invoice email is queued and recorded inside the active company', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne([
        'legal_name' => 'Dodavatel s.r.o.',
        'email' => 'fakturace@dodavatel.test',
    ]), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'email' => 'klient@example.test',
    ]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '2608001',
        'variable_symbol' => '2608001',
        'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '1210.00',
        'company_snapshot' => ['legal_name' => 'Dodavatel s.r.o.'],
        'client_snapshot' => ['name' => 'Klient s.r.o.', 'email' => 'puvodni@example.test'],
        'bank_snapshot' => ['bank_account' => '123456789', 'bank_code' => '0100'],
        'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);

    $user->markEmailAsUnverified();
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', [
        'recipient' => 'ucetni@example.test', 'subject' => 'Invoice', 'body' => 'Please review.',
    ])->assertRedirect('/verify-email');
    $this->assertDatabaseCount('invoice_email_deliveries', 0);
    $user->markEmailAsVerified();
    $response = $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', [
        'recipient' => 'ucetni@example.test',
        'subject' => 'Faktura 2608001 – Dodavatel s.r.o.',
        'body' => 'Dobrý den, v příloze zasíláme fakturu 2608001.',
    ]);

    $response->assertRedirect();
    $delivery = Typer::assertInstance(InvoiceEmailDelivery::query()->sole(), InvoiceEmailDelivery::class);
    \expect($delivery->getCompanyId())->toBe($company->getKey())
        ->and($delivery->getInvoiceId())->toBe($invoice->getKey())
        ->and($delivery->getSentByUserId())->toBe($user->getKey())
        ->and($delivery->getRecipient())->toBe('ucetni@example.test')
        ->and($delivery->getReplyTo())->toBe('fakturace@dodavatel.test')
        ->and($delivery->getStatus())->toBe(InvoiceEmailStatusEnum::QUEUED);

    Notification::assertSentOnDemand(
        InvoiceEmailNotification::class,
        static function (InvoiceEmailNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($delivery): bool {
            return $notification->getDeliveryId() === $delivery->getKey() &&
                $channels === ['mail'] &&
                $notifiable->routeNotificationFor('mail', $notification) === 'ucetni@example.test';
        },
    );
});

\test('draft invoice cannot be emailed', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', [
        'recipient' => 'client@example.test',
        'subject' => 'Faktura',
        'body' => 'Text zprávy',
    ])->assertConflict();

    $this->assertDatabaseCount('invoice_email_deliveries', 0);
    Notification::assertNothingSent();
});

\test('cancelled invoices cannot be emailed', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608012', 'status' => InvoiceStatusEnum::ISSUED->value, 'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);
    (new InvoiceCancellationService())->cancel($invoice, $company, $user, 'Wrong client');

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', [
        'recipient' => 'client@example.test', 'subject' => 'Invoice', 'body' => 'Message',
    ])->assertConflict();
    Notification::assertNothingSent();
});

\test('credit note email defaults and attachment identify the corrective document', function (): void {
    Storage::fake('private');
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $original = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608013', 'status' => InvoiceStatusEnum::ISSUED->value, 'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);
    $credit = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608014', 'document_type' => InvoiceDocumentTypeEnum::CREDIT_NOTE->value,
        'corrected_invoice_id' => $original->getKey(), 'correction_reason' => 'Discount', 'correction_date' => '2026-08-09',
        'due_date' => null, 'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '-121.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => 'client@example.test'],
        'bank_snapshot' => [], 'issued_at' => '2026-08-09 10:00:00',
    ]), Invoice::class);
    $defaults = (new InvoiceEmailService())->defaults($credit);
    $delivery = Typer::assertInstance(InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $credit->getKey(), 'sent_by_user_id' => $user->getKey(),
    ]), InvoiceEmailDelivery::class);
    $mail = (new InvoiceEmailNotification($delivery->getKey()))->toMail(new AnonymousNotifiable());

    \expect($defaults['subject'])->toBe('Opravný doklad 2608014 – Issuer')
        ->and($defaults['body'])->toContain('2608013')
        ->and($mail->rawAttachments[0]['name'])->toBe('credit-note-2608014.pdf')
        ->and($mail->rawAttachments[0]['data'])->toStartWith('%PDF-');
});

\test('proforma email uses Czech defaults and immutable proforma attachment naming', function (): void {
    Storage::fake('private');
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '92608001',
        'variable_symbol' => '92608001',
        'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
        'tax_date' => null,
        'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '121.00',
        'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client', 'email' => 'client@example.test'],
        'bank_snapshot' => [],
        'issued_at' => '2026-08-09 10:00:00',
    ]), Invoice::class);
    $defaults = (new InvoiceEmailService())->defaults($proforma);
    $delivery = Typer::assertInstance(InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'invoice_id' => $proforma->getKey(),
        'sent_by_user_id' => $user->getKey(),
    ]), InvoiceEmailDelivery::class);
    $mail = (new InvoiceEmailNotification($delivery->getKey()))->toMail(new AnonymousNotifiable());

    \expect($defaults['subject'])->toBe('Zálohová faktura 92608001 – Issuer')
        ->and($defaults['body'])->toContain('není daňový doklad')
        ->and($mail->rawAttachments[0]['name'])->toBe('proforma-92608001.pdf')
        ->and($mail->rawAttachments[0]['data'])->toStartWith('%PDF-');
});

\test('invoice email requires one valid recipient subject and message', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '2608010',
        'status' => InvoiceStatusEnum::ISSUED->value,
        'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', [
        'recipient' => 'not-an-email',
        'subject' => '',
        'body' => '',
    ])->assertUnprocessable();

    $detail = '/invoices/' . $invoice->getKey();
    $this->from($detail)->post($detail . '/emails', [
        'recipient' => 'not-an-email', 'subject' => 'Invoice', 'body' => 'Attached',
    ], $this->inertiaHeaders())->assertStatus(303)->assertRedirect($detail)->assertSessionHasErrors('recipient');

    $this->assertDatabaseCount('invoice_email_deliveries', 0);
    Notification::assertNothingSent();
});

\test('paid invoice can be sent repeatedly without changing payment status', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '2608002',
        'status' => InvoiceStatusEnum::PAID->value,
        'issued_at' => '2026-08-08 10:00:00',
        'paid_at' => '2026-08-09',
    ]), Invoice::class);
    $payload = ['recipient' => 'client@example.test', 'subject' => 'Faktura', 'body' => 'Text zprávy'];

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', $payload)->assertRedirect();
    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', $payload)->assertRedirect();

    $this->assertDatabaseCount('invoice_email_deliveries', 2);
    \expect($invoice->fresh()?->getStatus())->toBe(InvoiceStatusEnum::PAID);
});

\test('invoice email endpoint hides invoices from another company', function (): void {
    Notification::fake();
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $otherCompany = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $otherCompany->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $otherCompany->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '2608003',
        'status' => InvoiceStatusEnum::ISSUED->value,
        'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);

    $this->be($user, 'users')->post('/invoices/' . $invoice->getKey() . '/emails', [
        'recipient' => 'client@example.test',
        'subject' => 'Faktura',
        'body' => 'Text zprávy',
    ])->assertNotFound();

    $this->assertDatabaseCount('invoice_email_deliveries', 0);
});

\test('invoice detail exposes Czech email defaults and newest delivery history', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['legal_name' => 'Nový název s.r.o.']), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'email' => 'novy@example.test',
    ]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '2608004',
        'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '1210.00',
        'due_date' => '2026-08-22',
        'company_snapshot' => ['legal_name' => 'Původní dodavatel s.r.o.'],
        'client_snapshot' => ['name' => 'Klient s.r.o.', 'email' => 'snapshot@example.test'],
        'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);
    InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'invoice_id' => $invoice->getKey(),
        'sent_by_user_id' => $user->getKey(),
        'recipient' => 'old@example.test',
        'status' => InvoiceEmailStatusEnum::SENT->value,
        'queued_at' => '2026-08-08 10:00:00',
        'sent_at' => '2026-08-08 10:01:00',
        'created_at' => '2026-08-08 10:00:00',
    ]);
    InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'invoice_id' => $invoice->getKey(),
        'sent_by_user_id' => $user->getKey(),
        'recipient' => 'new@example.test',
        'status' => InvoiceEmailStatusEnum::FAILED->value,
        'queued_at' => '2026-08-08 11:00:00',
        'failed_at' => '2026-08-08 11:01:00',
        'failure_summary' => 'Bezpečná chyba.',
        'created_at' => '2026-08-08 11:00:00',
    ]);

    $response = $this->be($user, 'users')->get('/invoices/' . $invoice->getKey(), $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('props.email_defaults.recipient', 'snapshot@example.test');
    $response->assertJsonPath('props.email_defaults.subject', 'Faktura 2608004 – Původní dodavatel s.r.o.');
    $response->assertJsonPath('props.email_deliveries.0.recipient', 'new@example.test');
    $response->assertJsonPath('props.email_deliveries.0.status', InvoiceEmailStatusEnum::FAILED->value);
    $response->assertJsonPath('props.email_deliveries.1.status', InvoiceEmailStatusEnum::SENT->value);
});

\test('queued notification attaches the immutable PDF and records sent or terminal failure state', function (): void {
    Storage::fake('private');
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'client_id' => $client->getKey(),
        'created_by' => $user->getKey(),
        'number' => '2608005',
        'variable_symbol' => '2608005',
        'status' => InvoiceStatusEnum::ISSUED->value,
        'company_snapshot' => [
            'legal_name' => 'Dodavatel s.r.o.', 'street' => 'Ulice 1', 'postal_code' => '11000', 'city' => 'Praha',
            'register_entry' => 'MS Praha, C 123', 'registration_number' => '27074358', 'vat_number' => 'CZ27074358', 'email' => 'info@example.test', 'is_vat_payer' => true,
        ],
        'client_snapshot' => [
            'name' => 'Klient s.r.o.', 'street' => 'Ulice 2', 'postal_code' => '60200', 'city' => 'Brno',
            'registration_number' => '00006947', 'vat_number' => 'CZ00006947', 'email' => 'client@example.test',
        ],
        'bank_snapshot' => ['account' => '123456789', 'bank_code' => '0100'],
        'issued_at' => '2026-08-08 10:00:00',
    ]), Invoice::class);
    $delivery = Typer::assertInstance(InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(),
        'invoice_id' => $invoice->getKey(),
        'sent_by_user_id' => $user->getKey(),
        'recipient' => 'client@example.test',
        'reply_to' => 'reply@example.test',
        'subject' => 'Faktura 2608005',
        'body' => 'Dobrý den, faktura je v příloze.',
    ]), InvoiceEmailDelivery::class);
    $notification = new InvoiceEmailNotification($delivery->getKey());

    $mail = $notification->toMail(new AnonymousNotifiable());
    \expect($mail->subject)->toBe('Faktura 2608005')
        ->and((string) $mail->render())->toContain('#074b44', 'Faktura 2608005', 'PDF')
        ->and($mail->from)->toBe(['hello@example.com', 'EasyInvoice'])
        ->and($mail->replyTo)->toBe([['reply@example.test', null]])
        ->and($mail->rawAttachments[0]['name'])->toBe('invoice-2608005.pdf')
        ->and($mail->rawAttachments[0]['options'])->toBe(['mime' => 'application/pdf'])
        ->and($mail->rawAttachments[0]['data'])->toStartWith('%PDF-')
        ->and($notification->tries)->toBe(3)
        ->and($notification->backoff())->toBe([60, 300, 900]);

    $company->update(['legal_name' => 'Změněný dodavatel s.r.o.']);
    $client->update(['name' => 'Změněný klient s.r.o.']);
    $mailAfterMasterDataChanges = $notification->toMail(new AnonymousNotifiable());
    \expect($mailAfterMasterDataChanges->rawAttachments[0]['data'])->toBe($mail->rawAttachments[0]['data']);

    $notification->afterSending(new AnonymousNotifiable(), 'mail', null);
    \expect($delivery->fresh()?->getStatus())->toBe(InvoiceEmailStatusEnum::SENT)
        ->and($delivery->fresh()?->getSentAt())->not->toBeNull();

    \expect($notification->shouldSend(null, 'mail'))->toBeFalse();
    $notification->failed(new RuntimeException('stale failure'));
    \expect($delivery->fresh()?->getStatus())->toBe(InvoiceEmailStatusEnum::SENT);

    $delivery = InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $company->getKey(), 'invoice_id' => $invoice->getKey(), 'sent_by_user_id' => $user->getKey(),
    ]);
    $notification = new InvoiceEmailNotification($delivery->getKey());
    \expect($notification->shouldSend(null, 'mail'))->toBeTrue();
    $notification->failed(new RuntimeException('secret SMTP response'));
    \expect($notification->shouldSend(null, 'mail'))->toBeFalse();
    $failed = Typer::assertInstance($delivery->fresh(), InvoiceEmailDelivery::class);
    \expect($failed->getStatus())->toBe(InvoiceEmailStatusEnum::FAILED)
        ->and($failed->getFailureSummary())->not->toContain('secret SMTP response')
        ->and($failed->getFailedAt())->not->toBeNull();
});
