@extends('layouts.app')
@section('title', __('Products'))

@section('content')
<x-page-header :title="__('Products')" :subtitle="$store ? __('Catalog of everything you stock and sell · on hand at :store.', ['store' => $store->name]) : __('Catalog of everything you stock and sell.')">
    @can('products.import')<a href="{{ route('products.import') }}" class="btn btn-secondary"><x-icon name="upload" class="w-4 h-4"/> {{ __('Import') }}</a>@endcan
    @can('products.export')<a href="{{ route('products.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>@endcan
    @can('products.create')<a href="{{ route('products.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New product') }}</a>@endcan
</x-page-header>

<div x-data="productList({{ json_encode($products->pluck('id')->map(fn ($id) => (string) $id)->values()) }}, {{ (int) ($store?->id ?? 0) }})">
<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-end justify-between gap-3">
        <x-filter-bar class="flex-1">
            <input type="hidden" name="view" value="{{ $view }}">
            <div class="w-64"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Name, SKU or barcode…') }}" class="form-input"></div>
            <div class="w-48">
                <select name="category_id" class="form-select">
                    <option value="">{{ __('All categories') }}</option>
                    @foreach($categories as $c)
                        <option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-40">
                <select name="brand_id" class="form-select">
                    <option value="">{{ __('All brands') }}</option>
                    @foreach($brands as $id => $name)<option value="{{ $id }}" @selected(request('brand_id') == $id)>{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="w-32">
                <select name="type" class="form-select">
                    <option value="">{{ __('All types') }}</option>
                    @foreach(\App\Models\Product::TYPES as $k => $label)<option value="{{ $k }}" @selected(request('type') === $k)>{{ __($label) }}</option>@endforeach
                </select>
            </div>
            <div class="w-32">
                <select name="status" class="form-select">
                    <option value="">{{ __('Any status') }}</option>
                    <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>{{ __('Inactive') }}</option>
                </select>
            </div>
            <div class="w-36">
                <select name="has_location" class="form-select">
                    <option value="">{{ __('Location: any') }}</option>
                    <option value="yes" @selected(request('has_location') === 'yes')>{{ __('Has location') }}</option>
                    <option value="no" @selected(request('has_location') === 'no')>{{ __('No location') }}</option>
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm pb-2">
                <input type="checkbox" name="featured" value="1" @checked(request('featured') === '1') class="h-4 w-4 rounded border-slate-300 text-primary"> {{ __('Featured') }}
            </label>
        </x-filter-bar>
        <div class="inline-flex rounded-lg border border-slate-200 overflow-hidden">
            <a href="{{ request()->fullUrlWithQuery(['view' => 'table']) }}" class="px-3 py-1.5 text-sm flex items-center gap-1 {{ $view === 'table' ? 'bg-primary text-white' : 'bg-white text-muted hover:bg-slate-50' }}"><x-icon name="list" class="w-4 h-4"/> {{ __('Table') }}</a>
            <a href="{{ request()->fullUrlWithQuery(['view' => 'grid']) }}" class="px-3 py-1.5 text-sm flex items-center gap-1 {{ $view === 'grid' ? 'bg-primary text-white' : 'bg-white text-muted hover:bg-slate-50' }}"><x-icon name="squares" class="w-4 h-4"/> {{ __('Grid') }}</a>
        </div>
    </div>

    @can('products.update')
    {{-- Bulk actions bar (FR-PRD-09) --}}
    <div x-show="selected.length" x-cloak class="px-5 py-3 bg-primary-50 border-b border-primary-100 flex flex-wrap items-center gap-2 text-sm">
        <span class="font-semibold text-primary-800"><span x-text="selected.length"></span> {{ __('selected') }}</span>
        <span class="text-muted">·</span>
        <button type="button" class="btn btn-sm btn-secondary" @click="$dispatch('open-modal', 'bulk-location')"><x-icon name="map-pin" class="w-4 h-4"/> {{ __('Set location') }}</button>
        <button type="button" class="btn btn-sm btn-secondary" @click="submit('clear_location', @js(__('Clear the main shelf location of the selected products at this store?')))">{{ __('Clear location') }}</button>
        <button type="button" class="btn btn-sm btn-secondary" @click="submit('deactivate', @js(__('Deactivate the selected products?')))">{{ __('Deactivate') }}</button>
        @can('products.delete')
        <button type="button" class="btn btn-sm btn-danger" @click="submit('delete', @js(__('Delete the selected products? Products with stock or history are deactivated instead.')))"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</button>
        @endcan
        <button type="button" class="btn btn-sm btn-ghost ml-auto" @click="selected = []">{{ __('Clear selection') }}</button>
    </div>
    <form method="post" action="{{ route('products.bulk') }}" x-ref="bulkForm" class="hidden">
        @csrf
        <input type="hidden" name="action" :value="action">
        <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
        <input type="hidden" name="store_id" :value="loc.store_id">
        <input type="hidden" name="aisle" :value="loc.aisle">
        <input type="hidden" name="rack" :value="loc.rack">
        <input type="hidden" name="shelf" :value="loc.shelf">
        <input type="hidden" name="bin" :value="loc.bin">
    </form>
    <x-modal name="bulk-location" :title="__('Set main shelf location')">
        <div class="space-y-4">
            <p class="text-sm text-muted">{{ __('The main shelf location of') }} <span class="font-semibold text-ink" x-text="selected.length"></span> {{ __('selected products will be replaced at the chosen store.') }}</p>
            <div>
                <label class="block text-sm font-medium mb-1">{{ __('Store') }}</label>
                <select class="form-select" x-model="loc.store_id">
                    @foreach($stores as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                @foreach($locationFields as $field => $label)
                    <div><label class="block text-sm font-medium mb-1">{{ __($label) }}</label><input type="text" class="form-input" x-model="loc.{{ $field }}" maxlength="30"></div>
                @endforeach
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'bulk-location')">{{ __('Cancel') }}</button>
                <button type="button" class="btn btn-primary" @click="submit('set_location')">{{ __('Apply to selected') }}</button>
            </div>
        </div>
    </x-modal>
    @endcan

    @if($products->isEmpty())
        <x-empty-state :title="__('No products found')" :message="__('Try different filters, or create your first product.')" icon="cube">
            @can('products.create')<a href="{{ route('products.create') }}" class="btn btn-primary">{{ __('New product') }}</a>@endcan
        </x-empty-state>
    @elseif($view === 'grid')
        <div class="p-5 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
            @foreach($products as $p)
                <div class="relative rounded-xl border border-slate-200 p-3 hover:border-primary-200 transition bg-white">
                    @can('products.update')<input type="checkbox" value="{{ $p->id }}" x-model="selected" class="absolute top-3 left-3 h-4 w-4 rounded border-slate-300 text-primary">@endcan
                    <a href="{{ route('products.show', $p) }}" class="block">
                        <div class="flex justify-center">@include('catalog.products.partials.thumb', ['product' => $p, 'class' => 'h-24 w-24 text-lg'])</div>
                        <div class="mt-3 font-medium text-sm text-ink line-clamp-2">{{ $p->name }}</div>
                        <div class="text-xs text-muted mt-0.5">{{ $p->sku }}</div>
                        <div class="mt-2 flex items-center justify-between">
                            <span class="font-semibold text-ink">@money($p->selling_price)</span>
                            <span class="text-xs text-muted">{{ $p->on_hand !== null ? qty($p->on_hand).' '.$p->unit?->code : __('—') }}</span>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-1">
                            @if(! $p->is_active)<x-badge tone="slate">{{ __('Inactive') }}</x-badge>@endif
                            @if($p->type !== 'simple')<x-badge tone="violet">{{ __(\App\Models\Product::TYPES[$p->type]) }}</x-badge>@endif
                            @if($p->is_featured)<x-badge tone="warning">{{ __('Featured') }}</x-badge>@endif
                        </div>
                    </a>
                </div>
            @endforeach
        </div>
        {{ $products->links() }}
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
                <tr>
                    @can('products.update')<th class="w-8"><input type="checkbox" class="h-4 w-4 rounded border-slate-300 text-primary" @change="toggleAll($event.target.checked)" :checked="selected.length && selected.length === all.length"></th>@endcan
                    <th>{{ __('Product') }}</th>
                    <th>{{ __('SKU') }}</th>
                    <th>{{ __('Category') }}</th>
                    <th>{{ __('Brand') }}</th>
                    <th>{{ __('Unit') }}</th>
                    <th class="num">{{ __('Price') }}</th>
                    @can('products.update_cost')<th class="num">{{ __('Cost') }}</th>@endcan
                    <th class="num">{{ __('On hand') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th class="w-24"></th>
                </tr>
            </thead>
            <tbody>
            @foreach($products as $p)
                <tr>
                    @can('products.update')<td><input type="checkbox" value="{{ $p->id }}" x-model="selected" class="h-4 w-4 rounded border-slate-300 text-primary"></td>@endcan
                    <td>
                        <a href="{{ route('products.show', $p) }}" class="flex items-center gap-3 min-w-0">
                            @include('catalog.products.partials.thumb', ['product' => $p, 'class' => 'h-9 w-9'])
                            <span class="min-w-0">
                                <span class="block font-medium text-ink truncate max-w-xs">{{ $p->name }}</span>
                                @if($p->barcode)<span class="block text-xs text-muted">{{ $p->barcode }}</span>@endif
                            </span>
                        </a>
                    </td>
                    <td class="font-mono text-xs">{{ $p->sku }}</td>
                    <td class="text-muted">{{ $p->category?->name ?? __('—') }}</td>
                    <td class="text-muted">{{ $p->brand?->name ?? __('—') }}</td>
                    <td class="text-muted">{{ $p->unit?->code }}</td>
                    <td class="num">@money($p->selling_price)</td>
                    @can('products.update_cost')<td class="num text-muted">@money($p->cost_price)</td>@endcan
                    <td class="num">
                        @if($p->type === 'kit' || ! $p->track_stock)<span class="text-muted">{{ __('—') }}</span>
                        @else<span class="{{ (float) $p->on_hand < 0 ? 'text-rose-600 font-semibold' : '' }}">@qty($p->on_hand ?? 0)</span>@endif
                    </td>
                    <td>
                        <div class="flex flex-wrap gap-1">
                            <x-status-badge :status="$p->is_active ? 'active' : 'inactive'"/>
                            @if($p->type !== 'simple')<x-badge tone="violet">{{ __(\App\Models\Product::TYPES[$p->type]) }}</x-badge>@endif
                            @if($p->is_featured)<x-badge tone="warning">{{ __('Featured') }}</x-badge>@endif
                            @if(! $p->available_for_sale)<x-badge tone="slate">{{ __('Not for sale') }}</x-badge>@endif
                        </div>
                    </td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('products.show', $p) }}" class="btn btn-sm btn-ghost" title="{{ __('View') }}"><x-icon name="eye" class="w-4 h-4"/></a>
                        @can('products.update')<a href="{{ route('products.edit', $p) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>@endcan
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $products->links() }}
    @endif
</x-card>
</div>
@endsection

@push('scripts')
<script>
function productList(all, storeId) {
    return {
        all, selected: [], action: '',
        loc: { store_id: storeId || '', aisle: '', rack: '', shelf: '', bin: '' },
        toggleAll(on) { this.selected = on ? [...this.all] : []; },
        submit(action, message) {
            if (! this.selected.length) return;
            if (message && ! confirm(message)) return;
            this.action = action;
            this.$nextTick(() => this.$refs.bulkForm.submit());
        }
    }
}
</script>
@endpush
