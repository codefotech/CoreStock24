@extends('layouts.app')
@section('title', __('Available stock'))

@section('content')
<x-page-header :title="__('Available stock')" :subtitle="__('Current balance per product and store. Levels appear after the first adjustment, purchase or sale.')">
    <a href="{{ route('available-stock.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('products.adjust_stock')
        <a href="{{ route('adjustments.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New adjustment') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <x-kpi :label="__('Items')" :value="number_format($kpis['items'])" :hint="__('Product × store rows')" icon="cube" tone="primary"/>
    <x-kpi :label="__('Units in stock')" :value="qty($kpis['units'])" :hint="__('Rows with positive on hand')" icon="archive-box" tone="success"/>
    @can('products.update_cost')
        <x-kpi :label="__('Stock value (at cost)')" :value="money($kpis['value'])" :hint="__('Σ on hand × average cost')" icon="currency" tone="violet"/>
    @else
        <x-kpi :label="__('Stores')" :value="$storeId ? 1 : count(accessible_stores())" icon="store" tone="violet"/>
    @endcan
    <x-kpi :label="__('Out of stock')" :value="number_format($kpis['out'])" :hint="__('On hand at or below zero')" icon="exclamation" tone="danger" :href="route('available-stock.index', ['store_id' => $storeId ?: '', 'status' => 'out'])"/>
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
            <div class="w-44">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Status') }}</label>
                <select name="status" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    @foreach(['in_stock' => __('In stock'), 'low' => __('Low'), 'out' => __('Out of stock'), 'negative' => __('Below zero')] as $k => $label)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-72">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Search') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Product, SKU or barcode…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($levels->isEmpty())
        <x-empty-state :title="__('No stock levels')" :message="__('Nothing matches these filters. Levels are created by the first adjustment, purchase or sale at a store.')" icon="archive-box"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Location') }}</th>
                <th class="num">{{ __('On hand') }}</th>
                <th class="num">{{ __('Reserved') }}</th>
                <th class="num">{{ __('Available') }}</th>
                @can('products.update_cost')<th class="num">{{ __('Avg cost') }}</th>@endcan
                <th class="num">{{ __('Reorder at') }}</th>
                <th class="num">{{ __('Incoming') }}</th>
                <th>{{ __('Last change') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($levels as $level)
                @php
                    $reorderAt = $level->effectiveReorderLevel();
                    $in = $incoming[\App\Http\Controllers\Stock\AvailableStockController::key($level)] ?? 0;
                @endphp
                <tr>
                    <td>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('products.show', $level->product_id) }}" class="font-medium hover:text-primary">{{ $level->product->name }}@if($level->variant) <span class="text-muted">· {{ $level->variant->name }}</span>@endif</a>
                            @if($level->isOversold())
                                <x-badge tone="danger">{{ __('Below zero') }}</x-badge>
                            @elseif($level->isLow())
                                <x-badge tone="warning">{{ __('Low') }}</x-badge>
                            @endif
                        </div>
                        <div class="text-xs text-muted">{{ $level->variant?->sku ?? $level->product->sku }} · {{ $level->product->unit?->code }}</div>
                    </td>
                    <td class="text-muted whitespace-nowrap">{{ $level->store->name }}</td>
                    <td class="text-muted whitespace-nowrap">{{ $locations[$level->product_id.':'.$level->store_id] ?? __('—') }}</td>
                    <td class="num font-semibold {{ $level->on_hand < 0 ? 'text-rose-600' : ($level->on_hand == 0 ? 'text-muted' : '') }}">@qty($level->on_hand)</td>
                    <td class="num text-muted">@qty($level->reserved)</td>
                    <td class="num">@qty($level->available)</td>
                    @can('products.update_cost')<td class="num text-muted">@money($level->avg_cost)</td>@endcan
                    <td class="num">
                        @can('products.update')
                            <form method="post" action="{{ route('available-stock.reorder', $level) }}" class="flex items-center justify-end gap-1" title="{{ __('Store override; leave blank to use the product level (:level)', ['level' => qty($level->product->reorder_level)]) }}">
                                @csrf @method('PATCH')
                                <input type="number" step="0.0001" min="0" name="reorder_level_override"
                                       value="{{ $level->reorder_level_override !== null ? (float) $level->reorder_level_override + 0 : '' }}"
                                       placeholder="{{ qty($level->product->reorder_level) }}"
                                       class="form-input form-input-sm w-24 text-right {{ $level->reorder_level_override !== null ? 'border-primary-300 bg-primary-50' : '' }}">
                                <button type="submit" class="btn btn-sm btn-ghost" title="{{ __('Save reorder level') }}"><x-icon name="check" class="w-4 h-4"/></button>
                            </form>
                        @else
                            @qty($reorderAt)
                        @endcan
                    </td>
                    <td class="num {{ $in > 0 ? 'text-sky-700' : 'text-muted' }}">@qty($in)</td>
                    <td class="text-muted whitespace-nowrap text-xs">{{ $level->last_movement_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) ?? __('—') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $levels->links() }}
    @endif
</x-card>
@endsection
