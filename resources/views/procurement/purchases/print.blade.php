<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Purchase order :number', ['number' => $purchase->number]) }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: Inter, ui-sans-serif, system-ui, sans-serif; color: #0A2540; }
        @media print { .no-print { display: none !important; } body { margin: 0; } @page { margin: 14mm; } }
    </style>
</head>
<body class="bg-slate-100 print:bg-white">
<div class="no-print max-w-4xl mx-auto px-6 pt-6 flex justify-end gap-2">
    <a href="{{ route('purchases.show', $purchase) }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold">{{ __('Back') }}</a>
    <button onclick="window.print()" class="rounded-lg bg-blue-600 text-white px-3 py-2 text-sm font-semibold">{{ __('Print') }}</button>
</div>
<div class="max-w-4xl mx-auto bg-white my-6 p-10 shadow print:shadow-none print:my-0 print:p-0 text-sm">
    <div class="flex justify-between items-start gap-6 border-b border-slate-200 pb-6">
        <div>
            <img src="{{ asset('images/brand/logo-horizontal-light.svg') }}" alt="CoreStock24" class="h-9 w-auto mb-3">
            <div class="text-2xl font-bold">{{ $company }}</div>
            @if($companyAddress)<div class="text-slate-500 whitespace-pre-line">{{ $companyAddress }}</div>@endif
            <div class="mt-3 text-slate-500">{{ __('Deliver to') }}</div>
            <div class="font-semibold">{{ $purchase->store?->name }}</div>
            @if($purchase->store?->address)<div class="text-slate-500 whitespace-pre-line">{{ $purchase->store->address }}</div>@endif
            @if($purchase->store?->phone)<div class="text-slate-500">{{ $purchase->store->phone }}</div>@endif
        </div>
        <div class="text-right">
            <div class="text-xs uppercase tracking-widest text-slate-400">{{ __('Purchase order') }}</div>
            <div class="text-xl font-bold font-mono">{{ $purchase->number }}</div>
            <table class="mt-3 ml-auto text-xs">
                <tr><td class="pr-3 text-slate-500 text-right">{{ __('Date') }}</td><td class="font-medium">{{ $purchase->purchase_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td></tr>
                <tr><td class="pr-3 text-slate-500 text-right">{{ __('Due') }}</td><td class="font-medium">{{ $purchase->due_date?->translatedFormat(\App\Services\Localization::datePattern()) ?? '—' }}</td></tr>
                <tr><td class="pr-3 text-slate-500 text-right">{{ __('Status') }}</td><td class="font-medium">{{ __(\App\Models\Purchase::STATUSES[$purchase->status] ?? $purchase->status) }}</td></tr>
                @if($purchase->supplier_invoice_number)<tr><td class="pr-3 text-slate-500 text-right">{{ __('Supplier invoice') }}</td><td class="font-medium">{{ $purchase->supplier_invoice_number }}</td></tr>@endif
                <tr><td class="pr-3 text-slate-500 text-right">{{ __('Currency') }}</td><td class="font-medium">{{ $purchase->currency_code }}@if((float) $purchase->exchange_rate_to_base != 1) {{ __('(rate :rate)', ['rate' => rtrim(rtrim(number_format($purchase->exchange_rate_to_base, 6), '0'), '.')]) }}@endif</td></tr>
            </table>
        </div>
    </div>

    <div class="py-5 grid grid-cols-2 gap-6">
        <div>
            <div class="text-xs uppercase tracking-widest text-slate-400">{{ __('Supplier') }}</div>
            <div class="font-semibold text-base">{{ $purchase->supplier?->name }}</div>
            @if($purchase->supplier?->business_name)<div>{{ $purchase->supplier->business_name }}</div>@endif
            @php($s = $purchase->supplier)
            @php($addr = array_filter([$s?->address_line1, $s?->address_line2, trim(($s?->city ?? '').' '.($s?->postal_code ?? '')), $s?->state, $s?->country_code]))
            @if($addr)<div class="text-slate-500">{{ implode(', ', $addr) }}</div>@endif
            @if($s?->contact_person)<div class="text-slate-500">{{ __('Attn: :name', ['name' => $s->contact_person]) }}</div>@endif
            @if($s?->phone)<div class="text-slate-500">{{ $s->phone }}</div>@endif
            @if($s?->email)<div class="text-slate-500">{{ $s->email }}</div>@endif
            @if($s?->gstin)<div class="text-slate-500">{{ __('Tax no. :number', ['number' => $s->gstin]) }}</div>@endif
        </div>
        <div>
            <div class="text-xs uppercase tracking-widest text-slate-400">{{ __('Terms') }}</div>
            <div>{{ $s?->payment_terms_days > 0 ? __('Net :days days', ['days' => $s->payment_terms_days]) : __('Due on receipt') }}</div>
            @if($purchase->notes)<div class="mt-2 text-xs uppercase tracking-widest text-slate-400">{{ __('Notes') }}</div><div class="whitespace-pre-line">{{ $purchase->notes }}</div>@endif
        </div>
    </div>

    <table class="w-full border-collapse">
        <thead>
            <tr class="bg-slate-100 text-xs uppercase tracking-wide text-slate-500">
                <th class="text-left px-3 py-2">#</th>
                <th class="text-left px-3 py-2">{{ __('Item') }}</th>
                <th class="text-right px-3 py-2">{{ __('Qty') }}</th>
                <th class="text-left px-3 py-2">{{ __('Unit') }}</th>
                <th class="text-right px-3 py-2">{{ __('Unit cost') }}</th>
                <th class="text-right px-3 py-2">{{ __('Disc %') }}</th>
                <th class="text-right px-3 py-2">{{ __('Tax %') }}</th>
                <th class="text-right px-3 py-2">{{ __('Line total') }}</th>
            </tr>
        </thead>
        <tbody>
        @foreach($purchase->lines as $i => $line)
            <tr class="border-b border-slate-100">
                <td class="px-3 py-2 text-slate-400">{{ $i + 1 }}</td>
                <td class="px-3 py-2">
                    <div class="font-medium">{{ $line->product?->name }}@if($line->variant) — {{ $line->variant->name }}@endif</div>
                    <div class="text-xs text-slate-500">{{ $line->variant?->sku ?? $line->product?->sku }}@if($line->product?->supplier_sku) · {{ __('Supplier SKU :sku', ['sku' => $line->product->supplier_sku]) }}@endif @if($line->batch_number)· {{ __('Batch :batch', ['batch' => $line->batch_number]) }}@endif</div>
                </td>
                <td class="px-3 py-2 text-right tabular-nums">{{ qty($line->qty) }}</td>
                <td class="px-3 py-2">{{ $line->unit?->code ?? $line->product?->unit?->code }}</td>
                <td class="px-3 py-2 text-right tabular-nums">{{ money($line->unit_cost, false) }}</td>
                <td class="px-3 py-2 text-right tabular-nums">{{ (float) $line->discount_percent > 0 ? qty($line->discount_percent) : '—' }}</td>
                <td class="px-3 py-2 text-right tabular-nums">{{ (float) $line->tax_percent > 0 ? qty($line->tax_percent) : '—' }}</td>
                <td class="px-3 py-2 text-right tabular-nums font-medium">{{ money($line->line_total, false) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="flex justify-end mt-5">
        <table class="text-sm w-72">
            <tr><td class="py-1 text-slate-500">{{ __('Subtotal') }}</td><td class="py-1 text-right tabular-nums">{{ money($purchase->subtotal, false) }}</td></tr>
            <tr><td class="py-1 text-slate-500">{{ __('Discount') }}</td><td class="py-1 text-right tabular-nums">− {{ money($purchase->discount, false) }}</td></tr>
            <tr><td class="py-1 text-slate-500">{{ __('Tax') }}</td><td class="py-1 text-right tabular-nums">{{ money($purchase->tax, false) }}</td></tr>
            <tr class="border-t border-slate-300 text-base font-bold"><td class="py-2">{{ __('Total (:currency)', ['currency' => config('corestock.base_currency')]) }}</td><td class="py-2 text-right tabular-nums">{{ money($purchase->total) }}</td></tr>
        </table>
    </div>

    <div class="mt-12 grid grid-cols-2 gap-10 text-xs text-slate-500">
        <div class="border-t border-slate-300 pt-2">{{ __('Prepared by: :name', ['name' => $purchase->creator?->name]) }}</div>
        <div class="border-t border-slate-300 pt-2">{{ __('Authorised signature') }}</div>
    </div>
    <div class="mt-8 text-center text-xs text-slate-400">{{ __('Generated by CoreStock24') }} · {{ now()->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</div>
</div>
</body>
</html>
