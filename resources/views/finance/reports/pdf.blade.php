<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $meta[0] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111827; }
        h1 { font-size: 16px; margin: 0; color: #4f46e5; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { text-align: left; font-size: 9px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 5px 4px; }
        td { padding: 4px; border-bottom: 1px solid #f3f4f6; }
        tfoot td { font-weight: bold; border-top: 1px solid #111827; }
        .num { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ $company['company_name'] }} · {{ $meta[0] }}</h1>
    <p class="muted">{{ $meta[1] }}. Generated {{ now()->format('d M Y H:i') }} by {{ auth()->user()->name }}. Amounts in TZS, calculated from the general ledger.</p>
    @include('finance.reports.body', ['pdf' => true])
</body>
</html>
