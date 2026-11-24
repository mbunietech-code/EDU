<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
        .brand { font-size: 20px; font-weight: bold; color: #4f46e5; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 10px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #e5e7eb; padding: 6px 4px; }
        td { padding: 6px 4px; border-bottom: 1px solid #f3f4f6; }
        .num { text-align: right; }
        .total td { font-weight: bold; border-top: 1px solid #111827; }
        .box { border: 1px solid #e5e7eb; padding: 10px; }
    </style>
</head>
<body>
<table>
    <tr>
        <td style="border:0">
            <div class="brand">{{ $company['company_name'] }}</div>
            <div class="muted">{{ $company['company_address'] }}</div>
            @if ($company['company_tin'])<div class="muted">TIN {{ $company['company_tin'] }} @if ($company['company_vrn']) · VRN {{ $company['company_vrn'] }} @endif</div>@endif
        </td>
        <td style="border:0" class="num">
            <div style="font-size:18px;font-weight:bold">INVOICE</div>
            <div>{{ $invoice->number }}</div>
            <div class="muted">Issued {{ $invoice->issue_date->format('d M Y') }} · Due {{ $invoice->due_date->format('d M Y') }}</div>
        </td>
    </tr>
</table>
<br>
<div class="box">
    <div class="muted">Bill to</div>
    <strong>{{ $invoice->customer->name }}</strong><br>
    {{ $invoice->customer->address }} {{ $invoice->customer->email }} {{ $invoice->customer->phone }}
    @if ($invoice->customer->tin)<br>TIN {{ $invoice->customer->tin }}@endif
</div>
<br>
<table>
    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th class="num">VAT</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach ($invoice->lines as $l)
        <tr><td>{{ $l->description }}</td><td class="num">{{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}</td><td class="num">{{ number_format($l->unit_price, 2) }}</td><td class="num">{{ number_format($l->tax_amount, 2) }}</td><td class="num">{{ number_format($l->line_total, 2) }}</td></tr>
    @endforeach
    <tr><td colspan="4" class="num">Subtotal</td><td class="num">{{ number_format($invoice->subtotal, 2) }}</td></tr>
    <tr><td colspan="4" class="num">VAT</td><td class="num">{{ number_format($invoice->tax_total, 2) }}</td></tr>
    <tr class="total"><td colspan="4" class="num">Total (TZS)</td><td class="num">{{ number_format($invoice->total, 2) }}</td></tr>
    <tr><td colspan="4" class="num">Paid</td><td class="num">{{ number_format($invoice->amount_paid, 2) }}</td></tr>
    <tr class="total"><td colspan="4" class="num">Balance due</td><td class="num">{{ number_format($invoice->balance(), 2) }}</td></tr>
    </tbody>
</table>
<br>
@if ($invoice->notes)<p>{{ $invoice->notes }}</p>@endif
<p class="muted">{{ $company['invoice_terms'] }}</p>
</body>
</html>
