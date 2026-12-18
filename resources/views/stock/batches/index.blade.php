@extends('layouts.app')
@section('title', __('Batches & expiry'))

@section('content')
<x-page-header :title="__('Batches & expiry')" :subtitle="__('Stock held per batch for batch- and expiry-tracked products. Warning window: :days days.', ['days' => \App\Services\Settings::expiringSoonDays()])">
    <a href="{{ route('batches.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 pt-3 border-b border-slate-100 flex flex-wrap gap-1">
        @foreach($tabs as $key => $label)
            @php($active = $tab === $key)
            <a href="{{ route('batches.index', array_merge(request()->query(), ['tab' => $key, 'page' => null])) }}"
               class="px-3 py-2 text-sm font-medium border-b-2 -mb-px flex items-center gap-2 {{ $active ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink' }}">
                {{ $label }}
                <span class="rounded-full px-2 py-0.5 text-xs {{ $active ? 'bg-primary-50 text-primary' : 'bg-slate-100 text-slate-600' }}">{{ number_format($counts[$key]) }}</span>
            </a>
        @endforeach
    </div>
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="w-56">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Store') }}</label>
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All my stores') }}</option>
                    @foreach(accessible_stores() as $s)
                        <option value="{{ $s->id }}" @selected($storeId == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-72">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Search') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Product, SKU or batch number…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($batches->isEmpty())
        <x-empty-state :title="__('No batches')" :message="__('Batches are created when a batch-tracked product is received, adjusted in or transferred.')" icon="beaker"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Batch number') }}</th>
                <th>{{ __('Manufactured') }}</th>
                <th>{{ __('Expires') }}</th>
                <th class="num">{{ __('On hand') }}</th>
                @can('products.update_cost')<th class="num">{{ __('Purchase price') }}</th>@endcan
                <th class="num">{{ __('Selling price') }}</th>
                <th class="num">{{ __('MRP') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('Location') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach($batches as $batch)
                @php($status = $batch->status())
                <tr class="{{ $status === 'archived' ? 'opacity-60' : '' }}">
                    <td>
                        <a href="{{ route('products.show', $batch->product_id) }}" class="font-medium hover:text-primary">{{ $batch->product->name }}@if($batch->variant) <span class="text-muted">· {{ $batch->variant->name }}</span>@endif</a>
                        <div class="text-xs text-muted">{{ $batch->variant?->sku ?? $batch->product->sku }} · {{ $batch->product->unit?->code }}</div>
                    </td>
                    <td class="text-muted whitespace-nowrap">{{ $batch->store->name }}</td>
                    <td class="font-mono text-sm">{{ $batch->batch_number }}</td>
                    <td class="text-muted whitespace-nowrap">{{ $batch->manufactured_at?->translatedFormat(\App\Services\Localization::datePattern()) ?? __('—') }}</td>
                    <td class="whitespace-nowrap">
                        @if($batch->expires_at)
                            @php($days = (int) today()->diffInDays($batch->expires_at, false))
                            <div class="{{ $days < 0 ? 'text-rose-600 font-medium' : ($status === 'expiring_soon' ? 'text-amber-600 font-medium' : '') }}">{{ $batch->expires_at->translatedFormat(\App\Services\Localization::datePattern()) }}</div>
                            <div class="text-xs text-muted">
                                @if($days < 0) {{ abs($days) === 1 ? __(':count day ago', ['count' => abs($days)]) : __(':count days ago', ['count' => abs($days)]) }}
                                @elseif($days === 0) {{ __('expires today') }}
                                @else {{ $days === 1 ? __(':count day left', ['count' => $days]) : __(':count days left', ['count' => $days]) }}
                                @endif
                            </div>
                        @else
                            <span class="text-muted">{{ __('No expiry') }}</span>
                        @endif
                    </td>
                    <td class="num font-semibold {{ $batch->on_hand <= 0 ? 'text-muted' : '' }}">@qty($batch->on_hand)</td>
                    @can('products.update_cost')<td class="num text-muted">{{ $batch->purchase_price !== null ? money($batch->purchase_price) : __('—') }}</td>@endcan
                    <td class="num">{{ $batch->selling_price !== null ? money($batch->selling_price) : __('—') }}</td>
                    <td class="num text-muted">{{ $batch->mrp !== null ? money($batch->mrp) : __('—') }}</td>
                    <td><x-status-badge :status="$status"/></td>
                    <td class="text-muted whitespace-nowrap">{{ $locations[$batch->product_id.':'.$batch->store_id] ?? __('—') }}</td>
                    <td class="text-right whitespace-nowrap">
                        @can('products.delete_batch')
                            @if(! $batch->archived_at && (float) $batch->on_hand == 0.0)
                                <x-confirm-button :action="route('batches.archive', $batch)" :confirm="__('Archive this empty batch?')" class="btn btn-sm btn-ghost" title="{{ __('Archive (FR-BAT-10)') }}">
                                    <x-icon name="archive-box" class="w-4 h-4"/> {{ __('Archive') }}
                                </x-confirm-button>
                            @endif
                        @endcan
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $batches->links() }}
    @endif
</x-card>
@endsection
