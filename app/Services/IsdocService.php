<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class IsdocService
{
    /**
     * Schema namespace for version 6.0.2.
     */
    private const string NS = 'http://isdoc.cz/namespace/2013';

    /**
     * Only independent commercial invoices are represented by this export profile.
     */
    public function supports(Invoice $invoice): bool
    {
        return $invoice->getDocumentType() === InvoiceDocumentTypeEnum::INVOICE && $invoice->getSourceProformaId() === null &&
            \in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true);
    }

    /**
     * Serialize immutable party, line, VAT and payment snapshots.
     */
    public function export(Invoice $invoice): string
    {
        if (!$this->supports($invoice)) { throw new ConflictHttpException(); }
        $company = Typer::assertArray($invoice->getCompanySnapshot());
        $client = Typer::assertArray($invoice->getClientSnapshot());
        $bank = Typer::assertArray($invoice->getBankSnapshot());
        $doc = new DOMDocument('1.0', 'UTF-8');
        $root = Typer::assertInstance($doc->createElementNS(self::NS, 'Invoice'), DOMElement::class);
        $root->setAttribute('version', '6.0.2');
        $doc->appendChild($root);
        $foreign = $invoice->getCurrency() !== 'CZK';
        $rate = BigDecimal::of($foreign ? Typer::assertString($invoice->getExchangeRate()) : '1');
        $vat = ($company['is_vat_payer'] ?? false) === true ? 'true' : 'false';
        $uuid = \hash('sha256', $invoice->getCompanyId() . ':' . $invoice->getKey() . ':' . $invoice->getNumber() . ':' . Typer::assertString($company['registration_number'] ?? ''));
        $this->fields($root, ['DocumentType' => '1', 'ID' => $invoice->getNumber(), 'UUID' => \vsprintf('%s-%s-%s-%s-%s', [\mb_substr($uuid, 0, 8), \mb_substr($uuid, 8, 4), '5' . \mb_substr($uuid, 13, 3), 'a' . \mb_substr($uuid, 17, 3), \mb_substr($uuid, 20, 12)]),
            'IssuingSystem' => 'EasyInvoice', 'IssueDate' => $invoice->getIssueDate()->toDateString(), 'TaxPointDate' => $invoice->getTaxDate()?->toDateString(),
            'VATApplicable' => $vat, 'ElectronicPossibilityAgreementReference' => '', 'Note' => $invoice->getNotes(), 'LocalCurrencyCode' => 'CZK',
            'ForeignCurrencyCode' => $foreign ? $invoice->getCurrency() : null, 'CurrRate' => (string) $rate, 'RefCurrRate' => '1']);
        foreach (['AccountingSupplierParty' => $company, 'AccountingCustomerParty' => $client] as $tag => $data) {
            $party = $this->child($this->child($root, $tag), 'Party');
            $this->fields($this->child($party, 'PartyIdentification'), ['ID' => Typer::assertString($data['registration_number'] ?? '')]);
            $this->fields($this->child($party, 'PartyName'), ['Name' => Typer::assertString($data['legal_name'] ?? $data['name'] ?? '')]);
            $address = $this->child($party, 'PostalAddress');
            $this->fields($address, ['StreetName' => Typer::assertString($data['street'] ?? ''), 'BuildingNumber' => '',
                'CityName' => Typer::assertString($data['city'] ?? ''), 'PostalZone' => Typer::assertString($data['postal_code'] ?? '')]);
            $this->fields($this->child($address, 'Country'), ['IdentificationCode' => 'CZ', 'Name' => 'Česká republika']);
            if (($tag !== 'AccountingSupplierParty' || $vat === 'true') && \is_string($data['vat_number'] ?? null)) {
                $this->fields($this->child($party, 'PartyTaxScheme'), ['CompanyID' => $data['vat_number'], 'TaxScheme' => 'VAT']);
            }
        }
        $lines = $this->child($root, 'InvoiceLines');
        $groups = [];
        $netTotal = BigDecimal::of(0);
        $taxTotal = BigDecimal::of(0);
        foreach ($invoice->items()->orderBy('order_index')->get() as $item) {
            $line = $this->child($lines, 'InvoiceLine');
            $this->fields($line, ['ID' => (string) ($item->getOrderIndex() + 1), 'InvoicedQuantity' => $item->getQuantity()]);
            $line->lastElementChild?->setAttribute('unitCode', $item->getUnit());
            $percent = $item->getVatRateSnapshot();
            $net = BigDecimal::of($item->getTotalWithoutVat());
            $tax = BigDecimal::of($item->getTotalVat());
            $gross = $net->plus($tax);
            $localNet = $net->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
            $localTax = $tax->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
            $localGross = $localNet->plus($localTax);
            $netTotal = $netTotal->plus($localNet);
            $taxTotal = $taxTotal->plus($localTax);
            $unit = BigDecimal::of($item->getUnitPriceWithoutVat())->multipliedBy($rate);
            $this->fields($line, ['LineExtensionAmountCurr' => $foreign ? (string) $net : null, 'LineExtensionAmount' => (string) $localNet,
                'LineExtensionAmountTaxInclusiveCurr' => $foreign ? (string) $gross : null, 'LineExtensionAmountTaxInclusive' => (string) $localGross,
                'LineExtensionTaxAmount' => (string) $localTax, 'UnitPrice' => (string) $unit->toScale(4, RoundingMode::HalfUp),
                'UnitPriceTaxInclusive' => (string) $unit->multipliedBy(BigDecimal::of($percent)->plus(100))->dividedBy(100, 4, RoundingMode::HalfUp)]);
            $this->fields($this->child($line, 'ClassifiedTaxCategory'), ['Percent' => $percent, 'VATCalculationMethod' => '0', 'VATApplicable' => $vat]);
            $this->fields($this->child($line, 'Item'), ['Description' => $item->getDescription()]);
            foreach (['TaxableAmount' => [$net, $localNet], 'TaxAmount' => [$tax, $localTax], 'TaxInclusiveAmount' => [$gross, $localGross]] as $key => $amounts) {
                foreach ($amounts as $i => $amount) {
                    $groups[$percent][$key][$i] = ($groups[$percent][$key][$i] ?? BigDecimal::of(0))->plus($amount);
                }
            }
        }
        $taxNode = $this->child($root, 'TaxTotal');
        foreach ($groups as $percent => $amounts) {
            $group = $this->child($taxNode, 'TaxSubTotal');
            foreach (['', 'AlreadyClaimed', 'Difference'] as $prefix) {
                foreach ($amounts as $key => [$currency,$local]) {
                    $field = $prefix . $key;
                    if ($foreign) { $this->fields($group, [$field . 'Curr' => $prefix === 'AlreadyClaimed' ? '0' : (string) $currency]); }
                    $this->fields($group, [$field => $prefix === 'AlreadyClaimed' ? '0' : (string) $local]);
                }
            }
            $this->fields($this->child($group, 'TaxCategory'), ['Percent' => $percent, 'VATApplicable' => $vat]);
        }
        $this->fields($taxNode, ['TaxAmountCurr' => $foreign ? $invoice->getTotalVat() : null, 'TaxAmount' => (string) $taxTotal]);
        $totals = $this->child($root, 'LegalMonetaryTotal');
        $grossTotal = $netTotal->plus($taxTotal);
        foreach (['', 'AlreadyClaimed', 'Difference'] as $prefix) {
            foreach (['TaxExclusiveAmount' => [$netTotal, $invoice->getTotalWithoutVat()], 'TaxInclusiveAmount' => [$grossTotal, $invoice->getTotalWithVat()]] as $key => [$local,$currency]) {
                $field = $prefix . $key;
                $this->fields($totals, [$field => $prefix === 'AlreadyClaimed' ? '0' : (string) $local, $field . 'Curr' => $foreign ? ($prefix === 'AlreadyClaimed' ? '0' : $currency) : null]);
            }
        }
        $this->fields($totals, ['PaidDepositsAmount' => '0', 'PaidDepositsAmountCurr' => $foreign ? '0' : null, 'PayableAmount' => (string) $grossTotal, 'PayableAmountCurr' => $foreign ? $invoice->getTotalWithVat() : null]);
        $payment = $this->child($this->child($root, 'PaymentMeans'), 'Payment');
        $this->fields($payment, ['PaidAmount' => (string) $grossTotal, 'PaymentMeansCode' => '42']);
        $account = Typer::assertString($bank['account'] ?? '');
        $code = Typer::assertString($bank['bank_code'] ?? '');
        $this->fields($this->child($payment, 'Details'), ['PaymentDueDate' => $invoice->getDueDate()?->toDateString(), 'ID' => $account, 'BankCode' => $code, 'Name' => '',
            'IBAN' => (new PaymentQrService())->iban($account, $code) ?? '', 'BIC' => Typer::assertString($bank['bic'] ?? ''), 'VariableSymbol' => $invoice->getVariableSymbol()]);
        $this->validate($doc);

        return Typer::assertString($doc->saveXML());
    }

    /**
     * XSD and applicable Schematron currency and VAT assertions for type 1, without batches or seller IDs.
     */
    private function validate(DOMDocument $doc): void
    {
        if (!$doc->schemaValidate(\resource_path() . '/isdoc-invoice-6.0.2.xsd')) { throw new RuntimeException('Invalid ISDOC'); }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('i', self::NS);
        $foreign = $xpath->evaluate('boolean(/i:Invoice/i:ForeignCurrencyCode)') === true;
        $rules = ['/i:Invoice[i:VATApplicable=\'false\']//i:ClassifiedTaxCategory[i:VATApplicable!=\'false\']',
            '/i:Invoice[i:ForeignCurrencyCode=i:LocalCurrencyCode]'];
        if (!$foreign) {
            $rules[] = '/i:Invoice[i:CurrRate!=1 or i:RefCurrRate!=1]';
            $rules[] = '//*[contains(local-name(),"AmountCurr") or contains(local-name(),"TaxInclusiveCurr")]';
        } else {
            foreach (['LineExtensionAmount', 'LineExtensionAmountTaxInclusive', 'TaxAmount', 'TaxableAmount', 'TaxInclusiveAmount', 'AlreadyClaimedTaxableAmount', 'AlreadyClaimedTaxAmount', 'AlreadyClaimedTaxInclusiveAmount', 'DifferenceTaxableAmount', 'DifferenceTaxAmount', 'DifferenceTaxInclusiveAmount', 'TaxExclusiveAmount', 'AlreadyClaimedTaxExclusiveAmount', 'DifferenceTaxExclusiveAmount', 'PaidDepositsAmount', 'PayableAmount'] as $key) {
                $rules[] = '//*[i:' . $key . ' and not(i:' . $key . 'Curr)]';
            }
        }
        foreach ($rules as $rule) {
            if ($xpath->evaluate('boolean(' . $rule . ')') !== false) { throw new RuntimeException('Inconsistent ISDOC currency or VAT'); }
        }
    }

    /**
     * Append a namespaced element.
     */
    private function child(DOMElement $parent, string $name): DOMElement
    {
        $element = Typer::assertInstance(Typer::assertInstance($parent->ownerDocument, DOMDocument::class)->createElementNS(self::NS, $name), DOMElement::class);
        $parent->appendChild($element);

        return $element;
    }

    /**
     * @param array<string,string|null> $fields
     */
    private function fields(DOMElement $parent, array $fields): void
    {
        foreach ($fields as $name => $value) {
            if ($value !== null) { $this->child($parent, $name)->textContent = $value; }
        }
    }
}
