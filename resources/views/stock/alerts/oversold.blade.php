@extends('layouts.app')
@section('title', __('Oversold items'))

@section('content')
<x-page-header :title="__('Oversold items')" :subtitle="__('Items sold past recorded stock and now below zero, most oversold first (BR-REP-03).')">
    <a href="{{ route('alerts.oversold.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('products.adjust_stock')
        <a href="{{ route('adjustments.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New adjustment') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-2 gap-4">
    <x-kpi :label="__('Oversold items')" :value="number_format($kpis['items'])" :hint="__('On hand below zero')" icon="exclamation" tone="danger"/>
    <x-kpi :label="__('Units below zero')" :value="qty($kpis['units'])" :hint="__('Absorbed by the next receipt or In adjustment (FR-ALR-04)')" icon="arrow-down" tone="warning"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-56">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Store') }}</label>
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All my stores') }}</option>
                    @foreach(accessible_stores() as $s)
                        <option value="{{ $s->id }}" @selected($storeId == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-72">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Search') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Product or SKU…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($levels->isEmpty())
        <x-empty-state :title="__('Nothing oversold')" :message="__('No product is below zero at the selected store(s).')" icon="check-circle"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Product') }}</th>
                <th>{{ __('SKU') }}</th>
                <th>{{ __('Store') }}</th>
                <th class="num">{{ __('On hand') }}</th>
                <th class="num">{{ __('Oversold by') }}</th>
                <th>{{ __('Last movement') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach($levels as $level)
                <tr>
                    <td>
                        <a href="{{ route('products.show', $level->product_id) }}" class="font-medium hover:text-primary">{{ $level->product->name }}@if($level->variant) <span class="text-muted">· {{ $level->variant->name }}</span>@endif</a>
                        <div class="text-xs text-muted">{{ $level->product->unit?->code }}</div>
                    </td>
                    <td class="text-muted">{{ $level->variant?->sku ?? $level->product->sku }}</td>
                    <td class="text-muted whitespace-nowrap">{{ $level->store->name }}</td>
                    <td class="num font-semibold text-rose-600">@qty($level->on_hand)</td>
                    <td class="num"><x-badge tone="danger">@qty(abs($level->on_hand))</x-badge></td>
                    <td class="text-muted whitespace-nowrap text-xs">{{ $level->last_movement_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) ?? __('—') }}</td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('stock-activity.index', ['store_id' => $level->store_id, 'q' => $level->variant?->sku ?? $level->product->sku]) }}" class="btn btn-sm btn-ghost">{{ __('History') }}</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $levels->links() }}
    @endif
</x-card>
@endsection
