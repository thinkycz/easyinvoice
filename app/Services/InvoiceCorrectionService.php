<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceSequence;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceCorrectionService
{
    /**
     * Persist a corrective-document draft linked to one issued standard invoice.
     *
     * @param list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string}> $items
     */
    public function create(
        Invoice $original,
        Company $company,
        User $creator,
        string $issueDate,
        string $correctionDate,
        string $reason,
        array $items,
    ): Invoice {
        return DB::transaction(function () use ($original, $company, $creator, $issueDate, $correctionDate, $reason, $items): Invoice {
            $lockedOriginal = $this->lockOriginal($original, $company);
            $calculation = $this->calculate($lockedOriginal, $items);
            $credit = Invoice::query()->create([
                'company_id' => $company->getKey(),
                'client_id' => $lockedOriginal->getClientId(),
                'project_id' => $lockedOriginal->getProjectId(),
                'created_by' => $creator->getKey(),
                'issue_date' => Carbon::parse($issueDate)->toDateString(),
                'tax_date' => Carbon::parse($correctionDate)->toDateString(),
                'due_date' => null,
                'currency' => 'CZK',
                'notes' => null,
                'total_without_vat' => $calculation['totals']['without_vat'],
                'total_vat' => $calculation['totals']['vat'],
                'total_with_vat' => $calculation['totals']['with_vat'],
                'status' => InvoiceStatusEnum::DRAFT->value,
                'document_type' => InvoiceDocumentTypeEnum::CREDIT_NOTE->value,
                'corrected_invoice_id' => $lockedOriginal->getKey(),
                'correction_reason' => $reason,
                'correction_date' => Carbon::parse($correctionDate)->toDateString(),
            ]);
            $credit->items()->createMany($calculation['items']);

            return $credit;
        });
    }

    /**
     * Replace an editable corrective-document draft.
     *
     * @param list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string}> $items
     */
    public function update(
        Invoice $credit,
        Company $company,
        string $issueDate,
        string $correctionDate,
        string $reason,
        array $items,
    ): Invoice {
        return DB::transaction(function () use ($credit, $company, $issueDate, $correctionDate, $reason, $items): Invoice {
            $lockedCredit = Typer::assertInstance(
                Invoice::query()->where('company_id', $company->getKey())->whereKey($credit->getKey())->lockForUpdate()->firstOrFail(),
                Invoice::class,
            );
            $this->assertEditableCredit($lockedCredit);
            $original = Typer::assertInstance($lockedCredit->correctedInvoice()->lockForUpdate()->firstOrFail(), Invoice::class);
            $calculation = $this->calculate($original, $items);
            $lockedCredit->update([
                'issue_date' => Carbon::parse($issueDate)->toDateString(),
                'tax_date' => Carbon::parse($correctionDate)->toDateString(),
                'correction_date' => Carbon::parse($correctionDate)->toDateString(),
                'correction_reason' => $reason,
                'total_without_vat' => $calculation['totals']['without_vat'],
                'total_vat' => $calculation['totals']['vat'],
                'total_with_vat' => $calculation['totals']['with_vat'],
            ]);
            $lockedCredit->items()->delete();
            $lockedCredit->items()->createMany($calculation['items']);

            return $lockedCredit;
        });
    }

    /**
     * Issue one corrective document after revalidating remaining original-line values.
     */
    public function issue(Invoice $credit, Company $company): Invoice
    {
        return DB::transaction(function () use ($credit, $company): Invoice {
            $candidate = Typer::assertInstance(
                Invoice::query()->where('company_id', $company->getKey())->whereKey($credit->getKey())->firstOrFail(),
                Invoice::class,
            );
            $correctedInvoiceId = $candidate->getCorrectedInvoiceId();
            if ($correctedInvoiceId === null) { throw new ConflictHttpException('Credit note has no original invoice.'); }
            $original = Typer::assertInstance(
                Invoice::query()->where('company_id', $company->getKey())->whereKey($correctedInvoiceId)->lockForUpdate()->firstOrFail(),
                Invoice::class,
            );
            $lockedCredit = Typer::assertInstance(
                Invoice::query()->where('company_id', $company->getKey())->whereKey($credit->getKey())->lockForUpdate()->firstOrFail(),
                Invoice::class,
            );
            $this->assertOriginalCorrectable($original);
            $this->assertEditableCredit($lockedCredit);
            $this->assertRemainingLineValues($original, $lockedCredit);
            if ($lockedCredit->items()->count() === 0 || $this->toCents($lockedCredit->getTotalWithVat()) >= 0) {
                throw new ConflictHttpException('Credit note must contain a negative correction total.');
            }

            $sequence = Typer::assertInstance(
                InvoiceSequence::query()->firstOrCreate(
                    ['company_id' => $company->getKey(), 'period' => $lockedCredit->getIssueDate()->format('Ym')],
                    ['last_number' => 0],
                ),
                InvoiceSequence::class,
            );
            $sequence = Typer::assertInstance(InvoiceSequence::query()->whereKey($sequence->getKey())->lockForUpdate()->firstOrFail(), InvoiceSequence::class);
            $next = $sequence->getLastNumber() + 1;
            if ($next > 999) { throw new ConflictHttpException('The monthly invoice sequence is exhausted.'); }
            $number = $lockedCredit->getIssueDate()->format('ym') . \mb_str_pad((string) $next, 3, '0', \STR_PAD_LEFT);
            $sequence->update(['last_number' => $next]);
            $lockedCredit->update([
                'number' => $number,
                'variable_symbol' => $number,
                'company_snapshot' => $original->getCompanySnapshot(),
                'client_snapshot' => $original->getClientSnapshot(),
                'bank_snapshot' => $original->getBankSnapshot(),
                'status' => InvoiceStatusEnum::ISSUED->value,
                'issued_at' => Carbon::now(),
            ]);
            Resolver::resolve(InvoicePaymentService::class)->recalculate($original);

            return Typer::assertInstance($lockedCredit->refresh(), Invoice::class);
        }, 5);
    }

    /**
     * Build a correction using original-line VAT snapshots.
     *
     * @param list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string}> $items
     *
     * @return array{items:list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate_snapshot:string,total_without_vat:string,total_vat:string,total_with_vat:string,order_index:int}>,totals:array{without_vat:string,vat:string,with_vat:string}}
     */
    protected function calculate(Invoice $original, array $items): array
    {
        $calculatorItems = [];
        $seen = [];
        foreach ($items as $item) {
            if (\in_array($item['corrected_invoice_item_id'], $seen, true)) {
                throw new ConflictHttpException('Each original item may appear only once per credit note.');
            }
            $seen[] = $item['corrected_invoice_item_id'];
            $originalItem = Typer::assertInstance(
                $original->items()->whereKey($item['corrected_invoice_item_id'])->firstOrFail(),
                InvoiceItem::class,
            );
            $calculatorItems[] = [...$item, 'vat_rate' => $originalItem->getVatRateSnapshot()];
        }
        $snapshot = Typer::assertArray($original->getCompanySnapshot());

        return (new InvoiceCreditNoteCalculatorService())->calculate($calculatorItems, Typer::assertBool($snapshot['is_vat_payer'] ?? false));
    }

    /**
     * Lock and validate a correctable original invoice.
     */
    protected function lockOriginal(Invoice $invoice, Company $company): Invoice
    {
        $original = Typer::assertInstance(
            Invoice::query()->where('company_id', $company->getKey())->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail(),
            Invoice::class,
        );
        $this->assertOriginalCorrectable($original);

        return $original;
    }

    /**
     * Reject nested, cancelled, or unissued originals.
     */
    protected function assertOriginalCorrectable(Invoice $invoice): void
    {
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE ||
            !\in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only active issued invoices may be corrected.');
        }
    }

    /**
     * Reject non-credit or immutable corrective documents.
     */
    protected function assertEditableCredit(Invoice $invoice): void
    {
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::CREDIT_NOTE || $invoice->getStatus() !== InvoiceStatusEnum::DRAFT) {
            throw new ConflictHttpException('Credit note is not an editable draft.');
        }
    }

    /**
     * Ensure issued corrections cannot cumulatively exceed any original item.
     */
    protected function assertRemainingLineValues(Invoice $original, Invoice $credit): void
    {
        foreach ($credit->items()->get() as $creditItem) {
            $originalItemId = $creditItem->getCorrectedInvoiceItemId();
            if ($originalItemId === null) { throw new ConflictHttpException('Credit item has no original item.'); }
            $originalItem = Typer::assertInstance($original->items()->whereKey($originalItemId)->firstOrFail(), InvoiceItem::class);
            $issuedItems = InvoiceItem::query()
                ->where('corrected_invoice_item_id', $originalItemId)
                ->whereHas('invoice', static function ($query) use ($original, $credit): void {
                    $query->where('company_id', $original->getCompanyId())
                        ->where('corrected_invoice_id', $original->getKey())
                        ->where('document_type', InvoiceDocumentTypeEnum::CREDIT_NOTE->value)
                        ->where('status', InvoiceStatusEnum::ISSUED->value)
                        ->whereKeyNot($credit->getKey());
                })->get();
            $creditedNet = 0;
            $creditedVat = 0;
            $creditedGross = 0;
            foreach ($issuedItems as $issuedItem) {
                $creditedNet += \abs($this->toCents($issuedItem->getTotalWithoutVat()));
                $creditedVat += \abs($this->toCents($issuedItem->getTotalVat()));
                $creditedGross += \abs($this->toCents($issuedItem->getTotalWithVat()));
            }
            if ($creditedNet + \abs($this->toCents($creditItem->getTotalWithoutVat())) > \abs($this->toCents($originalItem->getTotalWithoutVat())) ||
                $creditedVat + \abs($this->toCents($creditItem->getTotalVat())) > \abs($this->toCents($originalItem->getTotalVat())) ||
                $creditedGross + \abs($this->toCents($creditItem->getTotalWithVat())) > \abs($this->toCents($originalItem->getTotalWithVat()))) {
                throw new ConflictHttpException('Credit amount exceeds the remaining original item value.');
            }
        }
    }

    /**
     * Convert a signed currency decimal to integer cents.
     */
    protected function toCents(string $amount): int
    {
        if (\preg_match('/^-?\\d+(?:\\.\\d{1,2})?$/', $amount) !== 1) { throw new InvalidArgumentException('Invalid currency amount.'); }
        $negative = \str_starts_with($amount, '-');
        [$whole, $fraction] = \array_pad(\explode('.', \mb_ltrim($amount, '-'), 2), 2, '');
        $cents = ((int) $whole * 100) + (int) \mb_str_pad($fraction, 2, '0');

        return $negative ? -$cents : $cents;
    }
}
