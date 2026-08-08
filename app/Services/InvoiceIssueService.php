<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceIssueService
{
    /**
     * Issue one company-owned draft atomically.
     */
    public function issue(Invoice $invoice, Company $company): Invoice
    {
        return DB::transaction(function () use ($invoice, $company): Invoice {
            $locked = Typer::assertNullableInstance(
                Invoice::query()
                    ->whereKey($invoice->getKey())
                    ->where('company_id', $company->getKey())
                    ->lockForUpdate()
                    ->first(),
                Invoice::class,
            );

            if ($locked === null || $locked->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE || $locked->getStatus() !== InvoiceStatusEnum::DRAFT) {
                throw new ConflictHttpException('Invoice is not an editable draft.');
            }

            $items = $locked->items()->get();
            if ($items->isEmpty() || (float) $locked->getTotalWithVat() <= 0) {
                throw new ConflictHttpException('Invoice must contain a positive item total.');
            }

            $client = Typer::assertInstance($locked->client()->firstOrFail(), Client::class);
            $period = $locked->getIssueDate()->format('Ym');
            $sequence = Typer::assertInstance(
                InvoiceSequence::query()->firstOrCreate(
                    ['company_id' => $company->getKey(), 'period' => $period],
                    ['last_number' => 0],
                ),
                InvoiceSequence::class,
            );
            $sequence = Typer::assertInstance(
                InvoiceSequence::query()->whereKey($sequence->getKey())->lockForUpdate()->firstOrFail(),
                InvoiceSequence::class,
            );
            $next = $sequence->getLastNumber() + 1;

            if ($next > 999) {
                throw new ConflictHttpException('The monthly invoice sequence is exhausted.');
            }

            $number = $locked->getIssueDate()->format('ym') . \mb_str_pad((string) $next, 3, '0', \STR_PAD_LEFT);
            $sequence->update(['last_number' => $next]);
            $locked->update([
                'number' => $number,
                'variable_symbol' => $number,
                'company_snapshot' => $this->companySnapshot($company),
                'client_snapshot' => $this->clientSnapshot($client),
                'bank_snapshot' => ['account' => $company->getBankAccount(), 'bank_code' => $company->getBankCode()],
                'status' => InvoiceStatusEnum::ISSUED->value,
                'issued_at' => Carbon::now(),
            ]);

            return $locked->refresh();
        }, 5);
    }

    /**
     * @return array<string, bool|int|string|null>
     */
    protected function companySnapshot(Company $company): array
    {
        return [
            'legal_name' => $company->getLegalName(), 'display_name' => $company->getDisplayName(),
            'registration_number' => $company->getRegistrationNumber(), 'vat_number' => $company->getVatNumber(),
            'is_vat_payer' => $company->isVatPayer(), 'street' => $company->getStreet(), 'city' => $company->getCity(),
            'postal_code' => $company->getPostalCode(), 'country_code' => $company->getCountryCode(),
            'email' => $company->getEmail(), 'phone' => $company->getPhone(), 'default_due_days' => $company->getDefaultDueDays(),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    protected function clientSnapshot(Client $client): array
    {
        return [
            'name' => $client->getName(), 'registration_number' => $client->getRegistrationNumber(),
            'vat_number' => $client->getVatNumber(), 'street' => $client->getStreet(), 'city' => $client->getCity(),
            'postal_code' => $client->getPostalCode(), 'country_code' => $client->getCountryCode(),
            'email' => $client->getEmail(), 'phone' => $client->getPhone(),
        ];
    }
}
