<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\User;
use App\Services\InvoiceCorrectionService;
use App\Services\InvoicePaymentService;
use App\Services\InvoicePdfService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\InvoiceItemFactory;
use Database\Factories\InvoiceSequenceFactory;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

/**
 * Create one issued original invoice with immutable snapshots and a single item.
 *
 * @return array{0:Company,1:User,2:Invoice,3:InvoiceItem}
 */
function correctionFixture(): array
{
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['legal_name' => 'Issuer s.r.o.']), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey(), 'name' => 'Client s.r.o.']), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608001', 'variable_symbol' => '2608001', 'status' => InvoiceStatusEnum::ISSUED->value,
        'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00',
        'issued_at' => '2026-08-01 10:00:00',
        'company_snapshot' => ['legal_name' => 'Issuer s.r.o.', 'is_vat_payer' => true],
        'client_snapshot' => ['name' => 'Client s.r.o.', 'email' => 'client@example.test'],
        'bank_snapshot' => ['account' => '123', 'bank_code' => '0100'],
    ]), Invoice::class);
    $item = Typer::assertInstance(InvoiceItemFactory::new()->createOne([
        'invoice_id' => $invoice->getKey(), 'description' => 'Consulting', 'quantity' => '1.000',
        'unit_price_without_vat' => '100.00', 'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00',
    ]), InvoiceItem::class);
    InvoiceSequenceFactory::new()->createOne(['company_id' => $company->getKey(), 'period' => '202608', 'last_number' => 1]);

    return [$company, $user, $invoice, $item];
}

\test('credit note drafts issue with copied snapshots and reduce the adjusted balance', function (): void {
    Storage::fake('private');
    [$company, $user, $invoice, $item] = \correctionFixture();
    $originalPdf = (new InvoicePdfService())->contents($invoice);
    $service = new InvoiceCorrectionService();
    $credit = $service->create($invoice, $company, $user, '2026-08-08', '2026-08-08', 'Reduced scope', [[
        'corrected_invoice_item_id' => $item->getKey(), 'description' => 'Reduced scope',
        'quantity' => '0.500', 'unit' => 'ks', 'unit_price_without_vat' => '100.00',
    ]]);

    \expect($credit->getDocumentType())->toBe(InvoiceDocumentTypeEnum::CREDIT_NOTE)
        ->and($credit->getCorrectedInvoiceId())->toBe($invoice->getKey())
        ->and($credit->getTotalWithVat())->toBe('-60.50')
        ->and($credit->getDueDate())->toBeNull();

    $issued = $service->issue($credit, $company);
    (new InvoicePdfService())->contents($issued);
    $issued->refresh();
    $summary = (new InvoicePaymentService())->summary($invoice->refresh());

    \expect($issued->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($issued->getNumber())->toBe('2608002')
        ->and($issued->getCompanySnapshot())->toBe($invoice->getCompanySnapshot())
        ->and($issued->getPdfPath())->toStartWith('invoices/' . $company->getKey() . '/2026/08/credit-note-')
        ->and((new InvoicePdfService())->contents($invoice->refresh()))->toBe($originalPdf)
        ->and($summary)->toMatchArray([
            'original_amount' => '121.00', 'credited_amount' => '60.50', 'adjusted_amount' => '60.50',
            'amount_due' => '60.50', 'state' => InvoicePaymentStateEnum::UNPAID->value,
        ]);
});

\test('issued credits cannot exceed the remaining value of an original item', function (): void {
    [$company, $user, $invoice, $item] = \correctionFixture();
    $service = new InvoiceCorrectionService();
    $first = $service->create($invoice, $company, $user, '2026-08-08', '2026-08-08', 'First correction', [[
        'corrected_invoice_item_id' => $item->getKey(), 'description' => 'First', 'quantity' => '0.750',
        'unit' => 'ks', 'unit_price_without_vat' => '100.00',
    ]]);
    $service->issue($first, $company);
    $second = $service->create($invoice, $company, $user, '2026-08-09', '2026-08-09', 'Second correction', [[
        'corrected_invoice_item_id' => $item->getKey(), 'description' => 'Second', 'quantity' => '0.500',
        'unit' => 'ks', 'unit_price_without_vat' => '100.00',
    ]]);

    \expect(fn() => $service->issue($second, $company))->toThrow(ConflictHttpException::class)
        ->and($second->refresh()->getStatus())->toBe(InvoiceStatusEnum::DRAFT);
});

\test('crediting a paid invoice exposes an overpayment and keeps payment history', function (): void {
    [$company, $user, $invoice, $item] = \correctionFixture();
    $payments = new InvoicePaymentService();
    $payments->record($invoice, $company, $user, '121.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $credit = (new InvoiceCorrectionService())->create($invoice, $company, $user, '2026-08-08', '2026-08-08', 'Discount', [[
        'corrected_invoice_item_id' => $item->getKey(), 'description' => 'Discount', 'quantity' => '0.250',
        'unit' => 'ks', 'unit_price_without_vat' => '100.00',
    ]]);
    (new InvoiceCorrectionService())->issue($credit, $company);

    \expect($payments->summary($invoice->refresh()))->toMatchArray([
        'adjusted_amount' => '90.75', 'amount_paid' => '121.00', 'amount_due' => '0.00',
        'overpaid_amount' => '30.25', 'state' => InvoicePaymentStateEnum::OVERPAID->value,
    ])->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::PAID);
});
