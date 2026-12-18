@extends('layouts.app')
@section('title', __('Sale :number', ['number' => $sale->number]))

@section('content')
<x-page-header :title="__('Sale :number', ['number' => $sale->number])" :subtitle="$sale->store->name.' · '.$sale->sold_at->translatedFormat('D, '.\App\Services\Localization::dateTimePattern())" :back="route('sales.index')">
    <x-status-badge :status="$sale->status" class="text-sm"/>
    @can('returns.create')
        @if($refundable)
            <a href="{{ route('refunds.create', ['sale_id' => $sale->id]) }}" class="btn btn-primary"><x-icon name="arrow-path" class="w-4 h-4"/> {{ __('Refund') }}</a>
        @endif
    @endcan
    <button type="button" onclick="window.print()" class="btn btn-secondary no-print"><x-icon name="printer" class="w-4 h-4"/> {{ __('Print') }}</button>
</x-page-header>

<div class="grid lg:grid-cols-3 gap-5">
    <div class="lg:col-span-2 space-y-5">
        <x-card :padding="false">
            <div class="px-5 py-4 border-b border-slate-100 grid sm:grid-cols-4 gap-4 text-sm">
                <div><div class="text-xs text-muted">{{ __('Store') }}</div><div class="font-medium">{{ $sale->store->name }} <span class="text-muted">({{ $sale->store->code }})</span></div></div>
                <div><div class="text-xs text-muted">{{ __('Sold at') }}</div><div class="font-medium">{{ $sale->sold_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</div></div>
                <div><div class="text-xs text-muted">{{ __('Customer') }}</div><div class="font-medium">{{ $sale->customer_name ?: __('Walk-in') }}</div></div>
                <div><div class="text-xs text-muted">{{ __('Cashier') }}</div><div class="font-medium">{{ $sale->user?->name ?? __('—') }}</div></div>
                <div><div class="text-xs text-muted">{{ __('Channel') }}</div><div class="font-medium">{{ isset(\App\Http\Controllers\Sales\SaleController::CHANNELS[$sale->channel]) ? __(\App\Http\Controllers\Sales\SaleController::CHANNELS[$sale->channel]) : $sale->channel }}</div></div>
                @if($sale->external_ref)<div><div class="text-xs text-muted">{{ __('External ref') }}</div><div class="font-medium">{{ $sale->external_ref }}</div></div>@endif
                @if($sale->notes)<div class="sm:col-span-2"><div class="text-xs text-muted">{{ __('Notes') }}</div><div>{{ $sale->notes }}</div></div>@endif
            </div>
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Batch') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Disc %') }}</th><th class="num">{{ __('Tax %') }}</th><th class="num">{{ __('Line total') }}</th>@can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan<th class="num">{{ __('Refunded') }}</th></tr></thead>
                    <tbody>
                    @foreach($sale->lines as $line)
                        <tr>
                            <td>
                                <a href="{{ route('products.show', $line->product_id) }}" class="font-medium hover:text-primary">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</a>
                                <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }}</div>
                            </td>
                            <td class="text-muted">{{ $line->batch?->batch_number ?? __('—') }}</td>
                            <td class="num">@qty($line->qty) <span class="text-xs text-muted">{{ $line->product->unit?->code }}</span></td>
                            <td class="num">@money($line->unit_price)</td>
                            <td class="num text-muted">{{ qty($line->discount_percent) }}</td>
                            <td class="num text-muted">{{ qty($line->tax_percent) }}</td>
                            <td class="num font-medium">@money($line->line_total)</td>
                            @can('products.update_cost')<td class="num text-muted">@money($line->unit_cost)</td>@endcan
                            <td class="num">{{ $line->refunded_qty > 0 ? qty($line->refunded_qty) : __('—') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-4 border-t border-slate-100 flex justify-end">
                <dl class="w-72 text-sm space-y-1">
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Subtotal') }}</dt><dd>@money($sale->subtotal)</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Discount') }}</dt><dd>− @money($sale->discount)</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Tax') }}</dt><dd>@money($sale->tax)</dd></div>
                    <div class="flex justify-between text-base font-bold border-t border-slate-200 pt-2"><dt>{{ __('Total') }}</dt><dd>@money($sale->total)</dd></div>
                    @can('products.update_cost')
                        <div class="flex justify-between pt-2"><dt class="text-muted">{{ __('Cost of goods') }}</dt><dd>@money($sale->cost_total)</dd></div>
                        <div class="flex justify-between"><dt class="text-muted">{{ __('Gross margin') }}</dt><dd class="{{ $sale->total - $sale->cost_total < 0 ? 'text-rose-600' : 'text-emerald-700' }}">@money($sale->total - $sale->cost_total)
                            @if($sale->total > 0)<span class="text-xs text-muted">({{ number_format(($sale->total - $sale->cost_total) / $sale->total * 100, 1) }}%)</span>@endif</dd></div>
                    @endcan
                </dl>
            </div>
        </x-card>

        <x-card :title="__('Stock movements')" :padding="false">
            @if($movements->isEmpty())
                <x-empty-state :title="__('No movements')" :message="__('No line on this sale holds stock (kits and untracked items create no movements).')" icon="list"/>
            @else
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Batch') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Balance after') }}</th>@can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan<th>{{ __('Reason') }}</th></tr></thead>
                    <tbody>
                    @foreach($movements as $m)
                        <tr>
                            <td class="font-medium">{{ $m->product->name }}@if($m->variant) <span class="text-muted">· {{ $m->variant->name }}</span>@endif</td>
                            <td class="text-muted">{{ $m->batch?->batch_number ?? __('—') }}</td>
                            <td class="num text-rose-600">@qty($m->qty)</td>
                            <td class="num">@qty($m->balance_after)</td>
                            @can('products.update_cost')<td class="num text-muted">@money($m->unit_cost)</td>@endcan
                            <td class="text-muted">{{ $m->reason ?? __('—') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </x-card>
    </div>

    <div class="space-y-5">
        <x-card :title="__('Refunds')" :padding="false">
            @if($sale->refunds->isEmpty())
                <div class="p-5 text-sm text-muted">{{ __('No refunds against this sale.') }}</div>
            @else
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach($sale->refunds as $refund)
                    <li class="px-5 py-3 flex items-center justify-between gap-3">
                        <div>
                            <a href="{{ route('refunds.show', $refund) }}" class="font-medium text-primary hover:underline">{{ $refund->number }}</a>
                            <div class="text-xs text-muted">{{ $refund->refunded_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }} · {{ $refund->reason?->name ?? __('No reason') }} · {{ $refund->user?->name }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-medium">@money($refund->total)</div>
                            <x-status-badge :status="$refund->status"/>
                        </div>
                    </li>
                @endforeach
            </ul>
            @endif
        </x-card>
        <x-card :title="__('Receipt')">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-muted">{{ __('Number') }}</dt><dd class="font-mono">{{ $sale->number }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Lines') }}</dt><dd>{{ $sale->lines->count() }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Units') }}</dt><dd>@qty($sale->lines->sum('qty'))</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Recorded') }}</dt><dd>{{ $sale->created_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</dd></div>
            </dl>
        </x-card>
    </div>
</div>
@endsection
