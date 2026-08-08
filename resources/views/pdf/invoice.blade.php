<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: sans-serif; color: #17202a; font-size: 10pt; }
        h1 { color: #00685f; font-size: 24pt; margin: 0 0 4mm; }
        .muted { color: #63706f; }
        .columns { width: 100%; margin: 8mm 0; }
        .columns td { width: 50%; vertical-align: top; padding-right: 8mm; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8mm; }
        table.items th { background: #e7f3f1; color: #004d46; text-align: left; padding: 2.5mm; border-bottom: 1px solid #9bb9b5; }
        table.items td { padding: 2.5mm; border-bottom: 1px solid #d8e2e0; }
        .number { text-align: right; white-space: nowrap; }
        .summary { width: 45%; margin: 8mm 0 0 auto; border-collapse: collapse; }
        .summary td { padding: 2mm; }
        .summary .total { font-size: 14pt; font-weight: bold; color: #00685f; border-top: 2px solid #00685f; }
        .notice { margin-top: 8mm; padding: 3mm; background: #f4f7f6; }
    </style>
</head>
<body>
@php($isCreditNote = $invoice->getDocumentType()->value === 'credit_note')
@php($isProforma = $invoice->getDocumentType()->value === 'proforma')
@php($isAdvanceTaxDocument = $invoice->getDocumentType()->value === 'advance_tax_document')
@php($isAdvanceTaxCorrection = $invoice->getDocumentType()->value === 'advance_tax_correction')
@php($isAdvanceTax = $isAdvanceTaxDocument || $isAdvanceTaxCorrection)
@php($isRefundReversalCorrection = $advanceTaxCorrection?->getCause()->value === 'refund_reversal')
<h1>
    @if($isAdvanceTaxCorrection)
        OPRAVNÝ DAŇOVÝ DOKLAD K PŘIJATÉ PLATBĚ {{ $invoice->getNumber() }}
    @elseif($isAdvanceTaxDocument)
        DAŇOVÝ DOKLAD K PŘIJATÉ PLATBĚ {{ $invoice->getNumber() }}
    @elseif($isCreditNote)
        {{ ($company['is_vat_payer'] ?? false) ? 'OPRAVNÝ DAŇOVÝ DOKLAD' : 'OPRAVNÝ DOKLAD' }} {{ $invoice->getNumber() }}
    @elseif($isProforma)
        Zálohová faktura / Proforma {{ $invoice->getNumber() }}
    @else
        Faktura {{ $invoice->getNumber() }}
    @endif
</h1>
@if($isAdvanceTax)
    <div class="muted">Zálohová faktura: {{ $advanceTaxProforma?->getNumber() }}</div>
    @if($isAdvanceTaxCorrection)<div class="muted">Opravuje daňový doklad: {{ $advanceTaxOriginal?->getNumber() }}</div>@endif
    @if($isAdvanceTaxCorrection && $advanceTaxRefund)
        <div class="muted">{{ $isRefundReversalCorrection ? 'Důvod původního vrácení' : 'Důvod opravy' }}: {{ $advanceTaxRefund->getReason() }}</div>
        @if($isRefundReversalCorrection)<div class="muted">Důvod zrušení záznamu: {{ $advanceTaxRefund->getReversalReason() }}</div>@endif
        @if($advanceTaxRefund->getReference())<div class="muted">Reference vrácení: {{ $advanceTaxRefund->getReference() }}</div>@endif
    @endif
@elseif($isProforma)
    <div class="notice"><strong>Není daňový doklad.</strong> Údaje o DPH jsou pouze informativní.</div>
@elseif($isCreditNote)
    <div class="muted">Opravuje doklad: {{ $original?->getNumber() }}</div>
    <div class="muted">Důvod opravy: {{ $invoice->getCorrectionReason() }}</div>
@else
    <div class="muted">Variabilní symbol: {{ $invoice->getVariableSymbol() }}</div>
@endif
<table class="columns">
    <tr>
        <td>
            <strong>Dodavatel</strong><br>
            {{ $company['legal_name'] }}<br>
            {{ $company['street'] ?? '' }}<br>
            {{ $company['postal_code'] ?? '' }} {{ $company['city'] ?? '' }}<br>
            @if($company['registration_number'] ?? null) IČO: {{ $company['registration_number'] }}<br>@endif
            @if($company['vat_number'] ?? null) DIČ: {{ $company['vat_number'] }}<br>@endif
            {{ $company['email'] ?? '' }}
        </td>
        <td>
            <strong>Odběratel</strong><br>
            {{ $client['name'] }}<br>
            {{ $client['street'] ?? '' }}<br>
            {{ $client['postal_code'] ?? '' }} {{ $client['city'] ?? '' }}<br>
            @if($client['registration_number'] ?? null) IČO: {{ $client['registration_number'] }}<br>@endif
            @if($client['vat_number'] ?? null) DIČ: {{ $client['vat_number'] }}<br>@endif
            @if($client['email'] ?? null) {{ $client['email'] }}@endif
        </td>
    </tr>
</table>
<table class="columns">
    <tr>
        <td>
            Datum vystavení: <strong>{{ $invoice->getIssueDate()->format('d. m. Y') }}</strong>
            @if($isAdvanceTax)<br>{{ $isRefundReversalCorrection ? 'Datum opravy' : ($isAdvanceTaxCorrection && $advanceTaxRefund ? 'Datum vrácení úplaty' : 'Datum přijetí úplaty') }}: <strong>{{ $invoice->getTaxDate()?->format('d. m. Y') }}</strong>
            @elseif(!$isProforma)<br>{{ $isCreditNote ? 'Datum opravy' : 'DUZP' }}: <strong>{{ ($invoice->getCorrectionDate() ?? $invoice->getTaxDate())?->format('d. m. Y') }}</strong>@endif
        </td>
        <td>
            @if(!$isCreditNote && !$isAdvanceTax)
                Datum splatnosti: <strong>{{ $invoice->getDueDate()?->format('d. m. Y') }}</strong><br>Účet: <strong>{{ $bank['account'] ?? '' }}/{{ $bank['bank_code'] ?? '' }}</strong>
            @endif
        </td>
    </tr>
</table>
@if($isAdvanceTax)
<table class="items">
    <thead><tr><th>Sazba DPH</th><th class="number">Základ daně</th><th class="number">DPH</th><th class="number">Přijatá úplata</th></tr></thead>
    <tbody>
    @foreach($advanceTaxLines as $line)
        <tr><td>{{ $line['vat_rate'] }} %</td><td class="number">{{ $line['base'] }} Kč</td><td class="number">{{ $line['vat'] }} Kč</td><td class="number">{{ $line['gross'] }} Kč</td></tr>
    @endforeach
    </tbody>
</table>
@else
<table class="items">
    <thead><tr><th>Popis</th><th class="number">Množství</th><th class="number">Cena/MJ</th><th class="number">DPH</th><th class="number">Celkem</th></tr></thead>
    <tbody>
    @foreach($items as $item)
        <tr><td>{{ $item['description'] }}</td><td class="number">{{ $item['quantity'] }} {{ $item['unit'] }}</td><td class="number">{{ $item['unit_price'] }} Kč</td><td class="number">{{ $item['vat_rate'] }} %</td><td class="number">{{ $item['gross'] }} Kč</td></tr>
    @endforeach
    </tbody>
</table>
@endif
<table class="summary">
    <tr><td>Základ</td><td class="number">{{ $invoice->getTotalWithoutVat() }} Kč</td></tr>
    <tr><td>DPH</td><td class="number">{{ $invoice->getTotalVat() }} Kč</td></tr>
    <tr class="total"><td>Celkem</td><td class="number">{{ $invoice->getTotalWithVat() }} Kč</td></tr>
    @if(!$isProforma && ($settlement['advance_applied_amount'] ?? '0.00') !== '0.00')
        <tr><td>Uhrazená záloha ({{ $sourceProforma?->getNumber() }})</td><td class="number">− {{ $settlement['advance_applied_amount'] }} Kč</td></tr>
        <tr><td>Přímé platby</td><td class="number">− {{ $settlement['amount_paid'] }} Kč</td></tr>
        <tr class="total"><td>Zbývá uhradit</td><td class="number">{{ $settlement['amount_due'] }} Kč</td></tr>
    @endif
</table>
@if(!$isAdvanceTax && count($vatSettlementLines))
<div class="notice"><strong>Vyúčtování DPH po přijatých zálohách</strong></div>
<table class="items">
    <thead><tr><th>Sazba</th><th class="number">Plnění – základ</th><th class="number">Zálohy – základ</th><th class="number">Rozdíl – základ</th><th class="number">Rozdíl DPH</th></tr></thead>
    <tbody>
    @foreach($vatSettlementLines as $line)
        <tr><td>{{ $line['vat_rate'] }} %</td><td class="number">{{ $line['supply_base'] }} Kč</td><td class="number">{{ $line['advance_base'] }} Kč</td><td class="number">{{ $line['difference_base'] }} Kč</td><td class="number">{{ $line['difference_vat'] }} Kč</td></tr>
    @endforeach
    </tbody>
</table>
@endif
@if(!($company['is_vat_payer'] ?? false))<div class="notice">Dodavatel není plátcem DPH.</div>@endif
@if($invoice->getNotes())<div class="notice">{{ $invoice->getNotes() }}</div>@endif
</body>
</html>
