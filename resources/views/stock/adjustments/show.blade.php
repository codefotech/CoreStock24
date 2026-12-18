@extends('layouts.app')
@section('title', $adjustment->number)

@section('content')
<x-page-header :title="__('Adjustment :number', ['number' => $adjustment->number])" :back="route('adjustments.index')"
               :subtitle="$adjustment->isDraft() ? __('Draft — no stock effect until posted.') : __('Posted on :date by :name. Read-only (FR-ADJ-07).', ['date' => $adjustment->posted_at?->translatedFormat(\App\Services\Localization::dateTimePattern()), 'name' => $adjustment->poster?->name ?? __('—')])">
    @if($adjustment->isDraft())
        <a href="{{ route('adjustments.edit', $adjustment) }}" class="btn btn-secondary"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Edit') }}</a>
        <x-confirm-button :action="route('adjustments.destroy', $adjustment)" method="DELETE" :confirm="__('Delete this draft adjustment? This cannot be undone.')" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</x-confirm-button>
        <x-confirm-button :action="route('adjustments.post', $adjustment)" :confirm="__('Post :number? Stock at :store will change and the document becomes read-only.', ['number' => $adjustment->number, 'store' => $adjustment->store->name])" class="btn btn-primary"><x-icon name="check-circle" class="w-4 h-4"/> {{ __('Post') }}</x-confirm-button>
    @else
        <a href="{{ route('stock-activity.index', ['store_id' => $adjustment->store_id, 'q' => $adjustment->number]) }}" class="btn btn-secondary"><x-icon name="list" class="w-4 h-4"/> {{ __('View movements') }}</a>
        <a href="{{ route('adjustments.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New adjustment') }}</a>
    @endif
</x-page-header>

<div class="grid lg:grid-cols-3 gap-5">
    <x-card :title="__('Details')" class="lg:col-span-2">
        <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-xs text-muted">{{ __('Status') }}</dt><dd class="mt-0.5"><x-status-badge :status="$adjustment->status"/></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Store') }}</dt><dd class="mt-0.5 font-medium">{{ $adjustment->store->name }} <span class="text-muted">({{ $adjustment->store->code }})</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Date') }}</dt><dd class="mt-0.5 font-medium">{{ $adjustment->adjustment_date->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Reason') }}</dt><dd class="mt-0.5 font-medium">{{ $adjustment->reason?->name ?? __('—') }}@if($adjustment->reason?->code === 'opening_stock') <x-badge tone="info">{{ __('Opening') }}</x-badge>@endif</dd></div>
            <div class="sm:col-span-2"><dt class="text-xs text-muted">{{ __('Free-text reason') }}</dt><dd class="mt-0.5">{{ $adjustment->reason_text ?: __('—') }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-xs text-muted">{{ __('Notes') }}</dt><dd class="mt-0.5 whitespace-pre-line">{{ $adjustment->notes ?: __('—') }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Created by') }}</dt><dd class="mt-0.5">{{ $adjustment->creator?->name ?? __('—') }} <span class="text-muted text-xs">{{ $adjustment->created_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Posted by') }}</dt><dd class="mt-0.5">@if($adjustment->posted_at){{ $adjustment->poster?->name ?? __('—') }} <span class="text-muted text-xs">{{ $adjustment->posted_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span>@else <span class="text-muted">{{ __('Not posted') }}</span>@endif</dd></div>
        </dl>
    </x-card>

    <div class="grid grid-cols-1 gap-4">
        <x-kpi :label="__('Total in')" :value="'+'.qty($adjustment->totalIn())" icon="arrow-down" tone="success"/>
        <x-kpi :label="__('Total out')" :value="'−'.qty($adjustment->totalOut())" icon="arrow-up" tone="danger"/>
        <x-kpi :label="__('Net change')" :value="($adjustment->totalIn() - $adjustment->totalOut() > 0 ? '+' : '').qty($adjustment->totalIn() - $adjustment->totalOut())" :hint="$adjustment->lines->count() === 1 ? __(':count line', ['count' => $adjustment->lines->count()]) : __(':count lines', ['count' => $adjustment->lines->count()])" icon="adjustments" tone="primary"/>
    </div>
</div>

<x-card :title="__('Lines')" :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>#</th>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Direction') }}</th>
                <th class="num">{{ __('Qty') }}</th>
                @can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan
                <th>{{ __('Batch') }}</th>
                <th>{{ __('Expires') }}</th>
                <th>{{ __('Notes') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($adjustment->lines as $line)
                <tr>
                    <td class="text-muted">{{ $loop->iteration }}</td>
                    <td>
                        <a href="{{ route('products.show', $line->product_id) }}" class="font-medium hover:text-primary">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</a>
                        <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }}</div>
                    </td>
                    <td><x-badge :tone="$line->direction === 'in' ? 'success' : 'danger'">{{ $line->direction === 'in' ? __('In') : __('Out') }}</x-badge></td>
                    <td class="num font-semibold {{ $line->direction === 'in' ? 'text-emerald-600' : 'text-rose-600' }}">{{ $line->direction === 'in' ? '+' : '−' }}@qty($line->qty) <span class="text-xs text-muted font-normal">{{ $line->product->unit?->code }}</span></td>
                    @can('products.update_cost')<td class="num text-muted">{{ $line->unit_cost !== null ? money($line->unit_cost) : ($line->direction === 'in' ? __(':amount (product)', ['amount' => money($line->product->cost_price)]) : __('avg')) }}</td>@endcan
                    <td class="font-mono text-sm">{{ $line->batch_number ?: __('—') }}</td>
                    <td class="text-muted">{{ $line->expires_at?->translatedFormat(\App\Services\Localization::datePattern()) ?? __('—') }}</td>
                    <td class="text-muted">{{ $line->notes ?: __('—') }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-8">{{ __('No lines. Edit the draft to add products before posting.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-card>

@if($adjustment->status === 'posted')
<x-card :title="__('Movements created')" :padding="false">
    <x-slot:actions>
        <a href="{{ route('stock-activity.index', ['store_id' => $adjustment->store_id, 'q' => $adjustment->number]) }}" class="text-sm text-primary font-medium hover:underline">{{ __('Open in stock activity →') }}</a>
    </x-slot:actions>
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Time') }}</th><th>{{ __('Product') }}</th><th>{{ __('Batch') }}</th><th>{{ __('Type') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Balance after') }}</th>@can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan</tr></thead>
            <tbody>
            @forelse($movements as $m)
                <tr>
                    <td class="text-xs text-muted whitespace-nowrap">{{ $m->occurred_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</td>
                    <td>{{ $m->product->name }}@if($m->variant) <span class="text-muted">· {{ $m->variant->name }}</span>@endif</td>
                    <td class="font-mono text-sm">{{ $m->batch?->batch_number ?? __('—') }}</td>
                    <td><x-badge :tone="$m->type === 'opening' ? 'info' : 'violet'">{{ __($m->typeLabel()) }}</x-badge></td>
                    <td class="num font-semibold {{ $m->qty < 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $m->qty > 0 ? '+' : '' }}@qty($m->qty)</td>
                    <td class="num">@qty($m->balance_after)</td>
                    @can('products.update_cost')<td class="num text-muted">@money($m->unit_cost)</td>@endcan
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-6">{{ __('No movements were recorded (lines on non-stock products create none).') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-card>
@endif
@endsection
