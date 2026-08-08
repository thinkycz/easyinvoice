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
<h1>Faktura {{ $invoice->getNumber() }}</h1>
<div class="muted">Variabilní symbol: {{ $invoice->getVariableSymbol() }}</div>
<table class="columns">
    <tr>
        <td>
            <strong>Dodavatel</strong><br>
            {{ $company['legal_name'] }}<br>
            {{ $company['street'] }}<br>
            {{ $company['postal_code'] }} {{ $company['city'] }}<br>
            @if($company['registration_number']) IČO: {{ $company['registration_number'] }}<br>@endif
            @if($company['vat_number']) DIČ: {{ $company['vat_number'] }}<br>@endif
            {{ $company['email'] }}
        </td>
        <td>
            <strong>Odběratel</strong><br>
            {{ $client['name'] }}<br>
            {{ $client['street'] }}<br>
            {{ $client['postal_code'] }} {{ $client['city'] }}<br>
            @if($client['registration_number']) IČO: {{ $client['registration_number'] }}<br>@endif
            @if($client['vat_number']) DIČ: {{ $client['vat_number'] }}<br>@endif
            @if($client['email']) {{ $client['email'] }}@endif
        </td>
    </tr>
</table>
<table class="columns">
    <tr>
        <td>Datum vystavení: <strong>{{ $invoice->getIssueDate()->format('d. m. Y') }}</strong><br>DUZP: <strong>{{ $invoice->getTaxDate()->format('d. m. Y') }}</strong></td>
        <td>Datum splatnosti: <strong>{{ $invoice->getDueDate()->format('d. m. Y') }}</strong><br>Účet: <strong>{{ $bank['account'] }}/{{ $bank['bank_code'] }}</strong></td>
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
</table>
@if(!$company['is_vat_payer'])<div class="notice">Dodavatel není plátcem DPH.</div>@endif
@if($invoice->getNotes())<div class="notice">{{ $invoice->getNotes() }}</div>@endif
</body>
</html>
