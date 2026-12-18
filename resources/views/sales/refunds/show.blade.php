@extends('layouts.app')
@section('title', __('Refund :number', ['number' => $refund->number]))

@section('content')
<x-page-header :title="__('Refund :number', ['number' => $refund->number])" :subtitle="$refund->store->name.' · '.$refund->refunded_at->translatedFormat('D, '.\App\Services\Localization::dateTimePattern())" :back="route('refunds.index')">
    <x-status-badge :status="$refund->status" class="text-sm"/>
    @can('returns.void')
        @if($refund->status === 'completed')
            <x-confirm-button :action="route('refunds.void', $refund)" :confirm="__('Void this refund? Restocked quantities will be taken out of stock again.')" class="btn btn-danger"><x-icon name="x" class="w-4 h-4"/> {{ __('Void refund') }}</x-confirm-button>
        @endif
    @endcan
</x-page-header>

@if($refund->status === 'voided')
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        {{ __('Voided :date by :user. Its restock movements have been reversed.', ['date' => $refund->voided_at?->translatedFormat(\App\Services\Localization::dateTimePattern()), 'user' => $voider?->name ?? __('unknown')]) }}
    </div>
@endif

<div class="grid lg:grid-cols-3 gap-5">
    <div class="lg:col-span-2 space-y-5">
        <x-card :padding="false">
            <div class="px-5 py-4 border-b border-slate-100 grid sm:grid-cols-4 gap-4 text-sm">
                <div><div class="text-xs text-muted">{{ __('Sale') }}</div><a href="{{ route('sales.show', $refund->sale_id) }}" class="font-medium text-primary hover:underline">{{ $refund->sale?->number }}</a></div>
                <div><div class="text-xs text-muted">{{ __('Store') }}</div><div class="font-medium">{{ $refund->store->name }}</div></div>
                <div><div class="text-xs text-muted">{{ __('Reason') }}</div><div class="font-medium">{{ $refund->reason?->name ?? __('—') }}</div></div>
                <div><div class="text-xs text-muted">{{ __('Processed by') }}</div><div class="font-medium">{{ $refund->user?->name ?? __('—') }}</div></div>
                @if($refund->notes)<div class="sm:col-span-4"><div class="text-xs text-muted">{{ __('Notes') }}</div><div>{{ $refund->notes }}</div></div>@endif
            </div>
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('Product') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Line total') }}</th>@can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan<th>{{ __('Restock') }}</th></tr></thead>
                    <tbody>
                    @foreach($refund->lines as $line)
                        <tr>
                            <td>
                                <div class="font-medium">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</div>
                                <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }}</div>
                            </td>
                            <td class="num">@qty($line->qty)</td>
                            <td class="num">@money($line->unit_price)</td>
                            <td class="num font-medium">@money($line->line_total)</td>
                            @can('products.update_cost')<td class="num text-muted">@money($line->unit_cost)</td>@endcan
                            <td>@if($line->restock)<x-badge tone="success">{{ __('Restocked') }}</x-badge>@else<x-badge tone="slate">{{ __('Not restocked') }}</x-badge>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-4 border-t border-slate-100 flex justify-end">
                <dl class="w-64 text-sm"><div class="flex justify-between text-base font-bold"><dt>{{ __('Refund total') }}</dt><dd>@money($refund->total)</dd></div></dl>
            </div>
        </x-card>

        <x-card :title="__('Stock movements')" :padding="false">
            @if($movements->isEmpty())
                <x-empty-state :title="__('No movements')" :message="__('No line on this refund was restocked.')" icon="list"/>
            @else
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('When') }}</th><th>{{ __('Type') }}</th><th>{{ __('Product') }}</th><th>{{ __('Batch') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Balance after') }}</th>@can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan<th>{{ __('Reason') }}</th></tr></thead>
                    <tbody>
                    @foreach($movements as $m)
                        <tr>
                            <td class="whitespace-nowrap text-muted">{{ $m->occurred_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</td>
                            <td><x-badge :tone="$m->qty > 0 ? 'success' : 'danger'">{{ $m->typeLabel() }}</x-badge></td>
                            <td class="font-medium">{{ $m->product->name }}@if($m->variant) <span class="text-muted">· {{ $m->variant->name }}</span>@endif</td>
                            <td class="text-muted">{{ $m->batch?->batch_number ?? __('—') }}</td>
                            <td class="num {{ $m->qty > 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ $m->qty > 0 ? '+' : '' }}@qty($m->qty)</td>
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
        <x-card :title="__('Original sale')">
            @if($refund->sale)
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-muted">{{ __('Number') }}</dt><dd><a href="{{ route('sales.show', $refund->sale) }}" class="text-primary hover:underline">{{ $refund->sale->number }}</a></dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Sold at') }}</dt><dd>{{ $refund->sale->sold_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Customer') }}</dt><dd>{{ $refund->sale->customer_name ?: __('Walk-in') }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Sale total') }}</dt><dd>@money($refund->sale->total)</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('This refund') }}</dt><dd>{{ __(':percent% of sale', ['percent' => $refund->sale->total > 0 ? number_format($refund->total / $refund->sale->total * 100, 1) : 0]) }}</dd></div>
            </dl>
            @endif
        </x-card>
    </div>
</div>
@endsection
