<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FilesystemDiskEnum;
use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\InvoiceAdvanceTaxCorrection;
use App\Models\InvoiceAdvanceTaxDocument;
use App\Models\InvoiceAdvanceTaxLine;
use App\Models\InvoiceItem;
use App\Models\InvoiceVatSettlementLine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Carbon;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class InvoicePdfService
{
    /**
     * Generate or return the immutable private PDF path.
     */
    public function generate(Invoice $invoice): string
    {
        $disk = Typer::assertInstance(
            Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value),
            FilesystemAdapter::class,
        );
        $existing = $invoice->getPdfPath();

        if ($existing !== null && $disk->exists($existing)) {
            return $existing;
        }

        if (!\in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only issued invoices have a PDF.');
        }

        $tempDir = Resolver::resolveApp()->storagePath('framework/cache/mpdf');
        Resolver::resolveFilesystem()->ensureDirectoryExists($tempDir);
        $items = $invoice->items()->get()->map(static fn(InvoiceItem $item): array => [
            'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
            'unit_price' => $item->getUnitPriceWithoutVat(), 'vat_rate' => $item->getVatRateSnapshot(),
            'net' => $item->getTotalWithoutVat(), 'vat' => $item->getTotalVat(), 'gross' => $item->getTotalWithVat(),
        ])->all();
        $advanceTaxCorrection = InvoiceAdvanceTaxCorrection::query()->where('company_id', $invoice->getCompanyId())
            ->where('correction_document_id', $invoice->getKey())->first();
        $advanceTaxLink = $advanceTaxCorrection === null
            ? InvoiceAdvanceTaxDocument::query()->where('company_id', $invoice->getCompanyId())
                ->where(static function (Builder $query) use ($invoice): void {
                    $query->where('tax_document_id', $invoice->getKey())->orWhere('correction_document_id', $invoice->getKey());
                })->first()
            : $advanceTaxCorrection->advanceTaxDocument()->first();
        $advanceTaxProforma = $advanceTaxLink === null ? null : $advanceTaxLink->proforma()->firstOrFail();
        $advanceTaxOriginal = $advanceTaxCorrection === null
            ? ($advanceTaxLink === null ? null : $advanceTaxLink->taxDocument()->firstOrFail())
            : $advanceTaxCorrection->correctsDocument()->firstOrFail();
        $html = Resolver::resolveViewFactory()->make('pdf.invoice', [
            'invoice' => $invoice,
            'items' => $items,
            'company' => $invoice->getCompanySnapshot(),
            'client' => $invoice->getClientSnapshot(),
            'bank' => $invoice->getBankSnapshot(),
            'original' => $invoice->getCorrectedInvoiceId() === null ? null : $invoice->correctedInvoice()->firstOrFail(),
            'sourceProforma' => $invoice->getSourceProformaId() === null ? null : $invoice->sourceProforma()->firstOrFail(),
            'advanceTaxProforma' => $advanceTaxProforma,
            'advanceTaxOriginal' => $advanceTaxOriginal,
            'advanceTaxCorrection' => $advanceTaxCorrection,
            'advanceTaxRefund' => $advanceTaxCorrection?->invoicePaymentRefund()->first(),
            'advanceTaxLines' => $invoice->advanceTaxLines()->get()->map(static fn(InvoiceAdvanceTaxLine $line): array => [
                'vat_rate' => $line->getVatRate(), 'base' => $line->getBaseAmount(),
                'vat' => $line->getVatAmount(), 'gross' => $line->getGrossAmount(),
            ])->all(),
            'vatSettlementLines' => $invoice->vatSettlementLines()->get()->map(static fn(InvoiceVatSettlementLine $line): array => [
                'vat_rate' => $line->getVatRate(), 'supply_base' => $line->getSupplyBaseAmount(),
                'supply_vat' => $line->getSupplyVatAmount(), 'advance_base' => $line->getAdvanceBaseAmount(),
                'advance_vat' => $line->getAdvanceVatAmount(), 'difference_base' => $line->getDifferenceBaseAmount(),
                'difference_vat' => $line->getDifferenceVatAmount(), 'difference_gross' => $line->getDifferenceGrossAmount(),
            ])->all(),
            'settlement' => \in_array($invoice->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true)
                ? Resolver::resolve(InvoicePaymentService::class)->summary($invoice)
                : null,
        ])->render();
        $mpdf = new Mpdf(['tempDir' => $tempDir, 'format' => 'A4', 'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 14, 'margin_bottom' => 14]);
        $mpdf->WriteHTML($html);
        $prefix = match ($invoice->getDocumentType()) {
            InvoiceDocumentTypeEnum::CREDIT_NOTE => 'credit-note-',
            InvoiceDocumentTypeEnum::PROFORMA => 'proforma-',
            InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT => 'advance-tax-document-',
            InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION => 'advance-tax-correction-',
            InvoiceDocumentTypeEnum::INVOICE => 'invoice-',
        };
        $path = 'invoices/' . $invoice->getCompanyId() . '/' . $invoice->getIssueDate()->format('Y/m') . '/' . $prefix . $invoice->getNumber() . '.pdf';
        $disk->put($path, Typer::assertString($mpdf->Output('', Destination::STRING_RETURN)));
        $invoice->update(['pdf_path' => $path, 'pdf_generated_at' => Carbon::now()]);

        return $path;
    }

    /**
     * Read a generated private PDF.
     */
    public function contents(Invoice $invoice): string
    {
        return Typer::assertString(
            Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value)->get($this->generate($invoice)),
        );
    }
}
