<?php

declare(strict_types=1);

use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\User;
use App\Services\InvoicePaymentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

\test('multiple payments derive partial settled and overpaid balances in cents', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $service = new InvoicePaymentService();

    $service->record($invoice, $company, $user, '40.10', '2026-08-10', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    \expect($service->summary($invoice->refresh()))->toMatchArray([
        'amount_paid' => '40.10', 'amount_due' => '59.90', 'overpaid_amount' => '0.00',
        'state' => InvoicePaymentStateEnum::PARTIAL->value,
    ])->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::ISSUED);

    $service->record($invoice, $company, $user, '59.90', '2026-08-12', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    \expect($service->summary($invoice->refresh()))->toMatchArray([
        'amount_paid' => '100.00', 'amount_due' => '0.00', 'overpaid_amount' => '0.00',
        'state' => InvoicePaymentStateEnum::SETTLED->value,
    ])->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::PAID)
        ->and($invoice->refresh()->getPaidAt()?->toDateString())->toBe('2026-08-12');

    $service->record($invoice, $company, $user, '0.01', '2026-08-13', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    \expect($service->summary($invoice->refresh()))->toMatchArray([
        'amount_paid' => '100.01', 'amount_due' => '0.00', 'overpaid_amount' => '0.01',
        'state' => InvoicePaymentStateEnum::OVERPAID->value,
    ]);
});

\test('backdated payments deterministically recompute the settlement date', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $service = new InvoicePaymentService();

    $service->record($invoice, $company, $user, '40.00', '2026-08-12', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $service->record($invoice, $company, $user, '60.00', '2026-08-15', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    \expect($invoice->refresh()->getPaidAt()?->toDateString())->toBe('2026-08-15');

    $service->record($invoice, $company, $user, '60.00', '2026-08-10', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    \expect($invoice->refresh()->getPaidAt()?->toDateString())->toBe('2026-08-12');
});

\test('reversal retains audit data and recomputes lifecycle without deleting payment', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $service = new InvoicePaymentService();
    $first = $service->record($invoice, $company, $user, '40.00', '2026-08-10', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $second = $service->record($invoice, $company, $user, '60.00', '2026-08-11', InvoicePaymentSourceEnum::MANUAL, null, null, null);

    $service->reverse($invoice, $second, $company, $user, 'Duplicate bank entry');

    $reversed = Typer::assertInstance($second->fresh(), InvoicePayment::class);
    \expect($reversed->getReversedAt())->not->toBeNull()
        ->and($reversed->getReversedByUserId())->toBe($user->getKey())
        ->and($reversed->getReversalReason())->toBe('Duplicate bank entry')
        ->and(InvoicePayment::query()->count())->toBe(2)
        ->and($service->summary($invoice->refresh())['state'])->toBe(InvoicePaymentStateEnum::PARTIAL->value)
        ->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::ISSUED)
        ->and($invoice->refresh()->getPaidAt())->toBeNull()
        ->and($first->fresh())->toBeInstanceOf(InvoicePayment::class);

    \expect(fn() => $service->reverse($invoice, $reversed, $company, $user, 'Again'))
        ->toThrow(ConflictHttpException::class);
});

\test('mark paid records only the outstanding balance and safe undo requires a sole shortcut payment', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::ISSUED->value, 'total_with_vat' => '100.00', 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);
    $service = new InvoicePaymentService();

    $payment = $service->markPaid($invoice, $company, $user, '2026-08-20');
    \expect($payment->getAmount())->toBe('100.00')
        ->and($payment->getSource())->toBe(InvoicePaymentSourceEnum::MARK_PAID);

    $service->undoMarkPaid($invoice, $company, $user);
    \expect($payment->fresh()?->getReversedAt())->not->toBeNull()
        ->and($invoice->refresh()->getStatus())->toBe(InvoiceStatusEnum::ISSUED);

    $service->record($invoice, $company, $user, '25.00', '2026-08-21', InvoicePaymentSourceEnum::MANUAL, null, null, null);
    $service->markPaid($invoice, $company, $user, '2026-08-22');
    \expect(fn() => $service->undoMarkPaid($invoice, $company, $user))->toThrow(ConflictHttpException::class);
});

\test('drafts and already settled mark paid attempts are rejected', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'status' => InvoiceStatusEnum::DRAFT->value, 'total_with_vat' => '100.00',
    ]), Invoice::class);
    $service = new InvoicePaymentService();

    \expect(fn() => $service->record($invoice, $company, $user, '10.00', '2026-08-10', InvoicePaymentSourceEnum::MANUAL, null, null, null))
        ->toThrow(ConflictHttpException::class);

    $invoice->update(['status' => InvoiceStatusEnum::ISSUED->value, 'issued_at' => '2026-08-01 10:00:00']);
    $service->markPaid($invoice, $company, $user, '2026-08-20');
    \expect(fn() => $service->markPaid($invoice, $company, $user, '2026-08-21'))
        ->toThrow(ConflictHttpException::class);
});
