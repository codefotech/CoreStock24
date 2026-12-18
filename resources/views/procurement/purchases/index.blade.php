@extends('layouts.app')
@section('title', __('Purchases'))

@section('content')
<x-page-header :title="__('Purchases')" :subtitle="__('Purchase orders, goods receipts and the payables they create.')">
    <a href="{{ route('purchases.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('purchases.create')
        <a href="{{ route('purchases.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New purchase') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-kpi :label="__('Total purchases')" :value="money($kpi['total'])" :hint="__('Submitted and received, matching filter')" icon="shopping-cart"/>
    <x-kpi :label="__('Purchases')" :value="number_format($kpi['count'])" :hint="__('Documents matching filter')" icon="document-text" tone="info"/>
    <x-kpi :label="__('Paid')" :value="money($kpi['paid'])" :hint="__('Allocated supplier payments')" icon="check-circle" tone="success"/>
    <x-kpi :label="__('Outstanding')" :value="money($kpi['outstanding'])" :hint="__('Balance due on received purchases')" icon="banknotes" :tone="$kpi['outstanding'] > 0 ? 'warning' : 'slate'"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-56"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number or supplier invoice…') }}" class="form-input"></div>
            <div class="w-44">
                <select name="status" class="form-select">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach(\App\Models\Purchase::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected(request('status') === $key)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-52">
                <select name="supplier_id" class="form-select">
                    <option value="">{{ __('All suppliers') }}</option>
                    @foreach($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('supplier_id') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-48">
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All stores') }}</option>
                    @foreach(accessible_stores() as $store)
                        <option value="{{ $store->id }}" @selected((string) request('store_id') === (string) $store->id)>{{ $store->name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label class="block text-xs text-muted mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-input"></div>
            <div><label class="block text-xs text-muted mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-input"></div>
        </x-filter-bar>
    </div>

    @if($purchases->isEmpty())
        <x-empty-state :title="__('No purchases found')" :message="__('Create a purchase to order stock from a supplier.')" icon="shopping-cart">
            @can('purchases.create')<a href="{{ route('purchases.create') }}" class="btn btn-primary">{{ __('New purchase') }}</a>@endcan
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr>
                <th>{{ __('Number') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Store') }}</th><th>{{ __('Date') }}</th><th>{{ __('Due') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Balance') }}</th><th>{{ __('Status') }}</th><th class="w-40"></th>
            </tr></thead>
            <tbody>
            @foreach($purchases as $purchase)
                <tr>
                    <td>
                        <a href="{{ route('purchases.show', $purchase) }}" class="font-mono text-xs text-primary hover:underline">{{ $purchase->number }}</a>
                        @if($purchase->supplier_invoice_number)<div class="text-xs text-muted">{{ __('Inv. :number', ['number' => $purchase->supplier_invoice_number]) }}</div>@endif
                    </td>
                    <td><a href="{{ route('suppliers.show', $purchase->supplier_id) }}" class="font-medium hover:text-primary">{{ $purchase->supplier?->name }}</a></td>
                    <td>{{ $purchase->store?->name }}</td>
                    <td class="whitespace-nowrap">{{ $purchase->purchase_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                    <td class="whitespace-nowrap">
                        {{ $purchase->due_date?->translatedFormat(\App\Services\Localization::datePattern()) ?? '—' }}
                        @if($purchase->isOverdue())<x-status-badge status="overdue" class="ml-1"/>@endif
                    </td>
                    <td class="num">@money($purchase->total, true, $purchase->currency_code, false)</td>
                    <td class="num font-medium {{ (float) $purchase->balance < 0 ? 'text-emerald-700' : '' }}">{{ $purchase->isReceived() ? money($purchase->balance) : '—' }}</td>
                    <td><x-status-badge :status="$purchase->status"/></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-sm btn-ghost" title="{{ __('View') }}"><x-icon name="eye" class="w-4 h-4"/></a>
                        @if($purchase->isReceived())
                            @can('purchase_returns.manage')<a href="{{ route('purchase-returns.create', ['purchase_id' => $purchase->id]) }}" class="btn btn-sm btn-ghost" title="{{ __('Create return') }}"><x-icon name="arrow-uturn-left" class="w-4 h-4"/></a>@endcan
                        @endif
                        @if($purchase->isReceived() && (float) $purchase->balance > 0)
                            @can('supplier_payments.create')<a href="{{ route('supplier-payments.create', ['supplier_id' => $purchase->supplier_id, 'purchase_id' => $purchase->id]) }}" class="btn btn-sm btn-ghost" title="{{ __('Record payment') }}"><x-icon name="banknotes" class="w-4 h-4"/></a>@endcan
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $purchases->links() }}
    @endif
</x-card>
@endsection
