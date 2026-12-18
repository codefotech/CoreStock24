@extends('layouts.app')
@section('title', __('Suppliers'))

@section('content')
<x-page-header :title="__('Suppliers')" :subtitle="__('The businesses you buy from, with their running payable balance.')">
    <a href="{{ route('suppliers.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @can('suppliers.create')
        <a href="{{ route('suppliers.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New supplier') }}</a>
    @endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <x-kpi :label="__('Total payable')" :value="money($kpi['payable'])" :hint="__('Outstanding across the listed suppliers')" icon="banknotes" :tone="$kpi['payable'] > 0 ? 'warning' : 'success'"/>
    <x-kpi :label="__('Suppliers')" :value="number_format($kpi['count'])" :hint="__('Matching the current filter')" icon="building-storefront"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-72"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Name, code or phone…') }}" class="form-input"></div>
            <div class="w-40">
                <select name="status" class="form-select">
                    <option value="">{{ __('All statuses') }}</option>
                    <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>{{ __('Inactive') }}</option>
                </select>
            </div>
        </x-filter-bar>
    </div>

    @if($suppliers->isEmpty())
        <x-empty-state :title="__('No suppliers found')" :message="__('Add a supplier to start recording purchases.')" icon="building-storefront">
            @can('suppliers.create')<a href="{{ route('suppliers.create') }}" class="btn btn-primary">{{ __('New supplier') }}</a>@endcan
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr>
                <th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Phone') }}</th><th>{{ __('City') }}</th><th class="num">{{ __('Outstanding') }}</th><th>{{ __('Status') }}</th><th class="w-28"></th>
            </tr></thead>
            <tbody>
            @foreach($suppliers as $supplier)
                @php($outstanding = $supplier->outstanding())
                <tr>
                    <td class="font-mono text-xs text-muted">{{ $supplier->code }}</td>
                    <td>
                        <a href="{{ route('suppliers.show', $supplier) }}" class="font-medium text-ink hover:text-primary">{{ $supplier->name }}</a>
                        @if($supplier->business_name)<div class="text-xs text-muted">{{ $supplier->business_name }}</div>@endif
                    </td>
                    <td>{{ $supplier->contact_person ?: '—' }}</td>
                    <td class="whitespace-nowrap">{{ $supplier->phone ?: '—' }}</td>
                    <td>{{ $supplier->city ?: '—' }}</td>
                    <td class="num {{ $outstanding > 0 ? 'text-amber-700 font-semibold' : ($outstanding < 0 ? 'text-emerald-700' : '') }}">@money($outstanding)</td>
                    <td><x-status-badge :status="$supplier->is_active ? 'active' : 'inactive'"/></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('suppliers.show', $supplier) }}" class="btn btn-sm btn-ghost" title="{{ __('View') }}"><x-icon name="eye" class="w-4 h-4"/></a>
                        @can('suppliers.update')<a href="{{ route('suppliers.edit', $supplier) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>@endcan
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $suppliers->links() }}
    @endif
</x-card>
@endsection
