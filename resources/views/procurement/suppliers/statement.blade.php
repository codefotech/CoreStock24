@extends('layouts.app')
@section('title', __('Statement · :name', ['name' => $supplier->name]))

@section('content')
<div class="no-print">
    <x-page-header :title="__('Statement of account')" :subtitle="$supplier->name.' · '.$from->translatedFormat(\App\Services\Localization::datePattern()).' – '.$to->translatedFormat(\App\Services\Localization::datePattern())" :back="route('suppliers.show', [$supplier, 'tab' => 'statement'])">
        <form method="get" action="{{ route('suppliers.statement', $supplier) }}" class="flex flex-wrap items-end gap-2">
            <input type="date" name="from" value="{{ $from->toDateString() }}" class="form-input w-40">
            <input type="date" name="to" value="{{ $to->toDateString() }}" class="form-input w-40">
            <button type="submit" class="btn btn-secondary"><x-icon name="filter" class="w-4 h-4"/> {{ __('Show') }}</button>
        </form>
        <a href="{{ route('suppliers.statement', [$supplier, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'export' => 1]) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('CSV') }}</a>
        <button type="button" onclick="window.print()" class="btn btn-primary"><x-icon name="printer" class="w-4 h-4"/> {{ __('Print') }}</button>
    </x-page-header>
</div>

<x-card :padding="false">
    <div class="px-5 py-5 border-b border-slate-100 flex flex-col md:flex-row md:justify-between gap-4">
        <div>
            <img src="{{ asset('images/brand/logo-horizontal-light.svg') }}" alt="CoreStock24" class="h-8 w-auto mb-3">
            <div class="text-lg font-bold text-ink">{{ setting('company_name') }}</div>
            @if(setting('company_address'))<div class="text-sm text-muted whitespace-pre-line">{{ setting('company_address') }}</div>@endif
            <div class="mt-3 text-xs uppercase tracking-wide text-muted">{{ __('Statement of account') }}</div>
            <div class="text-sm">{{ $from->translatedFormat(\App\Services\Localization::datePattern()) }} – {{ $to->translatedFormat(\App\Services\Localization::datePattern()) }}</div>
        </div>
        <div class="md:text-right text-sm">
            <div class="text-xs uppercase tracking-wide text-muted">{{ __('Supplier') }}</div>
            <div class="font-semibold text-ink">{{ $supplier->name }} <span class="text-muted font-normal">({{ $supplier->code }})</span></div>
            @if($supplier->business_name)<div>{{ $supplier->business_name }}</div>@endif
            @php($addr = array_filter([$supplier->address_line1, $supplier->address_line2, trim(($supplier->city ?? '').' '.($supplier->postal_code ?? '')), $supplier->state]))
            @if($addr)<div class="text-muted">{{ implode(', ', $addr) }}</div>@endif
            @if($supplier->phone)<div class="text-muted">{{ $supplier->phone }}</div>@endif
            @if($supplier->gstin)<div class="text-muted">{{ __('Tax no. :number', ['number' => $supplier->gstin]) }}</div>@endif
        </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 px-5 py-4 border-b border-slate-100 text-sm">
        <div><div class="text-xs text-muted">{{ __('Opening balance') }}</div><div class="font-semibold">@money($statement['opening'])</div></div>
        <div><div class="text-xs text-muted">{{ __('Purchases (credit)') }}</div><div class="font-semibold">@money($statement['credits'])</div></div>
        <div><div class="text-xs text-muted">{{ __('Payments & returns (debit)') }}</div><div class="font-semibold">@money($statement['debits'])</div></div>
        <div><div class="text-xs text-muted">{{ __('Closing balance') }}</div><div class="font-bold {{ $statement['closing'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">@money($statement['closing'])</div></div>
    </div>

    @include('procurement.suppliers._statement-table')
</x-card>
@endsection
