<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use RuntimeException;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;
use ZipArchive;

class AccountingPackageService
{
    /**
     * Build a company-scoped package and retain only the reconciliation totals.
     */
    public function build(Company $company, string $from, string $to): string
    {
        $path = Typer::assertString(\tempnam(\sys_get_temp_dir(), 'accounting-'));
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true){throw new RuntimeException('ZIP unavailable'); }
            DB::transaction(function () use ($zip, $company, $from, $to): void {
                $this->populate($zip, $company, $from, $to);
                if (!$zip->close()){throw new RuntimeException('ZIP write failed'); }
            });

            return $path;
        } catch (Throwable $error){
            unset($zip);
            if (\is_file($path)){\unlink($path); }
            throw $error;
        }
    }

    /**
     * Separate the issue register, taxable supplies, cash movements and closing receivables.
     */
    private function populate(ZipArchive $zip, Company $company, string $from, string $to): void
    {
        $id = $company->getKey();
        $docs = Invoice::query()->where('company_id', $id)->whereNotNull('number')->orderBy('issue_date')->orderBy('id')->get()->keyBy('id');
        $register = [['number', 'type', 'customer', 'issue_date', 'tax_date', 'currency', 'net', 'vat', 'gross', 'advance', 'related', 'variable_symbol', 'rate', 'rate_date', 'rate_source']];
        $cash = [['number', 'date', 'event', 'currency', 'amount']];
        $tax = [['number', 'tax_date', 'rate', 'currency', 'base', 'vat', 'vat_czk']];
        $balances = [['number', 'currency', 'gross', 'corrections', 'advance', 'payments_net', 'outstanding', 'overpayment']];
        $exceptions = [['number', 'reason']];
        $paid = $credits = $totals = $links = [];
        $folders = ['invoice' => 'Invoices', 'proforma' => 'Proformas', 'credit_note' => 'Credit-notes', 'advance_tax_document' => 'Advance-tax-documents', 'advance_tax_correction' => 'Credit-notes'];
        foreach ([...\array_unique(\array_values($folders)), 'ISDOC'] as $folder){$zip->addEmptyDir($folder); }
        foreach (DB::table('invoice_advance_tax_documents')->where('company_id', $id)->get() as $link){
            $links[Typer::assertInt($link->tax_document_id)] = Typer::assertInt($link->proforma_id);
        }
        foreach (DB::table('invoice_advance_tax_corrections')->where('company_id', $id)->get() as $link){
            $links[Typer::assertInt($link->correction_document_id)] = Typer::assertInt($link->corrects_document_id);
        }
        foreach ([InvoicePayment::query(), InvoicePaymentRefund::query()] as $query){
            foreach ($query->where('company_id', $id)->orderBy('id')->lazy() as $movement){
                $key = $movement->getInvoiceId();
                $document = $docs->get($key);
                if (!$document instanceof Invoice){continue; }
                $currency = $document->getCurrency();
                $amount = BigDecimal::of($movement->getAmount());
                $refund = $movement instanceof InvoicePaymentRefund;
                $day = ($refund ? $movement->getRefundedOn() : $movement->getPaidOn())->toDateString();
                if ($refund){$amount = $amount->negated(); }
                foreach ([[$day, $amount, $refund ? 'refund' : 'payment'], [$movement->getReversedAt()?->toDateString(), $amount->negated(), $refund ? 'refund_reversal' : 'payment_reversal']] as [$date,$value,$event]){
                    if ($date === null || $date > $to){continue; }
                    $paid[$key] = ($paid[$key] ?? BigDecimal::zero())->plus($value);
                    if ($date < $from){continue; }
                    $flow = $document->getDocumentType()->value === 'proforma' ? 'deposits' : 'direct';
                    $totals[$currency][$flow] = ($totals[$currency][$flow] ?? BigDecimal::zero())->plus($value);
                    $cash[] = [$document->getNumber(), $date, $event, $currency, (string) $value];
                    $totals[$currency]['cash'] = ($totals[$currency]['cash'] ?? BigDecimal::zero())->plus($value);
                }
            }
        }
        foreach ($docs as $doc){
            $cancelled = $doc->getCancelledAt()?->toDateString();
            if ($cancelled !== null && $cancelled <= $to){
                if ($cancelled >= $from || $from <= $doc->getIssueDate()->toDateString()){$exceptions[] = [$doc->getNumber(), 'cancelled ' . $cancelled]; }

                continue;
            }
            $number = $doc->getNumber();
            $kind = $doc->getDocumentType()->value;
            $issued = $doc->getIssueDate()->toDateString();
            $date = $doc->getTaxDate()?->toDateString();
            $currency = $doc->getCurrency();
            $related = $doc->getCorrectedInvoiceId() ?? $doc->getSourceProformaId() ?? ($links[$doc->getKey()] ?? null);
            $byIssue = $issued >= $from && $issued <= $to;
            $byTax = $date !== null && $date >= $from && $date <= $to && $kind !== 'proforma' && ($doc->getCompanySnapshot()['is_vat_payer'] ?? false) === true;
            if ($kind === 'credit_note' && $issued <= $to && $related !== null){
                $credits[$related] = ($credits[$related] ?? BigDecimal::zero())->plus($doc->getTotalWithVat());
            }
            if ($byIssue){
                $totals[$currency]['applied'] = ($totals[$currency]['applied'] ?? BigDecimal::zero())->plus($doc->getAdvanceAppliedAmount());
                $register[] = [$number, $kind, Typer::assertNullableString($doc->getClientSnapshot()['name'] ?? null), $issued, $date, $currency, $doc->getTotalWithoutVat(), $doc->getTotalVat(), $doc->getTotalWithVat(), $doc->getAdvanceAppliedAmount(), $related === null ? null : $docs->get($related)?->getNumber(), $doc->getVariableSymbol(), $doc->getExchangeRate(), $doc->getRateDate(), $doc->getRateSource()];
                if ($kind === 'invoice' || $kind === 'credit_note'){
                    $totals[$currency]['issued'] = ($totals[$currency]['issued'] ?? BigDecimal::zero())->plus($doc->getTotalWithVat());
                }
            }
            if ($byTax){
                foreach ($this->taxLines($doc) as [$rate,$base,$vat,$czk]){
                    $tax[] = [$number, $date, $rate, $currency, $base, $vat, $czk];
                    $totals[$currency]['vat'] = ($totals[$currency]['vat'] ?? BigDecimal::zero())->plus($czk);
                }
            }
            if (!$byIssue && !$byTax){continue; }
            if (!$byIssue){$exceptions[] = [$number, 'tax date in period, issue outside period']; }
            if ($doc->getStatus()->value === 'cancelled'){$exceptions[] = [$number, 'subsequently cancelled'];

                continue; }
            $zip->addFromString($folders[$kind] . '/' . $number . '.pdf', (new InvoicePdfService())->contents($doc));
            $isdoc = new IsdocService();
            if ($isdoc->supports($doc)){
                $zip->addFromString('ISDOC/' . $number . '.isdoc', $isdoc->export($doc));
            } else {$exceptions[] = [$number, 'ISDOC unsupported: ' . $kind]; }
        }
        foreach ($docs as $doc){
            if ($doc->getDocumentType()->value !== 'invoice' || $to < $doc->getIssueDate()->toDateString() || ($doc->getCancelledAt()?->toDateString() ?? '9999-12-31') <= $to){continue; }
            $key = $doc->getKey();
            $currency = $doc->getCurrency();
            $credit = $credits[$key] ?? BigDecimal::zero();
            $receipts = $paid[$key] ?? BigDecimal::zero();
            $due = BigDecimal::of($doc->getTotalWithVat())->plus($credit)->minus($doc->getAdvanceAppliedAmount())->minus($receipts);
            if ($due->isZero()){continue; }
            $open = BigDecimal::max(0, $due);
            $totals[$currency]['excess'] = ($totals[$currency]['excess'] ?? BigDecimal::zero())->plus(BigDecimal::max(0, $due->negated()));
            $balances[] = [$doc->getNumber(), $currency, $doc->getTotalWithVat(), (string) $credit, $doc->getAdvanceAppliedAmount(), (string) $receipts, (string) $open, (string) BigDecimal::max(0, $due->negated())];
            $totals[$currency]['due'] = ($totals[$currency]['due'] ?? BigDecimal::zero())->plus($open);
        }
        foreach (['Invoices' => $register, 'Payments' => $cash, 'VAT-breakdown' => $tax, 'Outstanding' => $balances, 'Exceptions' => $exceptions] as $name => $rows){
            $zip->addFromString($name . '.csv', $this->csv($rows));
        }
        $dir = Resolver::resolveApp()->storagePath('framework/cache/mpdf');
        Resolver::resolveFilesystem()->ensureDirectoryExists($dir);
        $pdf = new Mpdf(['tempDir' => $dir]);
        $pdf->WriteHTML(Resolver::resolveViewFactory()->make('pdf.accounting', [
            'company' => $company, 'from' => $from, 'to' => $to, 'totals' => $totals, 'exceptions' => \count($exceptions) - 1,
        ])->render());
        $zip->addFromString('Summary.pdf', Typer::assertString($pdf->Output('', Destination::STRING_RETURN)));
        DB::table('accounting_exports')->insert(['company_id' => $id, 'period_start' => $from, 'period_end' => $to, 'summary' => \json_encode($totals, \JSON_THROW_ON_ERROR), 'created_at' => \now()]);
    }

    /** Use settlement differences instead of taxing applied advances twice.
     * @return list<array{string,string,string,string}>
     */
    private function taxLines(Invoice $doc): array
    {
        $rows = [];
        foreach ($doc->vatSettlementLines()->get() as $line){$rows[] = [$line->getVatRate(), $line->getDifferenceBaseAmount(), $line->getDifferenceVatAmount()]; }
        foreach ($doc->advanceTaxLines()->get() as $line){$rows[] = [$line->getVatRate(), $line->getBaseAmount(), $line->getVatAmount()]; }
        if ($rows === []){
            foreach ($doc->items()->get() as $item){$rows[] = [$item->getVatRateSnapshot(), $item->getTotalWithoutVat(), $item->getTotalVat()]; }
        }
        $groups = [];
        foreach ($rows as [$rate,$base,$vat]){
            $local = BigDecimal::of($vat)->multipliedBy($doc->getExchangeRate() ?? '1')->toScale(2, RoundingMode::HalfUp);
            $old = $groups[$rate] ?? [$rate, '0', '0', '0'];
            $groups[$rate] = [$rate, (string) BigDecimal::of($old[1])->plus($base), (string) BigDecimal::of($old[2])->plus($vat), (string) BigDecimal::of($old[3])->plus($local)];
        }

        return \array_values($groups);
    }

    /**
     * @param list<list<string|null>> $rows
     */
    private function csv(array $rows): string
    {
        $stream = \fopen('php://temp', 'w+');
        if ($stream === false){throw new RuntimeException('CSV unavailable'); }
        \fwrite($stream, "\xEF\xBB\xBF");
        foreach ($rows as $row){
            foreach ($row as $key => $cell){
                if ($cell !== null && \preg_match('/^\\s*[=+@-]/u', $cell) === 1 && \preg_match('/^-\\d+(\\.\\d+)?$/D', $cell) !== 1){$row[$key] = '\'' . $cell; }
            }
            \fputcsv($stream, $row, ';', '"', '');
        }
        \rewind($stream);
        $bytes = Typer::assertString(\stream_get_contents($stream));
        \fclose($stream);

        return $bytes;
    }
}
