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
<h1>
    @if($isCreditNote)
        {{ ($company['is_vat_payer'] ?? false) ? 'OPRAVNÝ DAŇOVÝ DOKLAD' : 'OPRAVNÝ DOKLAD' }} {{ $invoice->getNumber() }}
    @elseif($isProforma)
        Zálohová faktura / Proforma {{ $invoice->getNumber() }}
    @else
        Faktura {{ $invoice->getNumber() }}
    @endif
</h1>
@if($isProforma)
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
            @if(!$isProforma)<br>{{ $isCreditNote ? 'Datum opravy' : 'DUZP' }}: <strong>{{ ($invoice->getCorrectionDate() ?? $invoice->getTaxDate())?->format('d. m. Y') }}</strong>@endif
        </td>
        <td>
            @if(!$isCreditNote)
                Datum splatnosti: <strong>{{ $invoice->getDueDate()?->format('d. m. Y') }}</strong><br>Účet: <strong>{{ $bank['account'] ?? '' }}/{{ $bank['bank_code'] ?? '' }}</strong>
            @endif
        </td>
    </tr>
</table>
<table class="items">
    <thead><tr><th>Popis</th><th class="number">Množství</th><th class="number">Cena/MJ</th><th class="number">DPH</th><th class="number">Celkem</th></tr></thead>
    <tbody>
    @foreach($items as $item)
        <tr><td>{{ $item['description'] }}</td><td class="number">{{ $item['quantity'] }} {{ $item['unit'] }}</td><td class="number">{{ $item['unit_price'] }} Kč</td><td class="number">{{ $item['vat_rate'] }} %</td><td class="number">{{ $item['gross'] }} Kč</td></tr>
    @endforeach
    </tbody>
</table>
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
@if(!($company['is_vat_payer'] ?? false))<div class="notice">Dodavatel není plátcem DPH.</div>@endif
@if($invoice->getNotes())<div class="notice">{{ $invoice->getNotes() }}</div>@endif
</body>
</html>
