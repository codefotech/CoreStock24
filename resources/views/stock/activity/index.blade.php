@extends('layouts.app')
@section('title', __('Stock activity'))

@section('content')
<x-page-header :title="__('Stock activity')" :subtitle="__('The stock ledger: every quantity change, append-only and never edited (FR-LED-01).')">
    <a href="{{ route('stock-activity.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
</x-page-header>

<div class="grid grid-cols-3 gap-4">
    <x-kpi :label="__('Movements')" :value="number_format($totals->movements)" :hint="__('In the filtered range')" icon="list" tone="primary"/>
    <x-kpi :label="__('Units in')" :value="qty($totals->units_in)" icon="arrow-down" tone="success"/>
    <x-kpi :label="__('Units out')" :value="qty($totals->units_out)" icon="arrow-up" tone="danger"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-52">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Store') }}</label>
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All my stores') }}</option>
                    @foreach(accessible_stores() as $s)
                        <option value="{{ $s->id }}" @selected($storeId == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-44">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Type') }}</label>
                <select name="type" class="form-select">
                    <option value="">{{ __('All types') }}</option>
                    @foreach($types as $k => $label)
                        <option value="{{ $k }}" @selected(request('type') === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-40">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('From') }}</label>
                <input type="date" name="from" value="{{ request('from') }}" class="form-input">
            </div>
            <div class="w-40">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('To') }}</label>
                <input type="date" name="to" value="{{ request('to') }}" class="form-input">
            </div>
            <div class="w-64">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Search') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Product, SKU or reference no…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($movements->isEmpty())
        <x-empty-state :title="__('No movements')" :message="__('No stock movements match these filters.')" icon="list"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Time') }}</th>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Batch') }}</th>
                <th>{{ __('Type') }}</th>
                <th class="num">{{ __('Qty') }}</th>
                <th class="num">{{ __('Balance after') }}</th>
                @can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan
                <th>{{ __('Reference') }}</th>
                <th>{{ __('User') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($movements as $m)
                @php
                    $tone = match($m->type) {
                        'opening' => 'info', 'adjustment' => 'violet', 'purchase' => 'success', 'purchase_return' => 'warning',
                        'sale' => 'primary', 'return' => 'success', 'transfer_out' => 'warning', 'transfer_in' => 'info', default => 'slate',
                    };
                @endphp
                <tr>
                    <td class="whitespace-nowrap text-xs text-muted">{{ $m->occurred_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</td>
                    <td>
                        <a href="{{ route('products.show', $m->product_id) }}" class="font-medium hover:text-primary">{{ $m->product->name }}@if($m->variant) <span class="text-muted">· {{ $m->variant->name }}</span>@endif</a>
                        <div class="text-xs text-muted">{{ $m->variant?->sku ?? $m->product->sku }}</div>
                    </td>
                    <td class="text-muted whitespace-nowrap">{{ $m->store->name }}</td>
                    <td class="text-muted">{{ $m->batch?->batch_number ?? __('—') }}</td>
                    <td><x-badge :tone="$tone">{{ $types[$m->type] ?? $m->typeLabel() }}</x-badge></td>
                    <td class="num font-semibold {{ $m->qty < 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $m->qty > 0 ? '+' : '' }}@qty($m->qty)</td>
                    <td class="num {{ $m->balance_after < 0 ? 'text-rose-600' : '' }}">@qty($m->balance_after)</td>
                    @can('products.update_cost')<td class="num text-muted">@money($m->unit_cost)</td>@endcan
                    <td>
                        @if($m->reference_number)
                            @if($url = $m->referenceUrl())
                                <a href="{{ $url }}" class="text-primary hover:underline font-medium">{{ $m->reference_number }}</a>
                            @else
                                {{ $m->reference_number }}
                            @endif
                        @else
                            <span class="text-muted">{{ __('—') }}</span>
                        @endif
                        @if($m->reason)<div class="text-xs text-muted">{{ $m->reason }}</div>@endif
                    </td>
                    <td class="text-muted whitespace-nowrap">{{ $m->user?->name ?? __('—') }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot>
            <tr class="bg-slate-50 text-sm font-semibold">
                <td colspan="5" class="px-4 py-3">{{ __('Totals for the whole filtered list: :count movements', ['count' => number_format($totals->movements)]) }}</td>
                <td class="num px-4 py-3"><span class="text-emerald-600">+@qty($totals->units_in)</span> / <span class="text-rose-600">−@qty($totals->units_out)</span></td>
                <td colspan="{{ auth()->user()->can('products.update_cost') ? 4 : 3 }}"></td>
            </tr>
            </tfoot>
        </table>
    </div>
    {{ $movements->links() }}
    @endif
</x-card>
@endsection
