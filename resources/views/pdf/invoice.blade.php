@php
$modern = ($company['template_version'] ?? 1) >= 3;
$showVat = !$modern || ($company['is_vat_payer'] ?? false);
$language = $modern ? ($company['document_language'] ?? 'cs') : 'cs';
$label = static fn(string $key) => __($key, [], $language);
$decimal = static function ($value, $trim=false) use ($modern,$language) {
    if (!$modern) return $value;
    [$whole,$fraction] = array_pad(explode('.',(string)$value,2),2,'');
    if($trim) $fraction=rtrim($fraction,'0');
    return preg_replace('/\B(?=(\d{3})+(?!\d))/',"\u{00a0}",$whole).($fraction === ''?'':($language==='en'?'.':',').$fraction);
};
@endphp
@php($appearance = json_decode($company['appearance'] ?? 'null',true) ?? [])
@php($accent = $appearance['accent'] ?? '#00685f')
@php($template = $appearance['template'] ?? 'classic')
<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <style>
    @if(($company['template_version'] ?? 1) >= 2)
        body { font-family: sans-serif; color: #17332f; font-size: 10pt; line-height: 1.45; }
        h1 { color: {{ $accent }}; font-size: 23pt; margin: 0 0 3mm; padding: 5mm 0 0; border-top: 1.2mm solid {{ $accent }}; }
        .muted { color: #4a6460; }
        .columns { width: 100%; margin-top: 6mm; border-collapse: collapse; }
        .columns td { width: 50%; vertical-align: top; padding: 3mm 4mm; line-height: 1.55; }
        .columns strong { color: #064e46; }
        .payment td { background: #edf6f3; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 7mm; }
        table.items th { text-align: left; background: #f1f5f4; font-size: 9pt; padding: 3mm; border-bottom: .35mm solid {{ $accent }}; }
        table.items td { padding: 3mm; border-bottom: .2mm solid #dfe9e6; }
        .number, table.items th.number { text-align: right; white-space: nowrap; }
        .summary { width: 50%; margin: 5mm 0 0 auto; border-collapse: collapse; page-break-inside: avoid; }
        .summary td { padding: 2mm 3mm; }
        .summary .total td { font-size: 13pt; font-weight: bold; color: #064e46; border-top: .5mm solid {{ $accent }}; background: #edf6f3; padding: 3mm; }
        .notice { margin-top: 5mm; padding: 2mm 3mm; border-left: .6mm solid {{ $accent }}; }
        @if($template === 'modern')
            h1 { background: #083f39; color: white; padding: 5mm; }
            table.items th { background: #083f39; color: white; }
        @elseif($template === 'minimal')
            h1 { font-size: 18pt; border: 0; }
            .payment td, table.items th, .summary .total td { background: white; }
            .columns td, table.items td { padding: 2mm 1mm; }
        @endif
    @else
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
    .total { color: {{ $accent }}; border-color: {{ $accent }}; }
    @if($template === 'modern')
        h1, th { background: {{ $accent }}; color: white; padding: 4mm; }
    @elseif($template === 'minimal')
        h1 { font-size: 15pt; border-bottom: 1px solid {{ $accent }}; }
        th,td { background: white; border: 0; }
    @else
        h1 { color: {{ $accent }}; }
    @endif
    @endif
    </style>
</head>
<body>
@if(!empty($appearance['logo']))<img src="{{ $appearance['logo'] }}" style="max-width:45mm; max-height:22mm">@endif
@php($isCreditNote = $invoice->getDocumentType()->value === 'credit_note')
@php($isProforma = $invoice->getDocumentType()->value === 'proforma')
@php($isAdvanceTaxDocument = $invoice->getDocumentType()->value === 'advance_tax_document')
@php($isAdvanceTaxCorrection = $invoice->getDocumentType()->value === 'advance_tax_correction')
@php($isAdvanceTax = $isAdvanceTaxDocument || $isAdvanceTaxCorrection)
@php($isRefundReversalCorrection = $advanceTaxCorrection?->getCause()->value === 'refund_reversal')
<h1>
    @if($isAdvanceTaxCorrection)
        {{ $label('OPRAVNÝ DAŇOVÝ DOKLAD K PŘIJATÉ PLATBĚ') }} {{ $invoice->getNumber() }}
    @elseif($isAdvanceTaxDocument)
        {{ $label('DAŇOVÝ DOKLAD K PŘIJATÉ PLATBĚ') }} {{ $invoice->getNumber() }}
    @elseif($isCreditNote)
        {{ ($company['is_vat_payer'] ?? false) ? $label('OPRAVNÝ DAŇOVÝ DOKLAD') : $label('OPRAVNÝ DOKLAD') }} {{ $invoice->getNumber() }}
    @elseif($isProforma)
        {{ $label('Zálohová faktura / Proforma') }} {{ $invoice->getNumber() }}
    @else
        {{ $label('Faktura') }} {{ $invoice->getNumber() }}
    @endif
</h1>
@if($isAdvanceTax)
    <div class="muted">{{ $label('Zálohová faktura') }}: {{ $advanceTaxProforma?->getNumber() }}</div>
    @if($isAdvanceTaxCorrection)<div class="muted">{{ $label('Opravuje daňový doklad') }}: {{ $advanceTaxOriginal?->getNumber() }}</div>@endif
    @if($isAdvanceTaxCorrection && $advanceTaxRefund)
        <div class="muted">{{ $isRefundReversalCorrection ? $label('Důvod původního vrácení') : $label('Důvod opravy') }}: {{ $advanceTaxRefund->getReason() }}</div>
        @if($isRefundReversalCorrection)<div class="muted">{{ $label('Důvod zrušení záznamu') }}: {{ $advanceTaxRefund->getReversalReason() }}</div>@endif
        @if($advanceTaxRefund->getReference())<div class="muted">{{ $label('Reference vrácení') }}: {{ $advanceTaxRefund->getReference() }}</div>@endif
    @endif
@elseif($isProforma)
    <div class="notice"><strong>{{ $label('Není daňový doklad.') }}</strong> {{ $label('Údaje o DPH jsou pouze informativní.') }}</div>
@elseif($isCreditNote)
    <div class="muted">{{ $label('Opravuje doklad') }}: {{ $original?->getNumber() }}</div>
    <div class="muted">{{ $label('Důvod opravy') }}: {{ $invoice->getCorrectionReason() }}</div>
@elseif(!$modern)
    <div class="muted">{{ $label('Variabilní symbol') }}: {{ $invoice->getVariableSymbol() }}</div>
@endif
<table class="columns">
    <tr>
        <td>
            <strong>{{ $label('Dodavatel') }}</strong><br>
            {{ $company['legal_name'] }}<br>
            {{ $company['street'] ?? '' }}<br>
            {{ $company['postal_code'] ?? '' }} {{ $company['city'] ?? '' }}<br>
            @if($company['registration_number'] ?? null) IČO: {{ $company['registration_number'] }}<br>@endif
            @if($company['vat_number'] ?? null) DIČ: {{ $company['vat_number'] }}<br>@endif
            @if($modern && !empty($company['register_entry'])){{ $company['register_entry'] }}<br>@endif
{{ $company['email'] ?? '' }}
        </td>
        <td>
            <strong>{{ $label('Odběratel') }}</strong><br>
            {{ $client['name'] }}<br>
            {{ $client['street'] ?? '' }}<br>
            {{ $client['postal_code'] ?? '' }} {{ $client['city'] ?? '' }}<br>
            @if($client['registration_number'] ?? null) IČO: {{ $client['registration_number'] }}<br>@endif
            @if($client['vat_number'] ?? null) DIČ: {{ $client['vat_number'] }}<br>@endif
            @if($client['email'] ?? null) {{ $client['email'] }}@endif
        </td>
    </tr>
</table>
<table class="columns payment">
    <tr>
        <td>
            {{ $label('Datum vystavení') }}: <strong>{{ $invoice->getIssueDate()->format('d. m. Y') }}</strong>
            @if($isAdvanceTax)<br>{{ $isRefundReversalCorrection ? $label('Datum opravy') : ($isAdvanceTaxCorrection && $advanceTaxRefund ? $label('Datum vrácení úplaty') : $label('Datum přijetí úplaty')) }}: <strong>{{ $invoice->getTaxDate()?->format('d. m. Y') }}</strong>
            @elseif(!$isProforma && $showVat)<br>{{ $isCreditNote ? $label('Datum opravy') : $label('DUZP') }}: <strong>{{ ($invoice->getCorrectionDate() ?? $invoice->getTaxDate())?->format('d. m. Y') }}</strong>@endif
        </td>
        <td>
            @if(!$isCreditNote && !$isAdvanceTax)
                @if($modern)
<strong>{{ $label('K úhradě') }}: {{ $decimal($amountDueAtIssue ?? $invoice->getTotalWithVat()) }} {{ $invoice->getCurrency() }}</strong><br>
@if($invoice->getVariableSymbol()){{ $label('Variabilní symbol') }}: {{ $invoice->getVariableSymbol() }}<br>@endif
@endif
{{ $label('Datum splatnosti') }}: <strong>{{ $invoice->getDueDate()?->format('d. m. Y') }}</strong><br>{{ $label('Účet') }}: <strong>{{ $bank['account'] ?? '' }}/{{ $bank['bank_code'] ?? '' }}</strong>
@if($modern && $invoice->getCurrency() !== 'CZK')
@if(!empty($bank['iban']))<br>IBAN: {{ $bank['iban'] }}@endif
@if(!empty($bank['bic']))<br>BIC: {{ $bank['bic'] }}@endif
@endif
            @endif
        </td>
@if($modern && !empty($paymentQr))<td style="width:32mm;text-align:center"><img src="{{ $paymentQr }}" width="110" height="110"><br>{{ $label('QR Platba') }}</td>@endif
    </tr>
</table>
@if($isAdvanceTax)
<table class="items">
    <thead><tr><th>{{ $label('Sazba DPH') }}</th><th class="number">{{ $label('Základ daně') }}</th><th class="number">{{ $label('DPH') }}</th><th class="number">{{ $label('Přijatá úplata') }}</th></tr></thead>
    <tbody>
    @foreach($advanceTaxLines as $line)
        <tr><td>{{ $decimal($line['vat_rate'],true) }} %</td><td class="number">{{ $decimal($line['base']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td><td class="number">{{ $decimal($line['vat']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td><td class="number">{{ $decimal($line['gross']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
    @endforeach
    </tbody>
</table>
@else
<table class="items">
    <thead><tr><th>{{ $label('Popis') }}</th><th class="number">{{ $label('Množství') }}</th><th class="number">{{ $label('Cena/MJ') }}</th>@if($showVat)<th class="number">{{ $label('DPH') }}</th>@endif<th class="number">{{ $label('Celkem') }}</th></tr></thead>
    <tbody>
    @foreach($items as $item)
        <tr><td>{{ $item['description'] }}</td><td class="number">{{ $decimal($item['quantity'],true) }} {{ $item['unit'] }}</td><td class="number">{{ $decimal($item['unit_price']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td>@if($showVat)<td class="number">{{ $decimal($item['vat_rate'],true) }} %</td>@endif<td class="number">{{ $decimal($item['gross']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
@if($modern && !$isAdvanceTax && !$isProforma && ($company['is_vat_payer']??false) && !count($vatSettlementLines))
<table class="items"><thead><tr><th>{{ $label('Sazba DPH') }}</th><th class="number">{{ $label('Základ') }}</th><th class="number">{{ $label('DPH') }}</th><th class="number">{{ $label('Celkem') }} ({{ $invoice->getCurrency() }})</th></tr></thead>
<tbody>@foreach($recap as $rate=>$row)<tr><td>{{ $decimal($rate,true) }} %</td><td class="number">{{ $decimal($row['net']) }}</td><td class="number">{{ $decimal($row['vat']) }}</td><td class="number">{{ $decimal($row['gross']) }}</td></tr>@endforeach</tbody></table>
@endif
<table class="summary">
@if($showVat)
    <tr><td>{{ $label('Základ') }}</td><td class="number">{{ $decimal($invoice->getTotalWithoutVat()) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
    <tr><td>{{ $label('DPH') }}</td><td class="number">{{ $decimal($invoice->getTotalVat()) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
@endif
    <tr class="total"><td>{{ $label('Celkem') }}</td><td class="number">{{ $decimal($invoice->getTotalWithVat()) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
    @if($amountDueAtIssue !== null)
        <tr><td>{{ $label('Uhrazená záloha') }} ({{ $sourceProforma?->getNumber() }})</td><td class="number">− {{ $decimal($invoice->getAdvanceAppliedAmount()) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
        <tr class="total"><td>{{ $label('Zbývá uhradit') }}</td><td class="number">{{ $decimal($amountDueAtIssue) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
    @endif
</table>
@if(!$isAdvanceTax && count($vatSettlementLines))
<div class="notice"><strong>{{ $label('Vyúčtování DPH po přijatých zálohách') }}</strong></div>
<table class="items">
    <thead><tr><th>{{ $label('Sazba') }}</th><th class="number">{{ $label('Plnění – základ') }}</th><th class="number">{{ $label('Zálohy – základ') }}</th><th class="number">{{ $label('Rozdíl – základ') }}</th><th class="number">{{ $label('Rozdíl DPH') }}</th></tr></thead>
    <tbody>
    @foreach($vatSettlementLines as $line)
        <tr><td>{{ $decimal($line['vat_rate'],true) }} %</td><td class="number">{{ $decimal($line['supply_base']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td><td class="number">{{ $decimal($line['advance_base']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td><td class="number">{{ $decimal($line['difference_base']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td><td class="number">{{ $decimal($line['difference_vat']) }} {{ $invoice->getCurrency()==='CZK'?'Kč':$invoice->getCurrency() }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
@if(!($company['is_vat_payer'] ?? false))<div class="notice">{{ $label('Dodavatel není plátcem DPH.') }}</div>@endif
@if($invoice->getNotes())<div class="notice">{{ $invoice->getNotes() }}</div>@endif
@if(!empty($appearance['instructions']) && !$isCreditNote && !$isAdvanceTax)<div class="notice">{{ $appearance['instructions'] }}</div>@endif
@if(!empty($appearance['footer']))<p class="muted">{{ $appearance['footer'] }}</p>@endif
@if(!$modern && !empty($paymentQr))<div style="text-align:right"><img src="{{ $paymentQr }}" width="120" height="120"><br>{{ $label('QR Platba') }}</div>@endif
@if($invoice->getCurrency() !== 'CZK')
<p>{{ $label('Kurz') }} {{ $invoice->getRateDate() }} ({{ $invoice->getRateSource() }}): 1 {{ $invoice->getCurrency() }} = {{ $invoice->getExchangeRate() }} CZK</p>
@if($showVat)<p>{{ $label('DPH v Kč') }}: {{ $modern ? $decimal($localVat) : number_format((float) $localVat,2,',',' ') }}</p>@endif
@endif
</body>
</html>
