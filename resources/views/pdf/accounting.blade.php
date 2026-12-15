@php
$amount = static function ($value) {
    [$whole, $fraction] = array_pad(explode('.', (string) $value, 2), 2, '');
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', "\u{00a0}", $whole) . ',' . str_pad($fraction, 2, '0');
};
@endphp
<!doctype html>
<html lang="cs">
<head>
<meta charset="utf-8">
<style>
body { font-family: sans-serif; font-size: 10pt; color: #17332f; line-height: 1.55; }
header { border-top: 1.4mm solid #00685f; padding-top: 5mm; color: #00685f; }
h1 { margin: 3mm 0 1mm; font-size: 21pt; }
h2 { margin: 9mm 0 3mm; font-size: 13pt; color: #06564c; }
table { width: 100%; border-collapse: collapse; }
td, th { text-align: right; padding: 3mm 2mm; border-bottom: .2mm solid #cededb; }
th { background: #e7f4f1; font-size: 9pt; }
.first { text-align: left; }
p { color: #49645e; }
aside { padding: 4mm; background: #f0f7f6; margin-top: 6mm; }
</style>
</head>
<body>
<header>EasyInvoice &nbsp; / &nbsp; Podklady pro účetní</header>
<h1>{{ $company->getLegalName() }}</h1>
IČO {{ $company->getRegistrationNumber() }} &nbsp; • &nbsp; {{ $from }} – {{ $to }}
<h2>Doklady a platby podle měny</h2>
<table>
<thead><tr><th class="first">Měna</th><th>Vystaveno</th><th>Platby netto</th><th>Rozdíl</th><th>K úhradě</th><th>DPH v Kč</th></tr></thead>
<tbody>
@forelse($totals as $code => $row)
<tr><td class="first">{{ $code }}</td>
<td>{{ $amount($row['issued'] ?? 0) }}</td>
<td>{{ $amount($row['cash'] ?? 0) }}</td>
<td>{{ $amount(isset($row['issued']) ? $row['issued']->minus($row['cash'] ?? 0) : ($row['cash'] ?? null)?->negated() ?? 0) }}</td>
<td><strong>{{ $amount($row['due'] ?? 0) }}</strong></td>
<td>{{ $amount($row['vat'] ?? 0) }}</td></tr>
@empty
<tr><td colspan="6" class="first">Bez pohybů a otevřených pohledávek.</td></tr>
@endforelse
</tbody>
</table>
<p>Vystaveno zahrnuje faktury po odečtení dobropisů podle data vystavení. Platby zahrnují také zálohy, vratky a storna podle data pohybu. Rozdíl mezi vystavenou a přijatou částkou proto nemusí odpovídat pohledávkám.</p>
@if(count($totals))
<h2>Úhrady a vyúčtování záloh</h2>
<table>
<thead><tr><th class="first">Měna</th><th>Přímé úhrady</th><th>Přijaté zálohy netto</th><th>Uplatněné zálohy</th><th>Přeplatky faktur</th></tr></thead>
<tbody>
@foreach($totals as $code => $row)
<tr><td class="first">{{ $code }}</td>
@foreach(['direct','deposits','applied','excess'] as $key)
<td>{{ $amount($row[$key] ?? 0) }}</td>
@endforeach
</tr>
@endforeach
</tbody>
</table>
<p>Uplatněné zálohy snižují pohledávku i tehdy, když byly přijaty dříve. Otevřené faktury a přeplatky ke konci období jsou v Outstanding.csv. DPH je podle DUZP včetně přijatých záloh a rozdílů při vyúčtování.</p>
@endif
<aside><strong>Položky ke kontrole v Exceptions.csv &nbsp; {{ $exceptions }}</strong><br>
U dokladů bez ISDOC použijte PDF a příslušný řádek v CSV. Historické importy a koncepty nejsou zahrnuty.</aside>
</body>
</html>
