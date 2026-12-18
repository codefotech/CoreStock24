@extends('layouts.app')
@section('title', __('Search'))

@section('content')
<x-page-header :title="__('Search results')" :subtitle="$q !== '' ? __('Matches for “:q”', ['q' => $q]) : __('Type something in the search box above.')"/>

@if($q !== '')
<div class="grid lg:grid-cols-2 gap-5">
    @can('products.view')
    <x-card :title="__('Products')" :padding="false">
        <ul class="divide-y divide-slate-100">
            @forelse($results['products'] as $p)
                <li class="px-5 py-3 flex items-center justify-between">
                    <div><a href="{{ route('products.show', $p) }}" class="font-medium hover:text-primary">{{ $p->name }}</a><div class="text-xs text-muted">{{ $p->sku }} @if($p->barcode)· {{ $p->barcode }}@endif</div></div>
                    <x-badge :tone="$p->is_active ? 'success' : 'slate'">{{ $p->is_active ? __('Active') : __('Inactive') }}</x-badge>
                </li>
            @empty <li class="px-5 py-6 text-sm text-muted">{{ __('No products.') }}</li>
            @endforelse
        </ul>
    </x-card>
    @endcan
    @can('suppliers.view')
    <x-card :title="__('Suppliers')" :padding="false">
        <ul class="divide-y divide-slate-100">
            @forelse($results['suppliers'] as $s)
                <li class="px-5 py-3"><a href="{{ route('suppliers.show', $s) }}" class="font-medium hover:text-primary">{{ $s->name }}</a> <span class="text-xs text-muted">{{ $s->code }}</span></li>
            @empty <li class="px-5 py-6 text-sm text-muted">{{ __('No suppliers.') }}</li>
            @endforelse
        </ul>
    </x-card>
    @endcan
    <x-card :title="__('Documents')" :padding="false" class="lg:col-span-2">
        <ul class="divide-y divide-slate-100">
            @foreach($results['purchases'] as $d)
                <li class="px-5 py-3 flex items-center justify-between"><a href="{{ route('purchases.show', $d) }}" class="font-medium text-primary hover:underline">{{ $d->number }}</a><span class="text-xs text-muted">{{ __('Purchase') }} · {{ $d->purchase_date->translatedFormat(\App\Services\Localization::datePattern()) }}</span><x-status-badge :status="$d->status"/></li>
            @endforeach
            @foreach($results['transfers'] as $d)
                <li class="px-5 py-3 flex items-center justify-between"><a href="{{ route('transfers.show', $d) }}" class="font-medium text-primary hover:underline">{{ $d->number }}</a><span class="text-xs text-muted">{{ __('Transfer') }} · {{ $d->transfer_date->translatedFormat(\App\Services\Localization::datePattern()) }}</span><x-status-badge :status="$d->status"/></li>
            @endforeach
            @foreach($results['sales'] as $d)
                <li class="px-5 py-3 flex items-center justify-between"><a href="{{ route('sales.show', $d) }}" class="font-medium text-primary hover:underline">{{ $d->number }}</a><span class="text-xs text-muted">{{ __('Sale') }} · {{ $d->sold_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span><x-status-badge :status="$d->status"/></li>
            @endforeach
            @if($results['purchases']->isEmpty() && $results['transfers']->isEmpty() && $results['sales']->isEmpty())
                <li class="px-5 py-6 text-sm text-muted">{{ __('No documents.') }}</li>
            @endif
        </ul>
    </x-card>
</div>
@endif
@endsection
