@extends('layouts.app')
@section('title', __('Low stock'))

@section('content')
<x-page-header :title="__('Low stock')" :subtitle="__('Items at or below their reorder level, biggest deficit first (BR-REP-02).')">
    <a href="{{ route('alerts.low-stock.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('purchases.create')
        @if($storeId && $kpis['items'] > 0)
            {{-- FR-ALR-03: one draft purchase per preferred supplier for the selected store --}}
            <form method="post" action="{{ route('alerts.reorder-all') }}" class="inline" onsubmit="return confirm(@js(__('Create draft purchases for every low-stock item at this store, grouped by preferred supplier?')));">
                @csrf
                <input type="hidden" name="store_id" value="{{ $storeId }}">
                <button type="submit" class="btn btn-primary"><x-icon name="shopping-cart" class="w-4 h-4"/> {{ __('Reorder all') }}</button>
            </form>
        @else
            <span class="btn btn-primary opacity-50 cursor-not-allowed" title="{{ $storeId ? __('Nothing to reorder') : __('Pick one store to use Reorder all') }}"><x-icon name="shopping-cart" class="w-4 h-4"/> {{ __('Reorder all') }}</span>
        @endif
    @endcan
</x-page-header>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <x-kpi :label="__('Low-stock items')" :value="number_format($kpis['items'])" :hint="__('At or below reorder level')" icon="bell-alert" tone="warning"/>
    <x-kpi :label="__('Out of stock')" :value="number_format($kpis['out'])" :hint="__('On hand at or below zero')" icon="exclamation" tone="danger"/>
    <x-kpi :label="__('Units short')" :value="qty($kpis['short'])" :hint="__('Σ (reorder at − on hand)')" icon="arrow-down" tone="primary"/>
    <x-kpi :label="__('No preferred supplier')" :value="number_format($kpis['no_supplier'])" :hint="__('Skipped by Reorder all')" icon="building-storefront" tone="slate"/>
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
        <x-empty-state :title="__('No low-stock items')" :message="__('Every product is above its reorder level.')" icon="check-circle"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Location') }}</th>
                <th class="num">{{ __('On hand') }}</th>
                <th class="num">{{ __('Reorder at') }}</th>
                <th class="num">{{ __('Deficit') }}</th>
                <th class="num">{{ __('Reorder qty') }}</th>
                <th class="num">{{ __('Incoming') }}</th>
                <th class="num">{{ __('Suggested order') }}</th>
                <th>{{ __('Supplier') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($levels as $level)
                @php
                    $reorderAt = $level->effectiveReorderLevel();
                    $in = $incoming[\App\Http\Controllers\Stock\AvailableStockController::key($level)] ?? 0;
                    $suggested = \App\Http\Controllers\Stock\AlertController::suggestedQty($level, $incoming);
                @endphp
                <tr>
                    <td>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('products.show', $level->product_id) }}" class="font-medium hover:text-primary">{{ $level->product->name }}@if($level->variant) <span class="text-muted">· {{ $level->variant->name }}</span>@endif</a>
                            @if($level->on_hand <= 0)
                                <x-badge tone="danger">{{ __('Out of stock') }}</x-badge>
                            @else
                                <x-badge tone="warning">{{ __('Below threshold') }}</x-badge>
                            @endif
                        </div>
                        <div class="text-xs text-muted">{{ $level->variant?->sku ?? $level->product->sku }} · {{ $level->product->unit?->code }}</div>
                    </td>
                    <td class="text-muted whitespace-nowrap">{{ $level->store->name }}</td>
                    <td class="text-muted whitespace-nowrap">{{ $locations[$level->product_id.':'.$level->store_id] ?? __('—') }}</td>
                    <td class="num font-semibold {{ $level->on_hand <= 0 ? 'text-rose-600' : '' }}">@qty($level->on_hand)</td>
                    <td class="num text-muted">@qty($reorderAt)@if($level->reorder_level_override !== null) <span class="text-xs" title="{{ __('Store override') }}">*</span>@endif</td>
                    <td class="num text-rose-600 font-medium">@qty($level->on_hand - $reorderAt)</td>
                    <td class="num text-muted">@qty($level->product->reorder_quantity)</td>
                    <td class="num {{ $in > 0 ? 'text-sky-700' : 'text-muted' }}">@qty($in)</td>
                    <td class="num font-semibold text-primary">@qty($suggested)</td>
                    <td class="text-muted whitespace-nowrap">
                        @if($level->product->preferredSupplier)
                            {{ $level->product->preferredSupplier->name }}
                        @else
                            <span class="text-amber-600 text-xs">{{ __('No preferred supplier') }}</span>
                        @endif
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
