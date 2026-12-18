@extends('layouts.app')
@section('title', __('Reports'))

@section('content')
<x-page-header :title="__('Reports')" :subtitle="__('Read from the ledger and documents. Every report filters by store and period and exports to CSV.')"/>

@php($tones = ['Inventory' => 'primary', 'Purchasing' => 'violet', 'Sales' => 'success', 'Analysis' => 'warning'])
@foreach(['Inventory', 'Purchasing', 'Sales', 'Analysis'] as $group)
    @if(isset($groups[$group]))
    <div>
        <h2 class="text-sm font-semibold uppercase tracking-wider text-slate-400 mb-3">{{ __($group) }}</h2>
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
            @foreach($groups[$group] as $slug => $report)
                <a href="{{ route('reports.show', $slug) }}" class="bg-white rounded-2xl border border-slate-200 shadow-card p-5 flex gap-4 hover:border-primary-200 hover:shadow transition">
                    <span class="h-11 w-11 shrink-0 rounded-xl flex items-center justify-center {{ ['primary' => 'bg-primary-50 text-primary', 'violet' => 'bg-violet-50 text-violet-600', 'success' => 'bg-emerald-50 text-emerald-600', 'warning' => 'bg-amber-50 text-amber-600'][$tones[$group]] }}">
                        <x-icon :name="$report['icon']" class="w-6 h-6"/>
                    </span>
                    <span class="min-w-0">
                        <span class="block font-semibold text-ink">{{ __($report['title']) }}</span>
                        <span class="block text-sm text-muted mt-0.5">{{ __($report['description']) }}</span>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
    @endif
@endforeach
@endsection
