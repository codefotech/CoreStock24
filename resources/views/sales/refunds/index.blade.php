@extends('layouts.app')
@section('title', __('Refunds'))

@section('content')
<x-page-header :title="__('Refunds')" :subtitle="__('Customer returns against sales. Restocked lines put stock back at the original cost.')">
    <a href="{{ route('refunds.index', array_merge(request()->query(), ['export' => 1])) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('settings.manage')
        <a href="{{ route('return-reasons.index') }}" class="btn btn-secondary"><x-icon name="cog" class="w-4 h-4"/> {{ __('Return reasons') }}</a>
    @endcan
    @can('returns.create')
        <a href="{{ route('sales.index') }}" class="btn btn-primary"><x-icon name="arrow-path" class="w-4 h-4"/> {{ __('New refund') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-2 lg:grid-cols-3 gap-4">
    <x-kpi :label="__('Refunded in period')" :value="money($kpis['period_total'])" :hint="__(':count completed refunds', ['count' => $kpis['period_count']])" icon="arrow-path" tone="warning"/>
    <x-kpi :label="__('Average refund')" :value="money($kpis['period_count'] ? $kpis['period_total'] / $kpis['period_count'] : 0)" icon="banknotes" tone="info"/>
    <x-kpi :label="__('Voided')" :value="number_format($kpis['voided'])" icon="x" tone="danger"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-56"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Refund or sale number…') }}" class="form-input"></div>
            <div class="w-52">
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All my stores') }}</option>
                    @foreach(accessible_stores() as $s)<option value="{{ $s->id }}" @selected(request('store_id') == $s->id)>{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div><input type="date" name="from" value="{{ request('from') }}" class="form-input" title="{{ __('From') }}"></div>
            <div><input type="date" name="to" value="{{ request('to') }}" class="form-input" title="{{ __('To') }}"></div>
            <div class="w-36">
                <select name="status" class="form-select">
                    <option value="">{{ __('Any status') }}</option>
                    <option value="completed" @selected(request('status') === 'completed')>{{ __('Completed') }}</option>
                    <option value="voided" @selected(request('status') === 'voided')>{{ __('Voided') }}</option>
                </select>
            </div>
        </x-filter-bar>
    </div>

    @if($refunds->isEmpty())
        <x-empty-state :title="__('No refunds found')" :message="__('Open a sale and click Refund to process a customer return.')" icon="arrow-path"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Sale') }}</th><th>{{ __('Date') }}</th><th>{{ __('Store') }}</th><th>{{ __('Reason') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('By') }}</th></tr></thead>
            <tbody>
            @foreach($refunds as $refund)
                <tr>
                    <td><a href="{{ route('refunds.show', $refund) }}" class="font-medium text-primary hover:underline">{{ $refund->number }}</a></td>
                    <td><a href="{{ route('sales.show', $refund->sale_id) }}" class="hover:text-primary">{{ $refund->sale?->number }}</a></td>
                    <td class="whitespace-nowrap">{{ $refund->refunded_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</td>
                    <td class="text-muted">{{ $refund->store->name }}</td>
                    <td>{{ $refund->reason?->name ?? __('—') }}</td>
                    <td class="num font-medium">@money($refund->total)</td>
                    <td><x-status-badge :status="$refund->status"/></td>
                    <td class="text-muted">{{ $refund->user?->name }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $refunds->links() }}
    @endif
</x-card>
@endsection
