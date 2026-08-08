<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FilesystemDiskEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\InvoiceItem;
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
        if (!\in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only issued invoices have a PDF.');
        }

        $disk = Typer::assertInstance(
            Resolver::resolveFilesystemManager()->disk(FilesystemDiskEnum::Private->value),
            FilesystemAdapter::class,
        );
        $existing = $invoice->getPdfPath();

        if ($existing !== null && $disk->exists($existing)) {
            return $existing;
        }

        $tempDir = Resolver::resolveApp()->storagePath('framework/cache/mpdf');
        Resolver::resolveFilesystem()->ensureDirectoryExists($tempDir);
        $items = $invoice->items()->get()->map(static fn(InvoiceItem $item): array => [
            'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
            'unit_price' => $item->getUnitPriceWithoutVat(), 'vat_rate' => $item->getVatRateSnapshot(),
            'net' => $item->getTotalWithoutVat(), 'vat' => $item->getTotalVat(), 'gross' => $item->getTotalWithVat(),
        ])->all();
        $html = Resolver::resolveViewFactory()->make('pdf.invoice', [
            'invoice' => $invoice,
            'items' => $items,
            'company' => $invoice->getCompanySnapshot(),
            'client' => $invoice->getClientSnapshot(),
            'bank' => $invoice->getBankSnapshot(),
        ])->render();
        $mpdf = new Mpdf(['tempDir' => $tempDir, 'format' => 'A4', 'margin_left' => 14, 'margin_right' => 14, 'margin_top' => 14, 'margin_bottom' => 14]);
        $mpdf->WriteHTML($html);
        $path = 'invoices/' . $invoice->getCompanyId() . '/' . $invoice->getIssueDate()->format('Y/m') . '/invoice-' . $invoice->getNumber() . '.pdf';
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
