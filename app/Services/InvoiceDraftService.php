<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class InvoiceDraftService
{
    /**
     * Recheck the document after locking so a concurrent issue always protects its lines.
     */
    public function delete(Invoice $invoice, Company $company, InvoiceDocumentTypeEnum $type): void
    {
        DB::transaction(static function () use ($invoice, $company, $type): void {
            $locked = Invoice::query()->where('company_id', $company->getKey())->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            if ($type !== $locked->getDocumentType() || $locked->getStatus() !== InvoiceStatusEnum::DRAFT) {
                throw new ConflictHttpException('Only drafts may be deleted.');
            }
            $locked->items()->delete();
            $locked->delete();
        });
    }

    /**
     * Duplicate a commercial document without carrying over payments, references or numbering.
     */
    public function copy(Invoice $source, Company $company, User $user, Carbon $date): Invoice
    {
        if ($source->getCompanyId() !== $company->getKey()) { throw new ConflictHttpException(); }

        return DB::transaction(function () use ($source, $company, $user, $date): Invoice {
            $client = Client::query()->where('company_id', $company->getKey())->whereKey($source->getClientId())->whereNull('archived_at')->firstOrFail();
            $today = $date->toDateString();
            $items = $source->items()->orderBy('order_index')->get()->map(static fn(InvoiceItem $item): array => [
                'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
                'unit_price_without_vat' => $item->getUnitPriceWithoutVat(), 'vat_rate' => $company->isVatPayer() ? $item->getVatRateSnapshot() : '0.00',
            ])->values()->all();
            $copy = $this->create(
                $company,
                $user,
                $client,
                null,
                $today,
                $today,
                $date->copy()->addDays($client->getPaymentDueDays() ?? $company->getDefaultDueDays())->toDateString(),
                $source->getNotes(),
                \array_values($items),
            );

            if ($source->getCurrency() !== 'CZK') {
                $copy->forceFill(['currency' => $source->getCurrency(), 'exchange_rate' => $source->getExchangeRate(), 'rate_source' => $source->getRateSource(), 'rate_date' => $source->getRateDate()])->save();
            }

            return $copy;
        });
    }

    /**
     * Persist a new authoritative invoice draft.
     *
     * @param list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}> $items
     */
    public function create(
        Company $company,
        User $creator,
        Client $client,
        Project|null $project,
        string $issueDate,
        string $taxDate,
        string $dueDate,
        string|null $notes,
        array $items,
    ): Invoice {
        return DB::transaction(function () use ($company, $creator, $client, $project, $issueDate, $taxDate, $dueDate, $notes, $items): Invoice {
            $calculation = (new InvoiceCalculatorService())->calculate($items, $company->isVatPayer());
            $invoice = Invoice::query()->create([
                'company_id' => $company->getKey(),
                'client_id' => $client->getKey(),
                'project_id' => $project?->getKey(),
                'issue_date' => Carbon::parse($issueDate)->toDateString(),
                'tax_date' => Carbon::parse($taxDate)->toDateString(),
                'due_date' => Carbon::parse($dueDate)->toDateString(),
                'currency' => 'CZK',
                'notes' => $notes,
                'total_without_vat' => $calculation['totals']['without_vat'],
                'total_vat' => $calculation['totals']['vat'],
                'total_with_vat' => $calculation['totals']['with_vat'],
                'status' => InvoiceStatusEnum::DRAFT->value,
                'document_type' => InvoiceDocumentTypeEnum::INVOICE->value,
                'created_by' => $creator->getKey(),
            ]);
            $invoice->items()->createMany($calculation['items']);

            return $invoice;
        });
    }

    /**
     * Replace the editable contents of an authoritative invoice draft.
     *
     * @param list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}> $items
     */
    public function update(
        Invoice $invoice,
        Company $company,
        Client $client,
        Project|null $project,
        string $issueDate,
        string $taxDate,
        string $dueDate,
        string|null $notes,
        array $items,
    ): Invoice {
        return DB::transaction(function () use ($invoice, $company, $client, $project, $issueDate, $taxDate, $dueDate, $notes, $items): Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->where('company_id', $company->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE || $locked->getStatus() !== InvoiceStatusEnum::DRAFT) {
                throw new ConflictHttpException('Only draft invoices may be edited.');
            }
            if ($locked->getSourceProformaId() !== null && $locked->getClientId() !== $client->getKey()) {
                throw new ConflictHttpException('A converted final invoice must retain its proforma client.');
            }

            $calculation = (new InvoiceCalculatorService())->calculate($items, $company->isVatPayer());
            $locked->update([
                'client_id' => $client->getKey(),
                'project_id' => $project?->getKey(),
                'issue_date' => Carbon::parse($issueDate)->toDateString(),
                'tax_date' => Carbon::parse($taxDate)->toDateString(),
                'due_date' => Carbon::parse($dueDate)->toDateString(),
                'notes' => $notes,
                'total_without_vat' => $calculation['totals']['without_vat'],
                'total_vat' => $calculation['totals']['vat'],
                'total_with_vat' => $calculation['totals']['with_vat'],
            ]);
            $locked->items()->delete();
            $locked->items()->createMany($calculation['items']);

            return $locked;
        });
    }
}
