<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Count sheet :number', ['number' => $take->number]) }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: Inter, Arial, Helvetica, sans-serif; color: #0A2540; font-size: 12px; margin: 0; padding: 20px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .meta { color: #5B6B82; margin-bottom: 14px; }
        .meta span { margin-right: 18px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #CBD5E1; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #F5F8FC; font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #5B6B82; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
        td.blank { min-width: 90px; }
        .muted { color: #5B6B82; font-size: 11px; }
        .mono { font-family: Consolas, Menlo, monospace; }
        .footer { margin-top: 24px; display: flex; gap: 40px; }
        .footer div { flex: 1; border-top: 1px solid #0A2540; padding-top: 6px; font-size: 11px; color: #5B6B82; }
        .toolbar { margin-bottom: 14px; }
        .toolbar a, .toolbar button { font: inherit; padding: 6px 12px; border: 1px solid #CBD5E1; border-radius: 6px; background: #fff; color: #0A2540; text-decoration: none; cursor: pointer; margin-right: 6px; }
        @media print { .toolbar { display: none; } body { padding: 0; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
<div class="toolbar">
    <button onclick="window.print()">{{ __('Print') }}</button>
    <a href="{{ route('stock-takes.print', [$take, 'blind' => $blind ? null : 1]) }}">{{ $blind ? __('Show expected quantities') : __('Blind sheet (hide expected)') }}</a>
    <a href="{{ route('stock-takes.show', $take) }}">{{ __('Back to stock take') }}</a>
</div>

<img src="{{ asset('images/brand/logo-horizontal-light.svg') }}" alt="CoreStock24" style="height:32px;width:auto;margin-bottom:8px">
<h1>{{ __('Count sheet :number', ['number' => $take->number]) }}{{ $take->name ? ' — '.$take->name : '' }}</h1>
<div class="meta">
    <span><strong>{{ __('Store:') }}</strong> {{ $take->store->name }} ({{ $take->store->code }})</span>
    <span><strong>{{ __('Date:') }}</strong> {{ $take->take_date->translatedFormat(\App\Services\Localization::datePattern()) }}</span>
    <span><strong>{{ __('Scope:') }}</strong> {{ $take->scope_type === 'category' ? __('Category') : ($take->scope_type === 'location' ? __('Location: :location', ['location' => $take->scope_location]) : __('Full store')) }}</span>
    <span><strong>{{ __('Lines:') }}</strong> {{ $take->lines->count() }}</span>
    <span><strong>{{ __('Printed:') }}</strong> {{ now()->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span>
    @if($blind)<span><strong>{{ __('Blind count') }}</strong> — {{ __('expected quantities hidden') }}</span>@endif
</div>

<table>
    <thead>
    <tr>
        <th style="width:30px">#</th>
        <th>{{ __('Product') }}</th>
        <th>{{ __('SKU / barcode') }}</th>
        <th>{{ __('Batch') }}</th>
        <th>{{ __('Location') }}</th>
        <th>{{ __('Unit') }}</th>
        @unless($blind)<th class="num">{{ __('Expected') }}</th>@endunless
        <th class="num blank">{{ __('Counted') }}</th>
        <th style="width:160px">{{ __('Notes') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($take->lines as $line)
        <tr>
            <td class="muted">{{ $loop->iteration }}</td>
            <td>{{ $line->product->name }}@if($line->variant) <span class="muted">· {{ $line->variant->name }}</span>@endif</td>
            <td class="mono">{{ $line->variant?->sku ?? $line->product->sku }}@if($line->product->barcode)<br><span class="muted">{{ $line->product->barcode }}</span>@endif</td>
            <td class="mono">{{ $line->batch?->batch_number ?? '' }}@if($line->batch?->expires_at)<br><span class="muted">{{ __('exp :date', ['date' => $line->batch->expires_at->translatedFormat(\App\Services\Localization::datePattern())]) }}</span>@endif</td>
            <td>{{ $line->location }}</td>
            <td>{{ $line->product->unit?->code }}</td>
            @unless($blind)<td class="num">{{ qty($line->expected_qty) }}</td>@endunless
            <td class="num blank">{{ $take->isDraft() ? ($line->counted_qty !== null ? qty($line->counted_qty) : '') : ($line->counted_qty !== null ? qty($line->counted_qty) : __('—')) }}</td>
            <td>{{ $line->notes }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<div class="footer">
    <div>{{ __('Counted by') }}</div>
    <div>{{ __('Checked by') }}</div>
    <div>{{ __('Date / time') }}</div>
</div>
</body>
</html>
