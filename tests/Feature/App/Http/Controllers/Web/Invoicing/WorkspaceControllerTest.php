<?php

declare(strict_types=1);

use App\Enums\InvoicePaymentSourceEnum;
use App\Jobs\AccountBackupJob;
use App\Jobs\PurgeGuestJob;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AccountingPackageService;
use App\Services\AccountRestoreService;
use App\Services\CompanyAccessService;
use App\Services\InvoiceCorrectionService;
use App\Services\InvoiceDraftService;
use App\Services\InvoiceIssueService;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceProformaService;
use App\Services\PaymentQrService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

\test('working copies enforce revision checks and recovery rotates access during grace', function (): void {
    $request = ['revision' => 0, 'payload' => '{"description":"Coffee"}'];
    $cookie = CompanyAccessService::GUEST_COOKIE;
    $created = $this->postJson('/invoice-drafts', $request)->assertOk()->assertJsonPath('revision', 1);
    $this->withCookie($cookie, Typer::assertString($created->getCookie($cookie)?->getValue()));
    $this->post('/invoice-drafts', $request)->assertStatus(409);
    $this->postJson('/invoice-drafts', ['revision' => 1, 'workspace_scope' => \hash('sha256', 'new'), 'payload' => '{}'])->assertStatus(409);
    $this->post('/invoices', ['workspace_scope' => \hash('sha256', 'new')])->assertUnprocessable();
    $this->assertDatabaseCount('invoices', 0);
    $code = $this->post('/guest/recovery/generate')->assertOk()->json('code');
    $this->travel(80)->days();
    $this->get('/invoices/create', $this->inertiaHeaders())->assertJsonPath('props.working_copy', $request['payload'])->assertCookie($cookie);
    $this->travel(91)->days();
    $this->get('/invoices/create', $this->inertiaHeaders())->assertJsonPath('props.working_copy', null);
    $recovered = $this->post('/guest/recovery', ['code' => $code])->assertOk();
    $this->post('/guest/recovery', ['code' => $code])->assertNotFound();
    $this->get('/exports')->assertNotFound();
    $this->withCookie($cookie, Typer::assertString($recovered->getCookie($cookie)?->getValue()));
    $this->get('/invoices/create', $this->inertiaHeaders())->assertJsonPath('props.working_copy', $request['payload']);
    $this->get('/guest/workspace', $this->inertiaHeaders())->assertOk();
    $this->post('/guest/workspace/delete', ['confirmed' => true])->assertRedirect('/');
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('invoice_drafts', 0);
});

\test('guest export and cleanup respect expiry, registration and private files', function (): void {
    Storage::fake('private');
    $account = UserFactory::new()->createOne();
    $cookie = CompanyAccessService::GUEST_COOKIE;
    $created = $this->post('/invoice-drafts', ['revision' => 0, 'payload' => '{}'])->assertOk();
    $this->withCookie($cookie, Typer::assertString($created->getCookie($cookie)?->getValue()));
    $data = [
        'supplier' => \guestCompanyPayload(),
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'revision' => 1, 'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-24',
        'items' => [['description' => 'Coffee', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ];
    $this->postJson('/invoices/preview', $data)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('companies', 0);
    $this->post('/invoices', $data)->assertRedirect();
    $this->post('/invoices', $data)->assertUnprocessable();
    $invoice = Invoice::query()->sole();
    $this->post('/invoices/' . $invoice->getKey() . '/duplicate')->assertRedirect();
    $this->assertDatabaseCount('invoices', 2);
    $this->delete('/invoices/' . $invoice->getKey())->assertStatus(409);
    $this->delete('/invoices/' . Invoice::query()->where('status', 'draft')->sole()->getKey())->assertRedirect('/invoices');
    $this->assertDatabaseCount('invoices', 1);
    $path = Typer::assertString($invoice->getPdfPath());
    Storage::disk('private')->delete($path);
    $invoice->forceFill(['pdf_path' => null])->save();
    $this->get('/exports')->assertOk()->assertDownload('easyinvoice.zip');
    $path = Typer::assertString($invoice->refresh()->getPdfPath());
    Storage::disk('private')->assertExists($path);
    $owner = User::query()->whereNull('email')->sole();
    $job = new PurgeGuestJob(Typer::assertInt($owner->getKey()));
    $this->travel(119)->days();
    $job->handle();
    $this->assertDatabaseCount('companies', 1);
    $this->travel(2)->days();
    $job->handle();
    $job->handle();
    (new PurgeGuestJob(Typer::assertInt($account->getKey())))->handle();
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('companies', 0);
    $this->assertDatabaseCount('invoices', 0);
    Storage::disk('private')->assertMissing($path);
});

\test('registry lookup caches an exact IČO match and never writes a party', function (): void {
    Http::fake(['ares.gov.cz/*' => Http::response(['ico' => '01234567', 'obchodniJmeno' => 'Example', 'sidlo' => ['nazevObce' => 'Praha', 'psc' => 11000]])]);
    foreach ([1, 2] as $attempt) {
        $this->post('/company-lookup', ['ico' => '01234567'])->assertOk()->assertJsonPath('name', 'Example');
    }
    Http::assertSentCount(1);
    $this->assertDatabaseCount('companies', 0);
});

\test('private catalog and branding are scoped and captured on issue', function (): void {
    Storage::fake('private');
    $cookie = CompanyAccessService::GUEST_COOKIE;
    $created = $this->post('/invoicing/company', \guestCompanyPayload());
    $this->withCookie($cookie, Typer::assertString($created->getCookie($cookie)?->getValue()));
    $line = ['description' => 'Consultation', 'unit' => 'hr', 'unit_price_without_vat' => '450.00', 'vat_rate' => '21.00'];
    $this->post('/catalog', $line)->assertRedirect();
    $this->get('/catalog', $this->inertiaHeaders())->assertJsonPath('props.items.0.description', 'Consultation');
    $design = ['template' => 'modern', 'accent' => '#115533', 'footer' => 'Thank you', 'instructions' => 'Transfer'];
    $this->post('/invoicing/appearance', $design)->assertRedirect();
    $this->get('/invoicing/appearance', $this->inertiaHeaders())->assertJsonPath('props.appearance.accent', '#115533');
    $this->post('/invoices', [
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-24',
        'items' => [['quantity' => '1.000', ...$line]],
    ])->assertRedirect();
    $invoice = Invoice::query()->sole();
    $this->post('/invoicing/appearance', ['template' => 'minimal', ...['accent' => '#990000', 'footer' => null, 'instructions' => null]])->assertRedirect();
    \expect($invoice->getCompanySnapshot()['appearance'] ?? null)->toContain('modern');
    $this->post('/catalog/1/delete')->assertRedirect();
    $this->assertDatabaseCount('catalog_items', 0);
});

\test('payment codes use validated domestic accounts and the remaining amount', function (): void {
    $qr = new PaymentQrService();
    \expect($qr->iban('19-2000145399', '0800'))->toBe('CZ6508000000192000145399')
        ->and($qr->iban('19-2000145398', '0800'))->toBeNull();
    $invoice = (new Invoice())->forceFill(['currency' => 'CZK', 'document_type' => 'invoice', 'variable_symbol' => '2609012', 'bank_snapshot' => ['account' => '19-2000145399', 'bank_code' => '0800']]);
    \expect($qr->image($invoice, '450.00'))->toStartWith('data:image/png;base64,')->not->toBe($qr->image($invoice, '350.00'))
        ->and($qr->image($invoice, '0.00'))->toBeNull();
});

\test('foreign invoices snapshot the rate and do not inflate domestic totals', function (): void {
    Storage::fake('private');
    Http::fake(['www.cnb.cz/*' => Http::response("10.09.2026 #1\nEMU|euro|1|EUR|24,560\n")]);
    $this->travelTo(\now()->setDate(2026, 9, 20));
    $this->post('/exchange-rates', ['currency' => 'EUR', 'date' => '2026-09-10'])->assertJsonPath('rate', '24.560');
    $response = $this->post('/invoices', [
        'supplier' => \guestCompanyPayload(), 'currency' => 'EUR', 'exchange_rate' => '24.560', 'rate_date' => '2026-09-10',
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-24',
        'items' => [['description' => 'Coffee', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ])->assertRedirect();
    $invoice = Invoice::query()->sole();
    \expect($invoice->getCurrency())->toBe('EUR')->and($invoice->getRateSource())->toBe('CNB');
    $cookie = CompanyAccessService::GUEST_COOKIE;
    $this->withCookie($cookie, Typer::assertString($response->getCookie($cookie)?->getValue()));
    $this->get('/dashboard', $this->inertiaHeaders())->assertJsonPath('props.metrics.unpaid', '0.00');
    $this->get('/invoices/' . $invoice->getKey() . '/isdoc')->assertOk()->assertSee('ForeignCurrencyCode', false);
    $this->get('/dashboard?currency=EUR', $this->inertiaHeaders())->assertJsonPath('props.metrics.unpaid', '121.00');
});

\test('an encrypted snapshot restores registered records and excludes anonymous credentials', function (): void {
    Storage::fake('private');
    $account = UserFactory::new()->createOne();
    $this->post('/invoice-drafts', ['revision' => 0, 'payload' => '{}'])->assertOk();
    $this->be($account, 'users')->post('/invoicing/company', \guestCompanyPayload())->assertRedirect();
    $this->post('/invoices', [
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-24',
        'items' => [['description' => 'Coffee', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ])->assertRedirect();
    $invoice = Invoice::query()->sole();
    $path = Storage::disk('private')->path('snapshot.zip');
    $key = \bin2hex(\random_bytes(32));
    (new AccountBackupJob())->write($path, $key);
    $zip = new ZipArchive();
    \expect($zip->open($path))->toBeTrue();
    $zip->setPassword('incorrect');
    \expect($zip->getFromName('manifest.json'))->toBeFalse();
    $zip->setPassword($key);
    $users = \json_decode($zip->getFromName('users/1.json'), true, 512, \JSON_THROW_ON_ERROR);
    \expect($users)->toHaveCount(1)->and($users[0]['email'])->toBe($account->getEmail());
    $row = \json_decode($zip->getFromName('invoices/1.json'), true, 512, \JSON_THROW_ON_ERROR)[0];
    $restored = (new Invoice())->newFromBuilder($row);
    \expect($restored->getTotalWithVat())->toBe('121.00')->and($zip->getFromName($row['pdf_path']))->toBe(Storage::disk('private')->get($invoice->getPdfPath()));
    $zip->close();
});

\test('the Prague business date rolls over before UTC for invoice defaults and dashboard balances', function (): void {
    $this->travelTo(\now()->setDate(2026, 9, 30)->setTime(22, 30));
    $user = UserFactory::new()->createOne();
    $this->be($user, 'users')->post('/invoicing/company', \guestCompanyPayload())->assertRedirect();
    $this->get('/invoices/create', $this->inertiaHeaders())->assertJsonPath('props.defaults.issue_date', '2026-10-01');
    Storage::fake('private');
    $this->post('/invoices', [
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-30',
        'items' => [['description' => 'Coffee', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ])->assertRedirect();
    $this->get('/dashboard', $this->inertiaHeaders())->assertJsonPath('props.month', '2026-10')->assertJsonPath('props.metrics.overdue', '121.00')->assertJsonCount(0, 'props.upcoming');
    $this->get('/invoices/' . Invoice::query()->sole()->getKey(), $this->inertiaHeaders())->assertJsonPath('props.invoice.overdue', true);
    $this->get('/invoices?view=overdue', $this->inertiaHeaders())->assertJsonPath('props.summaries.overdue.0.records', 1)->assertJsonPath('props.summaries.open.0.currency', 'CZK')->assertJsonCount(0, 'props.summaries.paid')->assertJsonPath('props.today', '2026-10-01');
});

\test('numbering and accountant exports separate tax, issue and cash dates', function (): void {
    Storage::fake('private');
    $this->be(UserFactory::new()->createOne(), 'users');
    $this->post('/invoicing/company', ['registration_number' => '12345678'] + \guestCompanyPayload())->assertUnprocessable();
    $this->post('/invoicing/company', ['registration_number' => '00006947'] + \guestCompanyPayload())->assertRedirect();
    $this->get('/invoicing/numbering', $this->inertiaHeaders())->assertOk()->assertJsonCount(0, 'props.series')->assertJsonMissingPath('props.exports');
    $this->get('/accounting')->assertNotFound();
    $this->post('/invoicing/numbering', ['kind' => 'official', 'prefix' => 'FA', 'monthly' => false, 'separator' => true, 'padding' => 4, 'starting' => 1010, 'date' => '2026-09-10'])->assertRedirect();
    $data = [
        'customer' => ['name' => '=Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-08-30', 'due_date' => '2026-09-24',
        'items' => [['description' => 'Work', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ];
    $this->post('/invoices', ['tax_classification' => 'reverse_charge'] + $data)->assertUnprocessable();
    $invalid = $data;
    $invalid['items'][0]['quantity'] = '1000000.000';
    $invalid['items'][0]['unit_price_without_vat'] = '100000000.00';
    $this->post('/invoices', $invalid)->assertUnprocessable();
    $invalid = $data;
    $invalid['items'][0]['vat_rate'] = '0.00';
    $this->post('/invoices', $invalid)->assertUnprocessable();
    $this->post('/invoices', $data)->assertRedirect();
    $invoice = Invoice::query()->sole();
    \expect($invoice->getNumber())->toBe('FA2026-1010')->and($invoice->getVariableSymbol())->toBe('20261010');
    \expect(fn() => $invoice->update(['number' => 'CHANGED']))->toThrow(ConflictHttpException::class);
    $this->post('/invoices/' . $invoice->getKey() . '/notes', ['note' => 'Private memo'])->assertRedirect();
    $this->post('/invoices/' . $invoice->getKey() . '/payments', ['paid_on' => '2026-09-12', 'amount' => '31.00'])->assertRedirect();
    $this->post('/invoices/' . $invoice->getKey() . '/payments', ['paid_on' => '2026-10-12', 'amount' => '90.00'])->assertRedirect();
    $this->assertDatabaseHas('invoice_activities', ['event' => 'issued', 'invoice_id' => $invoice->getKey()]);
    $this->assertDatabaseHas('invoice_activities', ['event' => 'payment', 'invoice_id' => $invoice->getKey()]);
    $this->get('/invoices/' . $invoice->getKey(), $this->inertiaHeaders())->assertJsonPath('props.annotations.0.note', 'Private memo');
    $this->get('/accounting/export?from=2026-09-30&to=2026-09-01')->assertNotFound();
    foreach (['08', '09'] as $month){
        $path = (new AccountingPackageService())->build(Company::query()->sole(), '2026-' . $month . '-01', '2026-' . $month . '-30');
        $archive = new ZipArchive();
        \expect($archive->open($path))->toBeTrue();
        \expect($archive->getFromName('Summary.pdf'))->toStartWith('%PDF')
            ->and($archive->getFromName('invoices.json'))->toBeFalse();
        if ($month === '08'){
            \expect($archive->getFromName('VAT-breakdown.csv'))->toContain('FA2026-1010;2026-08-30', '21.00')->and($archive->getFromName('Invoices.csv'))->not->toContain('FA2026');
        }
        if ($month === '09'){
            \expect($archive->getFromName('Invoices.csv'))->toContain('FA2026-1010', '\'=Buyer')
                ->and($archive->getFromName('VAT-breakdown.csv'))->not->toContain('FA2026')
                ->and($archive->getFromName('Outstanding.csv'))->toContain('121.00', '90.00')
                ->and($archive->getFromName('Payments.csv'))->toContain('31.00')->not->toContain('90.00')
                ->and($archive->getFromName('Invoices.csv'))->not->toContain('Private memo')
                ->and($archive->getFromName('invoice_activities.json'))->toBeFalse()
                ->and($archive->getFromName('ISDOC/FA2026-1010.isdoc'))->toContain('FA2026-1010');
        }
        $archive->close();
        \unlink($path);
    }
    $this->assertDatabaseCount('accounting_exports', 2);
    $this->get('/invoices/pdfs?ids[]=' . $invoice->getKey() . '&ids[]=9999999')->assertNotFound();
    $this->get('/invoices/pdfs?ids[]=' . $invoice->getKey())->assertOk()->assertDownload('invoices.zip');
});

\test('Fakturoid preview is reversible, excludes conflicts, and cannot reissue history', function (): void {
    Storage::fake('private');
    $user = UserFactory::new()->createOne();
    $this->be($user, 'users')->post('/invoicing/company', \guestCompanyPayload())->assertRedirect();
    $csv = "Název;IČO;Ulice;Město;PSČ\nFirma;00006947;Ulice;Praha;11000\nFirma;00006947;Ulice;Praha;11000";
    $xml = '<invoices><invoice><id>88</id><number>FA2026-009</number><issued-on>2026-08-03</issued-on><currency>CZK</currency><paid-on>2026-09-01</paid-on></invoice></invoices>';
    $original = '%PDF-1.4 synthetic original';
    $files = static fn(): array => ['originals' => [UploadedFile::fake()->createWithContent('FA2026-009.pdf', $original)], 'contacts' => UploadedFile::fake()->createWithContent('clients.csv', $csv), 'invoices' => UploadedFile::fake()->createWithContent('history.xml', $xml)];
    $path = '/invoicing/import';
    $this->post($path, ['invoices' => UploadedFile::fake()->createWithContent('bad.xml', '<!DOCTYPE x><x/>')])->assertUnprocessable();
    $preview = $this->post($path, $files(), $this->inertiaHeaders())->assertOk()->assertJsonCount(1, 'props.preview.contacts')->assertJsonPath('props.preview.next', 'FA2026-010');
    $this->assertDatabaseCount('clients', 0);
    $this->assertDatabaseCount('historical_invoices', 0);
    $this->post($path, ['digest' => $preview->json('props.preview.digest'), ...$files()])->assertRedirect();
    $this->assertDatabaseCount('clients', 1);
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('historical_invoices', 1);
    $this->post($path, $files(), $this->inertiaHeaders())->assertJsonCount(0, 'props.preview.invoices')->assertJsonCount(0, 'props.preview.contacts');
    $batch = $this->get($path, $this->inertiaHeaders())->assertJsonPath('props.batches.0.report.invoices.0.paid_on', '2026-09-01')->json('props.batches.0.id');
    $this->be(UserFactory::new()->createOne(), 'users')->post('/invoicing/company', \guestCompanyPayload())->assertRedirect();
    $this->get($path . '/' . $batch . '/original?number=FA2026-009')->assertNotFound();
    $this->get($path, $this->inertiaHeaders())->assertJsonCount(0, 'props.batches');
    $this->post($path . '/' . $batch . '/delete')->assertNotFound();
    $this->be($user, 'users')->get($path . '/' . $batch . '/original?number=FA2026-009')->assertOk()->assertContent($original);
    $this->post('/invoicing/numbering', ['kind' => 'official', 'prefix' => 'FA', 'monthly' => false, 'separator' => true, 'padding' => 3, 'starting' => 9, 'date' => '2026-08-03'])->assertRedirect();
    $this->post('/invoices', ['customer' => ['name' => 'New customer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'], 'issue' => true, 'issue_date' => '2026-08-10', 'tax_date' => '2026-08-10', 'due_date' => '2026-08-24', 'items' => [['description' => 'Work', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']]])->assertRedirect();
    \expect(Invoice::query()->sole()->getNumber())->toBe('FA2026-010');
    $this->post($path . '/' . $batch . '/delete')->assertRedirect();
    $this->assertDatabaseCount('clients', 1);
    $this->assertDatabaseMissing('clients', ['name' => 'Firma']);
    $this->assertDatabaseCount('historical_invoices', 0);
});

\test('historical VAT status and document preferences survive company changes', function (): void {
    Storage::fake('private');
    $this->be(UserFactory::new()->createOne(), 'users');
    $company = ['is_vat_payer' => false, 'document_language' => 'sk', 'bic' => 'GIBACZPX', 'bank_account' => '19-2000145399', 'bank_code' => '0800'] + \guestCompanyPayload();
    $this->post('/invoicing/company', $company)->assertRedirect();
    $change = ['effective_on' => '2026-03-01', 'is_vat_payer' => true] + $company;
    $this->travelTo('2026-04-04');
    $this->post('/invoicing/company', $change)->assertRedirect();
    $this->assertDatabaseHas('company_vat_periods', ['effective_on' => '2026-03-01', 'payer' => true]);
    $data = [
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-03-02', 'tax_date' => '2026-02-28', 'due_date' => '2026-03-12',
        'items' => [['description' => 'Work', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ];
    $this->post('/invoices', $data)->assertUnprocessable();
    $this->assertDatabaseCount('invoices', 0);
    $this->post('/invoices', ['tax_date' => '2026-03-01'] + $data)->assertRedirect();
    $invoice = Invoice::query()->sole();
    $this->post('/invoicing/company', ['document_language' => 'en'] + $change)->assertRedirect();
    \expect($invoice->refresh()->getCompanySnapshot())->toMatchArray(['document_language' => 'sk', 'tax_classification' => 'domestic'])
        ->and($invoice->getBankSnapshot())->toMatchArray(['iban' => 'CZ6508000000192000145399', 'bic' => 'GIBACZPX']);
});

\test('an encrypted snapshot restores a full empty workspace including PDF bytes and refuses overwrites', function (): void {
    Storage::fake('private');
    $owner = UserFactory::new()->password('private-password')->createOne();
    $this->be($owner, 'users')->post('/invoicing/company', \guestCompanyPayload())->assertRedirect();
    $this->post('/invoices', [
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000'],
        'issue' => true, 'issue_date' => '2026-03-02', 'tax_date' => '2026-03-01', 'due_date' => '2026-03-12',
        'items' => [['description' => 'Work', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ])->assertRedirect();
    $invoice = Invoice::query()->sole();
    $pdf = Typer::assertString($invoice->getPdfPath());
    $disk = Storage::disk('private');
    $bytes = $disk->get($pdf);
    $snapshot = $disk->path('restore-test.zip');
    $password = \bin2hex(\random_bytes(32));
    $backup = new AccountBackupJob();
    $backup->write($snapshot, $password);
    $volume = $disk->path('replica');
    \expect(fn() => $backup->mirror($snapshot, $volume))->toThrow(RuntimeException::class);
    $disk->put('replica/.easyinvoice-backup-volume', '');
    $backup->mirror($snapshot, $volume);
    \expect($disk->get('replica/restore-test.zip'))->toBe($disk->get('restore-test.zip'));
    $snapshot = $disk->path('replica/restore-test.zip');
    $this->post('/settings/delete', ['confirmed' => true, 'current_password' => 'private-password'])->assertRedirect('/');
    $disk->assertMissing($pdf);
    $this->assertDatabaseCount('invoices', 0);
    $service = new AccountRestoreService();
    \expect(fn() => $service->restore($snapshot, \str_repeat('x', 32)))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('users', 0);
    Config::set('filesystems.backup_password', $password);
    $this->artisan('accounts:restore', ['archive' => $snapshot])->assertSuccessful();
    \expect($disk->get($pdf))->toBe($bytes)->and(Invoice::query()->sole()->getNumber())->toBe($invoice->getNumber());
    $this->assertDatabaseHas('invoice_activities', ['event' => 'issued']);
    \expect(fn() => $service->restore($snapshot, $password))->toThrow(RuntimeException::class);
    $this->assertDatabaseCount('invoices', 1);
});

\test('accounting handoff reconciles advances across months, corrections and foreign currency', function (): void {
    $this->travelTo('2026-09-10 12:00');
    Storage::fake('private');
    Notification::fake();
    $user = UserFactory::new()->createOne();
    $this->be($user, 'users');
    $supplier = ['legal_name' => 'UKÁZKA • Testovací studio', 'bank_account' => '19-2000145399', 'bank_code' => '0800', 'bic' => 'GIBACZPX', 'register_entry' => 'Ukázkový zápis, oddíl C, vložka 123', 'registration_number' => '12345679', 'vat_number' => 'CZ12345679'] + \guestCompanyPayload();
    $this->post('/invoicing/company', $supplier)->assertRedirect();
    $company = Company::query()->sole();
    $client = Client::query()->create(['company_id' => $company->getKey(), 'name' => 'Ukázkový odběratel', 'street' => 'Příklad 1', 'city' => 'Brno', 'country_code' => 'CZ', 'postal_code' => '60200', 'email' => 'client@example.test'])->refresh();
    $this->post('/invoicing/appearance', ['template' => 'modern', 'accent' => '#00685f', 'footer' => 'TEST • Vzor pro kontrolu účetní. Neplaťte.', 'instructions' => null])->assertRedirect();
    $items = [['description' => 'Položka A', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00'], ['description' => 'Položka B', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '12.00']];
    $issuer = new InvoiceIssueService();
    $proformas = new InvoiceProformaService();
    $payments = new InvoicePaymentService();
    $proforma = $issuer->issue($proformas->create($company, $user, $client, null, '2026-08-15', '2026-09-05', null, $items), $company);
    foreach (['2026-08-20', '2026-09-02'] as $date){
        $this->travelTo($date . ' 12:00');
        $payments->record($proforma, $company, $user, '58.25', $date, InvoicePaymentSourceEnum::MANUAL, null, null, null);
    }
    $this->travelTo('2026-09-10 12:00');
    $final = $issuer->issue($proformas->convert($proforma, $company, $user, '2026-09-04', '2026-09-04', '2026-09-18'), $company);
    \expect($payments->summary($final)['amount_due'])->toBe('116.50');
    $invoice = $issuer->issue((new InvoiceDraftService())->create($company, $user, $client, null, '2026-09-05', '2026-09-05', '2026-09-19', null, $items), $company);
    $payments->record($invoice, $company, $user, '50.00', '2026-09-06', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $corrections = new InvoiceCorrectionService();
    $credit = $corrections->create($invoice, $company, $user, '2026-09-07', '2026-09-07', 'Snížení ceny', [['corrected_invoice_item_id' => $invoice->items()->firstOrFail()->getKey(), 'description' => 'Položka A', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '20.00']]);
    $corrections->issue($credit, $company);
    $this->post('/invoices', ['client_id' => $client->getKey(), 'currency' => 'EUR', 'exchange_rate' => '24.560', 'rate_date' => '2026-09-10', 'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-24', 'items' => $items])->assertRedirect();
    $service = new AccountingPackageService();
    foreach (['08' => '31', '09' => '30'] as $month => $last){
        $archive = $service->build($company, '2026-' . $month . '-01', '2026-' . $month . '-' . $last);
        $zip = new ZipArchive();
        \expect($zip->open($archive))->toBeTrue();
        \expect($zip->getFromName('Payments.csv'))->toContain('58.25');
        if ($month === '09'){
            \expect($zip->getFromName('VAT-breakdown.csv'))->toContain('-4.20', '515.76', '294.72')
                ->and($zip->getFromName('Outstanding.csv'))->toContain('158.80', '116.50')
                ->and($zip->getFromName('Exceptions.csv'))->toContain('credit_note', 'advance_tax_document');
        }
        $zip->close();
        \unlink($archive);
    }
    $this->be(UserFactory::new()->createOne(), 'users');
    $this->post('/invoicing/company', ['is_vat_payer' => false, 'legal_name' => 'UKÁZKA • Studio neplátce', 'vat_number' => null] + $supplier)->assertRedirect();
    $this->post('/invoices', ['customer' => ['name' => 'Ukázkový odběratel', 'street' => 'Příklad 1', 'city' => 'Brno', 'postal_code' => '60200'], 'issue' => true, 'issue_date' => '2026-09-10', 'tax_date' => '2026-09-10', 'due_date' => '2026-09-24', 'notes' => 'Testovací doklad. Neplaťte.', 'items' => [['description' => 'Položka C', 'quantity' => '1.500', 'unit' => 'h', 'unit_price_without_vat' => '200.00', 'vat_rate' => '0.00']]])->assertRedirect();
    $other = Company::query()->where('is_vat_payer', false)->sole();
    $foreign = $other->invoices()->sole();
    $this->get('/invoices/pdfs?ids[]=' . $foreign->getKey() . '&ids[]=' . $invoice->getKey())->assertNotFound();
    $this->get('/invoices/' . $foreign->getKey(), $this->inertiaHeaders())->assertJsonPath('props.previous_id', null)->assertJsonPath('props.next_id', null);
    $archive = $service->build($other, '2026-09-01', '2026-09-30');
    $zip = new ZipArchive();
    \expect($zip->open($archive))->toBeTrue();
    \expect($zip->getFromName('Invoices.csv'))->toContain('300.00')->not->toContain('EUR', 'credit_note')
        ->and($zip->getFromName('VAT-breakdown.csv'))->not->toContain('2609001');
    $zip->close();
    \unlink($archive);
});

\test('parallel MySQL issuers allocate unique numbers and numeric payment references', function (): void {
    if (DB::connection()->getDriverName() !== 'mysql'){
        $this->markTestSkipped('Requires the separate MySQL regression run.');
    }
    $default = DB::getDefaultConnection();
    $database = DB::connection()->getDatabaseName();
    Config::set('database.connections.parallel_fixture', Config::get('database.connections.' . $default));
    DB::setDefaultConnection('parallel_fixture');
    try {
        $company = CompanyFactory::new()->createOne();
        $user = UserFactory::new()->createOne();
        $client = ClientFactory::new()->createOne(['company_id' => $company->getKey()]);
        $companyId = $company->getKey();
        DB::table('number_series')->insert(['company_id' => $companyId, 'kind' => 'official', 'prefix' => 'FA', 'monthly' => false, 'separator' => true, 'padding' => 4, 'starting' => 999, 'first_period' => '2026', 'counters' => '{}']);
        $tasks = [];
        for ($index = 0; $index < 4; ++$index){
            $draft = (new InvoiceDraftService())->create($company, $user, $client, null, '2026-08-01', '2026-08-01', '2026-08-10', null, [['description' => 'Work', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']]);
            $invoiceId = $draft->getKey();
            $tasks[] = \parallelIssuer($database, $companyId, $invoiceId);
        }
        $numbers = Concurrency::driver('process')->run($tasks);
        \sort($numbers);
        \expect($numbers)->toBe(['FA2026-0999', 'FA2026-1000', 'FA2026-1001', 'FA2026-1002']);
        \expect($company->invoices()->distinct()->count('variable_symbol'))->toBe(4);
    } finally {
        DB::setDefaultConnection($default);
        if (isset($company)){
            $company->invoices()->delete();
            $company->delete();
        }
        if (isset($user)){$user->delete(); }
        DB::purge('parallel_fixture');
    }
});

/**
 * Build a worker outside the runtime-generated Pest test class.
 */
function parallelIssuer(string $database, int $companyId, int $invoiceId): Closure
{
    return static function () use ($database, $companyId, $invoiceId): string {
        if (DB::connection()->getDriverName() !== 'mysql' || $database !== DB::connection()->getDatabaseName() || !\app()->runningUnitTests()){
            throw new RuntimeException('Unexpected worker environment.');
        }
        $company = Company::query()->whereKey($companyId)->firstOrFail();
        $invoice = Invoice::query()->where('company_id', $companyId)->whereKey($invoiceId)->firstOrFail();

        return (new InvoiceIssueService())->issue($invoice, $company)->getNumber();
    };
}
