<?php

declare(strict_types=1);

use App\Enums\InvoiceAdvanceTaxCorrectionCauseEnum;
use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxCorrection;
use App\Models\InvoiceAdvanceTaxLine;
use App\Models\InvoiceEmailDelivery;
use App\Models\InvoicePaymentRefund;
use App\Models\User;
use App\Notifications\InvoiceEmailNotification;
use App\Services\InvoiceCancellationService;
use App\Services\InvoiceIssueService;
use App\Services\InvoicePaymentRefundService;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceProformaService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

/**
 * @return array{0:Company,1:User,2:Invoice}
 */
function refundFixture(bool $vatPayer = true): array
{
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(['is_vat_payer' => $vatPayer]), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey(), 'email' => 'refund@example.test']), Client::class);
    $proforma = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '92608001', 'variable_symbol' => '92608001', 'issue_date' => '2026-08-01', 'tax_date' => null,
        'due_date' => '2026-08-15', 'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_without_vat' => '200.00', 'total_vat' => $vatPayer ? '33.00' : '0.00',
        'total_with_vat' => $vatPayer ? '233.00' : '200.00', 'company_snapshot' => ['legal_name' => 'Issuer', 'is_vat_payer' => $vatPayer],
        'client_snapshot' => ['name' => 'Client', 'email' => 'refund@example.test'], 'bank_snapshot' => [], 'issued_at' => '2026-08-01 09:00:00',
    ]), Invoice::class);
    $proforma->items()->createMany($vatPayer ? [
        ['description' => 'Consulting', 'quantity' => '1.000', 'unit' => 'h', 'unit_price_without_vat' => '100.00', 'vat_rate_snapshot' => '21.00', 'total_without_vat' => '100.00', 'total_vat' => '21.00', 'total_with_vat' => '121.00', 'order_index' => 0],
        ['description' => 'Books', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate_snapshot' => '12.00', 'total_without_vat' => '100.00', 'total_vat' => '12.00', 'total_with_vat' => '112.00', 'order_index' => 1],
    ] : [[
        'description' => 'Service', 'quantity' => '1.000', 'unit' => 'h', 'unit_price_without_vat' => '200.00', 'vat_rate_snapshot' => '0.00',
        'total_without_vat' => '200.00', 'total_vat' => '0.00', 'total_with_vat' => '200.00', 'order_index' => 0,
    ]]);

    return [$company, $user, $proforma];
}

\test('partial and full refunds reduce net settlement and issue deterministic vat corrections', function (): void {
    Notification::fake();
    Carbon::setTestNow('2026-08-08 10:00:00');
    [$company, $user, $proforma] = \refundFixture();
    $payments = new InvoicePaymentService();
    $payment = $payments->record($proforma, $company, $user, '100.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $refunds = new InvoicePaymentRefundService();

    $first = $refunds->record($proforma, $payment, $company, $user, '40.00', '2026-08-06', 'Partial return', 'RF-1', null);
    $second = $refunds->record($proforma, $payment, $company, $user, '60.00', '2026-08-07', 'Final return', null, null);

    \expect($first->getAmount())->toBe('40.00')->and($second->getAmount())->toBe('60.00')
        ->and($payments->summary($proforma->refresh()))->toMatchArray([
            'amount_paid' => '100.00', 'amount_refunded' => '100.00', 'net_paid' => '0.00',
            'amount_due' => '233.00', 'state' => InvoicePaymentStateEnum::UNPAID->value,
        ])->and($proforma->refresh()->getStatus())->toBe(InvoiceStatusEnum::ISSUED);
    $corrections = InvoiceAdvanceTaxCorrection::query()->where('cause', InvoiceAdvanceTaxCorrectionCauseEnum::REFUND->value)->get();
    \expect($corrections)->toHaveCount(2);
    $documents = Invoice::query()->where('document_type', InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION->value)->orderBy('id')->get();
    \expect($documents)->toHaveCount(2)->and($documents->sum(static fn(Invoice $invoice): float => (float) $invoice->getTotalWithVat()))->toBe(-100.0);
});

\test('refund reversal preserves audit and issues an exact positive correction', function (): void {
    Notification::fake();
    Carbon::setTestNow('2026-08-08 10:00:00');
    [$company, $user, $proforma] = \refundFixture();
    $payments = new InvoicePaymentService();
    $payment = $payments->record($proforma, $company, $user, '100.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $refunds = new InvoicePaymentRefundService();
    $refund = $refunds->record($proforma, $payment, $company, $user, '40.00', '2026-08-06', 'Wrong refund', null, null);

    $refunds->reverse($proforma, $payment, $refund, $company, $user, 'Entry was incorrect');

    $reversed = Typer::assertInstance($refund->fresh(), InvoicePaymentRefund::class);
    \expect($reversed->getReversedAt())->not->toBeNull()->and($reversed->getReversalReason())->toBe('Entry was incorrect')
        ->and($payments->summary($proforma->refresh()))->toMatchArray(['amount_refunded' => '0.00', 'net_paid' => '100.00']);
    $corrections = InvoiceAdvanceTaxCorrection::query()->orderBy('id')->get();
    \expect($corrections)->toHaveCount(2)
        ->and($corrections[1]->getCause())->toBe(InvoiceAdvanceTaxCorrectionCauseEnum::REFUND_REVERSAL);
    $negative = Typer::assertInstance($corrections[0]->correctionDocument()->firstOrFail(), Invoice::class);
    $positive = Typer::assertInstance($corrections[1]->correctionDocument()->firstOrFail(), Invoice::class);
    \expect($positive->getTotalWithoutVat())->toBe(\mb_ltrim($negative->getTotalWithoutVat(), '-'))
        ->and($positive->getTotalVat())->toBe(\mb_ltrim($negative->getTotalVat(), '-'))
        ->and($positive->getTotalWithVat())->toBe('40.00');
});

\test('one cent mixed rate refund is allocated exactly once', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture();
    $payment = (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '1.00',
        '2026-08-05',
        InvoicePaymentSourceEnum::MANUAL,
        null,
        null,
        null,
    );

    $refund = (new InvoicePaymentRefundService())->record(
        $proforma,
        $payment,
        $company,
        $user,
        '0.01',
        '2026-08-06',
        'Cent correction',
        null,
        null,
    );

    $correctionLink = Typer::assertInstance($refund->advanceTaxCorrections()->sole(), InvoiceAdvanceTaxCorrection::class);
    $document = Typer::assertInstance($correctionLink->correctionDocument()->firstOrFail(), Invoice::class);
    \expect($document->getTotalWithVat())->toBe('-0.01')
        ->and($document->advanceTaxLines()->where('gross_amount', '<>', 0)->sole()->getGrossAmount())->toBe('-0.01')
        ->and($refund->advanceTaxCorrections()->count())->toBe(1);
});

\test('refund corrections queue immutable Czech PDF delivery with refund audit details', function (): void {
    Notification::fake();
    Storage::fake('private');
    Carbon::setTestNow('2026-08-08 10:00:00');
    [$company, $user, $proforma] = \refundFixture();
    $payment = (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '100.00',
        '2026-08-05',
        InvoicePaymentSourceEnum::MANUAL,
        null,
        null,
        null,
    );

    $refund = (new InvoicePaymentRefundService())->record(
        $proforma,
        $payment,
        $company,
        $user,
        '40.00',
        '2026-08-06',
        'Vrácení části zálohy',
        'RF-2026-1',
        null,
    );

    $correctionLink = Typer::assertInstance(
        $refund->advanceTaxCorrections()->where('cause', InvoiceAdvanceTaxCorrectionCauseEnum::REFUND->value)->sole(),
        InvoiceAdvanceTaxCorrection::class,
    );
    $correction = Typer::assertInstance($correctionLink->correctionDocument()->firstOrFail(), Invoice::class);
    $delivery = Typer::assertInstance(
        InvoiceEmailDelivery::query()->where('invoice_id', $correction->getKey())->sole(),
        InvoiceEmailDelivery::class,
    );
    $mail = (new InvoiceEmailNotification($delivery->getKey()))->toMail(new AnonymousNotifiable());
    $pdf = $mail->rawAttachments[0]['data'];

    \expect($delivery->getRecipient())->toBe('refund@example.test')
        ->and($delivery->getSubject())->toContain('Opravný daňový doklad')
        ->and($delivery->getBody())->toContain('06. 08. 2026')
        ->and($mail->rawAttachments[0]['name'])->toBe('advance-tax-correction-' . $correction->getNumber() . '.pdf')
        ->and($mail->rawAttachments[0]['options'])->toBe(['mime' => 'application/pdf'])
        ->and($pdf)->toStartWith('%PDF-')
        ->and($refund->getReason())->toBe('Vrácení části zálohy')
        ->and($refund->getReference())->toBe('RF-2026-1');

    $company->update(['legal_name' => 'Changed issuer']);
    $proforma->client()->update(['name' => 'Changed client']);
    \expect((new InvoiceEmailNotification($delivery->getKey()))->toMail(new AnonymousNotifiable())->rawAttachments[0]['data'])->toBe($pdf);

    (new InvoicePaymentRefundService())->reverse($proforma, $payment, $refund, $company, $user, 'Duplicate refund entry');
    $reversalLink = Typer::assertInstance(
        $refund->advanceTaxCorrections()->where('cause', InvoiceAdvanceTaxCorrectionCauseEnum::REFUND_REVERSAL->value)->sole(),
        InvoiceAdvanceTaxCorrection::class,
    );
    $reversal = Typer::assertInstance($reversalLink->correctionDocument()->firstOrFail(), Invoice::class);
    $reversalDelivery = Typer::assertInstance(
        InvoiceEmailDelivery::query()->where('invoice_id', $reversal->getKey())->sole(),
        InvoiceEmailDelivery::class,
    );
    $reversalMail = (new InvoiceEmailNotification($reversalDelivery->getKey()))->toMail(new AnonymousNotifiable());
    \expect($reversalMail->rawAttachments[0]['name'])->toBe('advance-tax-correction-' . $reversal->getNumber() . '.pdf')
        ->and($reversalMail->rawAttachments[0]['data'])->toStartWith('%PDF-');
});

\test('refund guards prevent over refund payment reversal and issued final mutation', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture();
    $payments = new InvoicePaymentService();
    $payment = $payments->record($proforma, $company, $user, '100.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $refunds = new InvoicePaymentRefundService();
    $refunds->record($proforma, $payment, $company, $user, '60.00', '2026-08-06', 'Partial', null, null);

    \expect(fn() => $refunds->record($proforma, $payment, $company, $user, '40.01', '2026-08-07', 'Too much', null, null))
        ->toThrow(ConflictHttpException::class)
        ->and(fn() => $payments->reverse($proforma, $payment, $company, $user, 'Wrong payment'))
        ->toThrow(ConflictHttpException::class);

    InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $proforma->getClientId(), 'created_by' => $user->getKey(),
        'source_proforma_id' => $proforma->getKey(), 'status' => InvoiceStatusEnum::ISSUED->value,
    ]);
    \expect(fn() => $refunds->record($proforma, $payment, $company, $user, '1.00', '2026-08-07', 'Late', null, null))
        ->toThrow(ConflictHttpException::class);
});

\test('non vat refunds update the commercial ledger without vat documents', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture(false);
    $payments = new InvoicePaymentService();
    $payment = $payments->record($proforma, $company, $user, '100.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);

    (new InvoicePaymentRefundService())->record($proforma, $payment, $company, $user, '25.00', '2026-08-06', 'Return', null, null);

    \expect($payments->summary($proforma->refresh()))->toMatchArray(['amount_paid' => '100.00', 'amount_refunded' => '25.00', 'net_paid' => '75.00'])
        ->and(InvoiceAdvanceTaxCorrection::query()->count())->toBe(0);
});

\test('final allocation and vat settlement use the net advance after a refund', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture();
    $payments = new InvoicePaymentService();
    $payment = $payments->record($proforma, $company, $user, '100.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    (new InvoicePaymentRefundService())->record($proforma, $payment, $company, $user, '40.00', '2026-08-06', 'Reduced advance', null, null);

    $final = (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20');
    $issued = (new InvoiceIssueService())->issue($final, $company);

    \expect($issued->getAdvanceAppliedAmount())->toBe('60.00');
    $settlementGross = $issued->vatSettlementLines()->get()->sum(static fn($line): float => (float) $line->getAdvanceGrossAmount());
    \expect($settlementGross)->toBe(60.0);

    $payments->markPaid($issued, $company, $user, '2026-08-15');
    \expect($payments->summary($issued->refresh())['amount_due'])->toBe('0.00')
        ->and($payments->amountDueAtIssue($issued))->toBe('173.00');
});

\test('fully refunded proforma may be cancelled while conversion requires net value', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture(false);
    $payments = new InvoicePaymentService();
    $payment = $payments->record($proforma, $company, $user, '100.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    (new InvoicePaymentRefundService())->record($proforma, $payment, $company, $user, '100.00', '2026-08-06', 'Cancelled order', null, null);

    \expect(fn() => (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20'))
        ->toThrow(ConflictHttpException::class);
    $cancelled = (new InvoiceCancellationService())->cancel($proforma, $company, $user, 'Advance returned');
    \expect($cancelled->getStatus())->toBe(InvoiceStatusEnum::CANCELLED);
});

\test('issuing a final invoice freezes even the unallocated portion of the source ledger', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture();
    $payments = new InvoicePaymentService();
    $first = $payments->markPaid($proforma, $company, $user, '2026-08-05');
    $excess = $payments->record($proforma, $company, $user, '12.00', '2026-08-06', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $final = (new InvoiceProformaService())->convert($proforma, $company, $user, '2026-08-10', '2026-08-10', '2026-08-20');
    (new InvoiceIssueService())->issue($final, $company);

    \expect($first->advanceAllocations()->exists())->toBeTrue()
        ->and($excess->advanceAllocations()->exists())->toBeFalse()
        ->and(fn() => $payments->reverse($proforma, $excess, $company, $user, 'Late reversal'))->toThrow(ConflictHttpException::class)
        ->and($excess->refresh()->getReversedAt())->toBeNull();
});

\test('split refunds exhaust the original tax base and vat for every rate', function (): void {
    Notification::fake();
    [$company, $user, $proforma] = \refundFixture();
    $payment = (new InvoicePaymentService())->record(
        $proforma,
        $company,
        $user,
        '0.06',
        '2026-08-05',
        InvoicePaymentSourceEnum::MANUAL,
        null,
        null,
        null,
    );
    $refunds = new InvoicePaymentRefundService();
    foreach (['0.02', '0.04'] as $amount) {
        $refunds->record($proforma, $payment, $company, $user, $amount, '2026-08-06', 'Return', null, null);
    }

    $this->assertDatabaseCount('invoice_advance_tax_corrections', 2);
    foreach (['21', '12'] as $rate) {
        $lines = InvoiceAdvanceTaxLine::query()->where('company_id', $company->getKey())->where('vat_rate', $rate);
        \expect($lines->count())->toBe(3);
        foreach (['base_amount', 'vat_amount', 'gross_amount'] as $column) {
            \expect(\round((float) $lines->sum($column), 2))->toBe(0.0);
        }
    }
});
