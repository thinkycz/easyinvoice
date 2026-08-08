<?php

declare(strict_types=1);

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoicePaymentSourceEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceCancellationService;
use App\Services\InvoicePaymentService;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\InvoiceEmailDeliveryFactory;
use Database\Factories\InvoiceFactory;
use Database\Factories\UserFactory;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

/**
 * Create an eligible issued standard invoice.
 *
 * @return array{0:Company,1:User,2:Invoice}
 */
function cancellationFixture(): array
{
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);
    $invoice = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'created_by' => $user->getKey(),
        'number' => '2608001', 'status' => InvoiceStatusEnum::ISSUED->value,
        'total_with_vat' => '121.00', 'issued_at' => '2026-08-01 10:00:00',
    ]), Invoice::class);

    return [$company, $user, $invoice];
}

\test('eligible invoice cancellation preserves its number and audit fields', function (): void {
    [$company, $user, $invoice] = \cancellationFixture();

    $cancelled = (new InvoiceCancellationService())->cancel($invoice, $company, $user, 'Created for the wrong client');

    \expect($cancelled->getStatus())->toBe(InvoiceStatusEnum::CANCELLED)
        ->and($cancelled->getNumber())->toBe('2608001')
        ->and($cancelled->getCancelledAt())->not->toBeNull()
        ->and($cancelled->getCancelledByUserId())->toBe($user->getKey())
        ->and($cancelled->getCancellationReason())->toBe('Created for the wrong client');
});

\test('payments and accepted email deliveries prevent internal cancellation', function (): void {
    [$company, $user, $withPayment] = \cancellationFixture();
    (new InvoicePaymentService())->record($withPayment, $company, $user, '10.00', '2026-08-05', InvoicePaymentSourceEnum::MANUAL, null, null, null);

    \expect(fn() => (new InvoiceCancellationService())->cancel($withPayment, $company, $user, 'Wrong'))->toThrow(ConflictHttpException::class);

    [$emailCompany, $emailUser, $withEmail] = \cancellationFixture();
    InvoiceEmailDeliveryFactory::new()->createOne([
        'company_id' => $emailCompany->getKey(), 'invoice_id' => $withEmail->getKey(),
        'sent_by_user_id' => $emailUser->getKey(), 'status' => InvoiceEmailStatusEnum::SENT->value,
    ]);

    \expect(fn() => (new InvoiceCancellationService())->cancel($withEmail, $emailCompany, $emailUser, 'Wrong'))->toThrow(ConflictHttpException::class);
});

\test('credit notes and invoices with corrective documents cannot be cancelled internally', function (): void {
    [$company, $user, $invoice] = \cancellationFixture();
    $credit = Typer::assertInstance(InvoiceFactory::new()->createOne([
        'company_id' => $company->getKey(), 'client_id' => $invoice->getClientId(), 'created_by' => $user->getKey(),
        'document_type' => InvoiceDocumentTypeEnum::CREDIT_NOTE->value, 'corrected_invoice_id' => $invoice->getKey(),
        'status' => InvoiceStatusEnum::DRAFT->value, 'due_date' => null,
    ]), Invoice::class);

    \expect(fn() => (new InvoiceCancellationService())->cancel($invoice, $company, $user, 'Wrong'))->toThrow(ConflictHttpException::class)
        ->and(fn() => (new InvoiceCancellationService())->cancel($credit, $company, $user, 'Wrong'))->toThrow(ConflictHttpException::class);
});
