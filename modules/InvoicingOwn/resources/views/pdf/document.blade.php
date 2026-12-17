<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ $heading }}</title>
<style>
@page { margin: 20mm 12mm 22mm 12mm; }
body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #111; }
h1 { font-size: 16pt; margin: 0 0 4px 0; }
h3 { font-size: 10pt; margin: 14px 0 4px 0; }
table { border-collapse: collapse; }
table.layout { width: 100%; }
table.layout td { vertical-align: top; padding: 0 6px 0 0; }
table.items { width: 100%; }
table.items th { background: #e8e8e8; border: 1px solid #888; padding: 3px; font-size: 8pt; }
table.items td { border: 1px solid #bbb; padding: 3px; vertical-align: top; }
table.items thead { display: table-header-group; }
table.items tr { page-break-inside: avoid; }
.r { text-align: right; white-space: nowrap; }
.nowrap { white-space: nowrap; }
.muted { color: #555; }
.total { font-size: 11pt; font-weight: bold; }
.watermark { position: fixed; top: 38%; left: 4%; font-size: 52pt; color: #dddddd; transform: rotate(-28deg); }
.footer-note { margin-top: 16px; font-size: 8pt; color: #333; }
.logo { max-width: 220px; max-height: 70px; }
</style>
</head>
<body>
@if ($preview)
<div class="watermark">{{ $labels['preview_watermark'] }}</div>
@endif
<table class="layout">
<tr>
<td style="width: 60%;">
<h1>{{ $heading }}</h1>
@if (! $preview)
<div><span class="muted">{{ $labels['number'] }}:</span> <b>{{ $number }}</b></div>
@endif
@if ($appearanceLabel !== null)
<div class="muted">{{ $appearanceLabel }}</div>
@endif
</td>
<td style="width: 40%; text-align: right;">
@if ($logo !== null)
<img class="logo" src="{{ $logo }}" alt="">
@endif
</td>
</tr>
</table>

<table class="layout" style="margin-top: 10px;">
<tr>
<td style="width: 50%;">
<b>{{ $labels['seller'] }}</b><br>
{{ $seller['name'] }}<br>
{{ $seller['address'] }}<br>
@if ($seller['tax_number'] !== null)
{{ $labels['tax_number'] }}: {{ $seller['tax_number'] }}<br>
@endif
@if ($seller['eu_vat_number'] !== null)
{{ $labels['eu_vat_number'] }}: {{ $seller['eu_vat_number'] }}<br>
@endif
@if ($seller['bank_account'] !== null)
{{ $labels['bank_account'] }}: {{ $seller['bank_account'] }}<br>
@endif
@if ($seller['iban'] !== null)
{{ $labels['iban'] }}: {{ $seller['iban'] }}<br>
@endif
@if ($seller['swift'] !== null)
{{ $labels['swift'] }}: {{ $seller['swift'] }}
@endif
</td>
<td style="width: 50%;">
<b>{{ $labels['buyer'] }}</b><br>
{{ $buyer['name'] }}<br>
{{ $buyer['address'] }}<br>
@if ($buyer['tax_number'] !== null)
{{ $labels['tax_number'] }}: {{ $buyer['tax_number'] }}<br>
@endif
@if ($buyer['eu_vat_number'] !== null)
{{ $labels['eu_vat_number'] }}: {{ $buyer['eu_vat_number'] }}
@endif
</td>
</tr>
</table>

<p>
@if (! $preview)
<span class="nowrap">{{ $labels['issue_date'] }}: {{ $issueDate }}</span> &nbsp;
@endif
@if ($fulfillmentDate !== null)
<span class="nowrap">{{ $labels['fulfillment_date'] }}: {{ $fulfillmentDate }}</span> &nbsp;
@endif
@if ($dueDate !== null)
<span class="nowrap">{{ $labels['due_date'] }}: {{ $dueDate }}</span> &nbsp;
@endif
@if ($paymentMethod !== null)
<span class="nowrap">{{ $labels['payment_method'] }}: {{ $paymentMethod }}</span>
@endif
</p>

@if ($correction !== null)
<p>
@if ($correction['original'] !== null)
<span class="nowrap"><b>{{ $labels['original_document'] }}:</b> {{ $correction['original']['number'] }} ({{ $correction['original']['date'] }})</span> &nbsp;
@endif
@if ($correction['previous'] !== null)
<span class="nowrap"><b>{{ $labels['previous_document'] }}:</b> {{ $correction['previous']['number'] }} ({{ $correction['previous']['date'] }})</span> &nbsp;
@endif
<span class="nowrap">{{ $labels['modification_index'] }}: {{ $correction['index'] }}</span>
</p>
@if ($correction['header'] !== [] || $correction['lines'] !== [])
<h3>{{ $labels['changes'] }}</h3>
@if ($correction['header'] !== [])
<table class="items" style="width: 100%;">
<thead>
<tr>
<th>{{ $labels['changed_field'] }}</th>
<th>{{ $labels['before'] }}</th>
<th>{{ $labels['after'] }}</th>
</tr>
</thead>
<tbody>
@foreach ($correction['header'] as $row)
<tr>
<td>{{ $row['field'] }}</td>
<td>{{ $row['before'] }}</td>
<td>{{ $row['after'] }}</td>
</tr>
@endforeach
</tbody>
</table>
@endif
@if ($correction['lines'] !== [])
<table class="items" style="width: 100%; margin-top: 6px;">
<thead>
<tr>
<th>{{ $labels['line'] }}</th>
<th></th>
<th>{{ $labels['before'] }}</th>
<th>{{ $labels['after'] }}</th>
</tr>
</thead>
<tbody>
@foreach ($correction['lines'] as $row)
<tr>
<td class="r">{{ $row['index'] }}</td>
<td>{{ $row['change'] }}</td>
<td>{{ $row['before'] }}</td>
<td>{{ $row['after'] }}</td>
</tr>
@endforeach
</tbody>
</table>
@endif
@if ($correction['totals'] !== null)
<p class="muted">{{ $labels['difference'] }}: {{ $labels['net'] }} {{ $correction['totals']['net'] }}, {{ $labels['vat'] }} {{ $correction['totals']['vat'] }}, {{ $labels['gross'] }} {{ $correction['totals']['gross'] }}</p>
@endif
@endif
@endif

<table class="items">
<thead>
<tr>
<th>#</th>
<th>{{ $labels['description'] }}</th>
<th>{{ $labels['quantity'] }}</th>
<th>{{ $labels['unit'] }}</th>
<th>{{ $labels['unit_price'] }}</th>
<th>{{ $labels['net'] }}</th>
<th>{{ $labels['vat_rate'] }}</th>
<th>{{ $labels['vat'] }}</th>
<th>{{ $labels['gross'] }}</th>
</tr>
</thead>
<tbody>
@foreach ($lines as $line)
<tr>
<td class="r">{{ $line['index'] }}</td>
<td>{{ $line['description'] }}</td>
<td class="r">{{ $line['quantity'] }}</td>
<td>{{ $line['unit'] }}</td>
<td class="r">{{ $line['unit_price'] }}</td>
<td class="r">{{ $line['net'] }}</td>
<td class="r">{{ $line['vat_rate'] }}</td>
<td class="r">{{ $line['vat'] }}</td>
<td class="r">{{ $line['gross'] }}</td>
</tr>
@endforeach
</tbody>
</table>

<h3>{{ $labels['vat_summary'] }}</h3>
<table class="items" style="width: 70%;">
<thead>
<tr>
<th>{{ $labels['vat_rate'] }}</th>
<th>{{ $labels['net'] }}</th>
<th>{{ $labels['vat'] }}</th>
<th>{{ $labels['gross'] }}</th>
@if ($taxCurrency !== null)
<th>{{ $labels['vat_in_tax_currency'] }}</th>
@endif
</tr>
</thead>
<tbody>
@foreach ($summary as $row)
<tr>
<td class="r">{{ $row['vat_rate'] }}</td>
<td class="r">{{ $row['net'] }}</td>
<td class="r">{{ $row['vat'] }}</td>
<td class="r">{{ $row['gross'] }}</td>
@if ($taxCurrency !== null)
<td class="r">{{ $row['vat_tax_currency'] }}</td>
@endif
</tr>
@endforeach
</tbody>
</table>

<p class="total">{{ $labels['total'] }}: <span class="nowrap">{{ $totals['gross'] }}</span> ({{ $currency }})</p>

@if ($exchangeRate !== null)
<p><b>{{ $labels['exchange_rate'] }}:</b> <span class="nowrap">{{ $exchangeRate }}</span></p>
<p><b>{{ $labels['vat_total_in_tax_currency'] }}:</b> <span class="nowrap">{{ $taxTotal }}</span></p>
@endif

@if ($note !== null)
<p><b>{{ $labels['note'] }}:</b> {{ $note }}</p>
@endif

@foreach ($legalTexts as $text)
<p class="footer-note">{{ $text }}</p>
@endforeach

@if ($footerText !== null)
<p class="footer-note">{{ $footerText }}</p>
@endif
</body>
</html>
