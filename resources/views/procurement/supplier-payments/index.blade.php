@extends('layouts.app')
@section('title', __('Supplier payments'))

@section('content')
<x-page-header :title="__('Supplier payments')" :subtitle="__('Payments made to suppliers and how they were allocated to purchases.')">
    <a href="{{ route('supplier-payments.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('supplier_payments.create')
        <a href="{{ route('supplier-payments.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('Record payment') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-kpi :label="__('Total paid')" :value="money($kpi['total_paid'])" :hint="__('Excluding voided payments')" icon="banknotes" tone="success"/>
    <x-kpi :label="__('Entries')" :value="number_format($kpi['entries'])" :hint="__('Payments matching filter')" icon="receipt" tone="info"/>
    <x-kpi :label="__('Suppliers paid')" :value="number_format($kpi['suppliers'])" icon="building-storefront"/>
    <x-kpi :label="__('Unallocated credit')" :value="money($kpi['unallocated'])" :hint="__('Available against future purchases')" icon="currency" :tone="$kpi['unallocated'] > 0 ? 'warning' : 'slate'"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-48"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number or reference…') }}" class="form-input"></div>
            <div class="w-52">
                <select name="supplier_id" class="form-select">
                    <option value="">{{ __('All suppliers') }}</option>
                    @foreach($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('supplier_id') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-44">
                <select name="method" class="form-select">
                    <option value="">{{ __('All methods') }}</option>
                    @foreach(\App\Models\SupplierPayment::METHODS as $key => $label)
                        <option value="{{ $key }}" @selected(request('method') === $key)>{{ __($label) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-36">
                <select name="status" class="form-select">
                    <option value="">{{ __('All') }}</option>
                    <option value="recorded" @selected(request('status') === 'recorded')>{{ __('Recorded') }}</option>
                    <option value="voided" @selected(request('status') === 'voided')>{{ __('Voided') }}</option>
                </select>
            </div>
            <div><label class="block text-xs text-muted mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-input"></div>
            <div><label class="block text-xs text-muted mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-input"></div>
        </x-filter-bar>
    </div>

    @if($payments->isEmpty())
        <x-empty-state :title="__('No payments found')" :message="__('Record a payment against a supplier\'s open purchases.')" icon="banknotes">
            @can('supplier_payments.create')<a href="{{ route('supplier-payments.create') }}" class="btn btn-primary">{{ __('Record payment') }}</a>@endcan
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Store') }}</th><th>{{ __('Method') }}</th><th>{{ __('Reference') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Unallocated') }}</th><th>{{ __('Status') }}</th><th class="w-16"></th></tr></thead>
            <tbody>
            @foreach($payments as $payment)
                <tr class="{{ $payment->isVoided() ? 'opacity-60' : '' }}">
                    <td><a href="{{ route('supplier-payments.show', $payment) }}" class="font-mono text-xs text-primary hover:underline">{{ $payment->number }}</a></td>
                    <td class="whitespace-nowrap">{{ $payment->payment_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                    <td><a href="{{ route('suppliers.show', $payment->supplier_id) }}" class="font-medium hover:text-primary">{{ $payment->supplier?->name }}</a></td>
                    <td>{{ $payment->store?->name }}</td>
                    <td>{{ __(\App\Models\SupplierPayment::METHODS[$payment->method] ?? $payment->method) }}</td>
                    <td class="text-muted">{{ $payment->reference ?: '—' }}</td>
                    <td class="num font-medium {{ $payment->isVoided() ? 'line-through' : '' }}">@money($payment->amount)</td>
                    <td class="num">{{ (float) $payment->unallocated > 0 ? money($payment->unallocated) : '—' }}</td>
                    <td>@if($payment->isVoided())<x-status-badge status="voided"/>@else<x-badge tone="success" dot>{{ __('Recorded') }}</x-badge>@endif</td>
                    <td class="text-right"><a href="{{ route('supplier-payments.show', $payment) }}" class="btn btn-sm btn-ghost"><x-icon name="eye" class="w-4 h-4"/></a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $payments->links() }}
    @endif
</x-card>
@endsection
