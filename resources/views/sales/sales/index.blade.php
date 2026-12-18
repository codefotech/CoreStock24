@extends('layouts.app')
@section('title', __('Sales'))

@section('content')
<x-page-header :title="__('Sales')" :subtitle="__('Receipts rung up at the counter or posted by the POS through the API.')">
    <a href="{{ route('sales.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('sales.create')
        <a href="{{ route('sales.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New sale') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <x-kpi :label="__('Sales today')" :value="money($kpis['today_total'])" :hint="__(':count receipts', ['count' => $kpis['today_count']])" icon="receipt" tone="primary"/>
    <x-kpi :label="__('Period total')" :value="money($kpis['period_total'])" :hint="__(':count completed sales in the filtered period', ['count' => $kpis['period_count']])" icon="currency" tone="success"/>
    @can('products.update_cost')
        <x-kpi :label="__('Period gross margin')" :value="money($kpis['period_margin'])" :hint="$kpis['period_total'] > 0 ? __(':percent% of revenue', ['percent' => number_format($kpis['period_margin'] / $kpis['period_total'] * 100, 1)]) : null" icon="chart-bar" tone="violet"/>
    @endcan
    <x-kpi :label="__('Average receipt')" :value="money($kpis['period_count'] ? $kpis['period_total'] / $kpis['period_count'] : 0)" icon="banknotes" tone="info"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-56"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number, customer, POS ref…') }}" class="form-input"></div>
            <div class="w-52">
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All my stores') }}</option>
                    @foreach(accessible_stores() as $s)<option value="{{ $s->id }}" @selected(request('store_id') == $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div><input type="date" name="from" value="{{ request('from') }}" class="form-input" title="{{ __('From') }}"></div>
            <div><input type="date" name="to" value="{{ request('to') }}" class="form-input" title="{{ __('To') }}"></div>
            <div class="w-36">
                <select name="channel" class="form-select">
                    <option value="">{{ __('All channels') }}</option>
                    @foreach($channels as $k => $label)<option value="{{ $k }}" @selected(request('channel') === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="w-36">
                <select name="status" class="form-select">
                    <option value="">{{ __('Any status') }}</option>
                    <option value="completed" @selected(request('status') === 'completed')>{{ __('Completed') }}</option>
                    <option value="voided" @selected(request('status') === 'voided')>{{ __('Voided') }}</option>
                </select>
            </div>
        </x-filter-bar>
    </div>

    @if($sales->isEmpty())
        <x-empty-state :title="__('No sales found')" :message="__('Ring up a sale at the counter or post one through the API.')" icon="receipt">
            @can('sales.create')<a href="{{ route('sales.create') }}" class="btn btn-primary">{{ __('New sale') }}</a>@endcan
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Time') }}</th><th>{{ __('Store') }}</th><th>{{ __('Customer') }}</th><th>{{ __('Channel') }}</th><th class="num">{{ __('Items') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
            <tbody>
            @foreach($sales as $sale)
                <tr>
                    <td><a href="{{ route('sales.show', $sale) }}" class="font-medium text-primary hover:underline">{{ $sale->number }}</a>
                        @if($sale->external_ref)<div class="text-xs text-muted">{{ $sale->external_ref }}</div>@endif</td>
                    <td class="whitespace-nowrap">{{ $sale->sold_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</td>
                    <td class="text-muted">{{ $sale->store->name }}</td>
                    <td>{{ $sale->customer_name ?: __('—') }}</td>
                    <td><x-badge :tone="$sale->channel === 'api' ? 'info' : ($sale->channel === 'online' ? 'violet' : 'slate')">{{ $channels[$sale->channel] ?? $sale->channel }}</x-badge></td>
                    <td class="num">{{ $sale->lines_count }}</td>
                    <td class="num font-medium">@money($sale->total)</td>
                    <td><x-status-badge :status="$sale->status"/></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $sales->links() }}
    @endif
</x-card>
@endsection
