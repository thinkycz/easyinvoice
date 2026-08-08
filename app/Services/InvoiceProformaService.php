<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceProformaService
{
    /**
     * Persist a new authoritative proforma draft.
     *
     * @param list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}> $items
     */
    public function create(
        Company $company,
        User $creator,
        Client $client,
        Project|null $project,
        string $issueDate,
        string $dueDate,
        string|null $notes,
        array $items,
    ): Invoice {
        return DB::transaction(function () use ($company, $creator, $client, $project, $issueDate, $dueDate, $notes, $items): Invoice {
            $calculation = (new InvoiceCalculatorService())->calculate($items, $company->isVatPayer());
            $proforma = Invoice::query()->create([
                'company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'project_id' => $project?->getKey(),
                'created_by' => $creator->getKey(), 'issue_date' => Carbon::parse($issueDate)->toDateString(),
                'tax_date' => null, 'due_date' => Carbon::parse($dueDate)->toDateString(), 'currency' => 'CZK',
                'notes' => $notes, 'total_without_vat' => $calculation['totals']['without_vat'],
                'total_vat' => $calculation['totals']['vat'], 'total_with_vat' => $calculation['totals']['with_vat'],
                'status' => InvoiceStatusEnum::DRAFT->value, 'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
            ]);
            $proforma->items()->createMany($calculation['items']);

            return $proforma;
        });
    }

    /**
     * Replace the editable contents of one proforma draft.
     *
     * @param list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}> $items
     */
    public function update(
        Invoice $proforma,
        Company $company,
        Client $client,
        Project|null $project,
        string $issueDate,
        string $dueDate,
        string|null $notes,
        array $items,
    ): Invoice {
        return DB::transaction(function () use ($proforma, $company, $client, $project, $issueDate, $dueDate, $notes, $items): Invoice {
            $locked = $this->lockEditable($proforma, $company);
            $calculation = (new InvoiceCalculatorService())->calculate($items, $company->isVatPayer());
            $locked->update([
                'client_id' => $client->getKey(), 'project_id' => $project?->getKey(),
                'issue_date' => Carbon::parse($issueDate)->toDateString(), 'tax_date' => null,
                'due_date' => Carbon::parse($dueDate)->toDateString(), 'notes' => $notes,
                'total_without_vat' => $calculation['totals']['without_vat'],
                'total_vat' => $calculation['totals']['vat'], 'total_with_vat' => $calculation['totals']['with_vat'],
            ]);
            $locked->items()->delete();
            $locked->items()->createMany($calculation['items']);

            return $locked;
        });
    }

    /**
     * Issue one company-owned proforma.
     */
    public function issue(Invoice $proforma, Company $company): Invoice
    {
        return (new InvoiceIssueService())->issue($proforma, $company);
    }

    /**
     * Delete one editable company-owned proforma.
     */
    public function delete(Invoice $proforma, Company $company): void
    {
        DB::transaction(function () use ($proforma, $company): void {
            $locked = $this->lockEditable($proforma, $company);
            $locked->items()->delete();
            $locked->delete();
        });
    }

    /**
     * Assert that a company-owned proforma may currently be converted.
     */
    public function assertConvertible(Invoice $proforma, Company $company): void
    {
        $current = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($proforma->getKey())->firstOrFail(),
            Invoice::class,
        );
        if ($current->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA ||
            !\in_array($current->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only an active issued proforma may be converted.');
        }
        if ($current->finalInvoices()->exists()) {
            throw new ConflictHttpException('Proforma already has a final invoice.');
        }
        if (!$this->hasPositiveNetPayment($current)) {
            throw new ConflictHttpException('Proforma requires an active payment before conversion.');
        }
    }

    /**
     * Convert a paid or partially paid proforma into one editable final draft.
     */
    public function convert(
        Invoice $proforma,
        Company $company,
        User $creator,
        string $issueDate,
        string $taxDate,
        string $dueDate,
    ): Invoice {
        return DB::transaction(function () use ($proforma, $company, $creator, $issueDate, $taxDate, $dueDate): Invoice {
            $locked = Typer::assertInstance(
                Invoice::query()->where('company_id', $company->getKey())->whereKey($proforma->getKey())->lockForUpdate()->firstOrFail(),
                Invoice::class,
            );
            if ($locked->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA ||
                !\in_array($locked->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
                throw new ConflictHttpException('Only an active issued proforma may be converted.');
            }
            if ($locked->finalInvoices()->exists()) { throw new ConflictHttpException('Proforma already has a final invoice.'); }
            if (!$this->hasPositiveNetPayment($locked)) {
                throw new ConflictHttpException('Proforma requires an active payment before conversion.');
            }
            $final = Invoice::query()->create([
                'company_id' => $company->getKey(), 'client_id' => $locked->getClientId(),
                'project_id' => $locked->getProjectId(), 'created_by' => $creator->getKey(),
                'issue_date' => Carbon::parse($issueDate)->toDateString(), 'tax_date' => Carbon::parse($taxDate)->toDateString(),
                'due_date' => Carbon::parse($dueDate)->toDateString(), 'currency' => 'CZK', 'notes' => $locked->getNotes(),
                'total_without_vat' => $locked->getTotalWithoutVat(), 'total_vat' => $locked->getTotalVat(),
                'total_with_vat' => $locked->getTotalWithVat(), 'advance_applied_amount' => '0.00',
                'status' => InvoiceStatusEnum::DRAFT->value, 'document_type' => InvoiceDocumentTypeEnum::INVOICE->value,
                'source_proforma_id' => $locked->getKey(),
            ]);
            foreach ($locked->items()->get() as $item) {
                $final->items()->create([
                    'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
                    'unit_price_without_vat' => $item->getUnitPriceWithoutVat(), 'vat_rate_snapshot' => $item->getVatRateSnapshot(),
                    'total_without_vat' => $item->getTotalWithoutVat(), 'total_vat' => $item->getTotalVat(),
                    'total_with_vat' => $item->getTotalWithVat(), 'order_index' => $item->getOrderIndex(),
                ]);
            }

            return Typer::assertInstance($final->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Lock one editable company-owned proforma.
     */
    protected function lockEditable(Invoice $proforma, Company $company): Invoice
    {
        $locked = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($proforma->getKey())->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
        if ($locked->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA || $locked->getStatus() !== InvoiceStatusEnum::DRAFT) {
            throw new ConflictHttpException('Only draft proformas may be edited.');
        }

        return $locked;
    }

    /**
     * Determine whether active payments retain a positive value after refunds.
     */
    protected function hasPositiveNetPayment(Invoice $proforma): bool
    {
        $refunds = new InvoicePaymentRefundService();
        foreach ($proforma->payments()->whereNull('reversed_at')->get() as $payment) {
            if ($refunds->netAmount($payment) !== '0.00') { return true; }
        }

        return false;
    }
}
