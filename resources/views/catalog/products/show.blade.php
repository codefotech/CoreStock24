@extends('layouts.app')
@section('title', $product->name)

@php
    $canCost = auth()->user()->can('products.update_cost');
    $canEdit = auth()->user()->can('products.update');
@endphp

@section('content')
<div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
    <div class="flex items-start gap-4">
        <a href="{{ route('products.index') }}" class="mt-1 p-1.5 rounded-lg hover:bg-white border border-transparent hover:border-slate-200 text-muted"><x-icon name="arrow-left" class="w-5 h-5"/></a>
        @include('catalog.products.partials.thumb', ['product' => $product, 'class' => 'h-20 w-20 text-xl'])
        <div>
            <h1 class="text-xl md:text-2xl font-bold tracking-tight text-ink">{{ $product->name }}</h1>
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted">
                <span class="font-mono">{{ $product->sku }}</span>
                @if($product->barcode)<span>·</span><span class="font-mono">{{ $product->barcode }}</span>@endif
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <x-status-badge :status="$product->is_active ? 'active' : 'inactive'"/>
                <x-badge tone="violet">{{ isset(\App\Models\Product::TYPES[$product->type]) ? __(\App\Models\Product::TYPES[$product->type]) : $product->type }}</x-badge>
                @if($product->is_featured)<x-badge tone="warning">{{ __('Featured') }}</x-badge>@endif
                @if(! $product->available_for_sale)<x-badge tone="slate">{{ __('Not for sale') }}</x-badge>@endif
                @if(! $product->track_stock)<x-badge tone="slate">{{ __('Stock not tracked') }}</x-badge>@endif
                @if($product->track_batches)<x-badge tone="info">{{ __('Batches') }}</x-badge>@endif
                @if($product->track_expiry)<x-badge tone="info">{{ __('Expiry') }}</x-badge>@endif
                @if($product->sold_by_weight)<x-badge tone="info">{{ __('By weight') }}</x-badge>@endif
            </div>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @can('labels.print')<a href="{{ route('labels.index', ['product_id' => $product->id]) }}" class="btn btn-secondary"><x-icon name="printer" class="w-4 h-4"/> {{ __('Print label') }}</a>@endcan
        @if($canEdit)
            <a href="{{ route('products.edit', $product) }}" class="btn btn-secondary"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Edit') }}</a>
            @if($product->is_active)
                <form method="post" action="{{ route('products.bulk') }}" class="inline" onsubmit="return confirm(@js(__('Deactivate this product? It stays in history but disappears from pickers.')))">
                    @csrf <input type="hidden" name="action" value="deactivate"><input type="hidden" name="ids[]" value="{{ $product->id }}">
                    <button type="submit" class="btn btn-secondary">{{ __('Deactivate') }}</button>
                </form>
            @else
                <form method="post" action="{{ route('products.bulk') }}" class="inline">
                    @csrf <input type="hidden" name="action" value="activate"><input type="hidden" name="ids[]" value="{{ $product->id }}">
                    <button type="submit" class="btn btn-success">{{ __('Activate') }}</button>
                </form>
            @endif
        @endif
        @can('products.delete')
            <x-confirm-button :action="route('products.destroy', $product)" method="DELETE" :confirm="__('Delete this product? If it has stock or history it will be deactivated instead.')" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</x-confirm-button>
        @endcan
    </div>
</div>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
    {{-- Details --}}
    <x-card :title="__('Details')">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            <dt class="text-muted">{{ __('Category') }}</dt><dd class="text-ink">{{ $product->category?->path ?? __('—') }}</dd>
            <dt class="text-muted">{{ __('Brand') }}</dt><dd class="text-ink">{{ $product->brand?->name ?? __('—') }}</dd>
            <dt class="text-muted">{{ __('Stock unit') }}</dt><dd class="text-ink">{{ $product->unit?->name }} ({{ $product->unit?->code }})</dd>
            <dt class="text-muted">{{ __('Purchase unit') }}</dt><dd class="text-ink">{{ $product->purchaseUnit ? $product->purchaseUnit->name.' = '.qty($product->purchaseUnitFactor()).' '.$product->unit?->code : __('—') }}</dd>
            <dt class="text-muted">{{ __('Tax rule') }}</dt><dd class="text-ink">{{ $product->taxRule?->name ?? ($product->category?->taxRule ? __(':rule (category)', ['rule' => $product->category->taxRule->name]) : __('None')) }} · {{ qty($product->taxRatePercent()) }}%{{ $product->is_tax_inclusive ? ' '.__('incl.') : '' }}</dd>
            <dt class="text-muted">{{ __('Reorder') }}</dt><dd class="text-ink">{{ __('at :level, order :qty', ['level' => qty($product->reorder_level), 'qty' => qty($product->reorder_quantity)]) }}</dd>
            <dt class="text-muted">{{ __('Supplier') }}</dt><dd class="text-ink">{{ $product->preferredSupplier?->name ?? __('—') }}{{ $product->supplier_sku ? ' · '.$product->supplier_sku : '' }}</dd>
            @if($product->sold_by_weight)<dt class="text-muted">{{ __('Scale PLU') }}</dt><dd class="text-ink">{{ $product->scale_plu ?? __('—') }}</dd>@endif
            @if($product->track_expiry && $product->default_expiry_date)<dt class="text-muted">{{ __('Default expiry') }}</dt><dd class="text-ink">{{ $product->default_expiry_date->translatedFormat(\App\Services\Localization::datePattern()) }}</dd>@endif
            @if($product->hsn_code)<dt class="text-muted">{{ __('HSN') }}</dt><dd class="text-ink">{{ $product->hsn_code }}</dd>@endif
            @if($product->pharmacy_schedule)<dt class="text-muted">{{ __('Schedule') }}</dt><dd class="text-ink">{{ $product->pharmacy_schedule }}</dd>@endif
            @if($product->generic_name)<dt class="text-muted">{{ __('Generic name') }}</dt><dd class="text-ink">{{ $product->generic_name }}</dd>@endif
            @if($product->manufacturer)<dt class="text-muted">{{ __('Manufacturer') }}</dt><dd class="text-ink">{{ $product->manufacturer }}</dd>@endif
        </dl>
        @if($product->short_description || $product->description)
            <div class="mt-4 pt-4 border-t border-slate-100 text-sm text-muted">
                @if($product->short_description)<p class="font-medium text-ink">{{ $product->short_description }}</p>@endif
                @if($product->description)<p class="mt-1 whitespace-pre-line">{{ $product->description }}</p>@endif
            </div>
        @endif
    </x-card>

    {{-- Pricing per store (FR-PRD-04) --}}
    <x-card :title="__('Pricing')" :padding="false" class="xl:col-span-2">
        <x-slot:actions>
            <span class="text-xs text-muted">{{ __('Default') }} @money($product->selling_price)@if($canCost) · {{ __('cost') }} @money($product->cost_price)@endif @if($product->mrp)· {{ __('MRP') }} @money($product->mrp)@endif</span>
            @if($canEdit)<button type="button" class="btn btn-sm btn-secondary" @click="$dispatch('open-modal', 'store-prices')"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Store overrides') }}</button>@endif
        </x-slot:actions>
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr><th>{{ __('Store') }}</th><th class="num">{{ __('Selling') }}</th>@if($canCost)<th class="num">{{ __('Cost') }}</th><th class="num">{{ __('Margin') }}</th>@endif<th class="num">{{ __('MRP') }}</th><th>{{ __('Source') }}</th></tr></thead>
                <tbody>
                @foreach($pricing as $row)
                    <tr>
                        <td class="font-medium">{{ $row['store']->name }}@if($row['store']->is_default) <x-badge tone="primary">{{ __('Default') }}</x-badge>@endif</td>
                        <td class="num font-semibold">@money($row['selling'])</td>
                        @if($canCost)
                            <td class="num text-muted">@money($row['cost'])</td>
                            <td class="num text-muted">{{ $row['selling'] > 0 ? number_format(($row['selling'] - $row['cost']) / $row['selling'] * 100, 1).' %' : __('—') }}</td>
                        @endif
                        <td class="num text-muted">{{ $row['mrp'] !== null ? money($row['mrp']) : __('—') }}</td>
                        <td>@if($row['override'] && ($row['override']->selling_price !== null || $row['override']->cost_price !== null || $row['override']->mrp !== null))<x-badge tone="info">{{ __('Store override') }}</x-badge>@else<span class="text-xs text-muted">{{ __('Product default') }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-card>
</div>

{{-- Stock per store --}}
<x-card :title="__('Stock per store')" :padding="false">
    <x-slot:actions>
        @if($canEdit && ! empty($locationFields))<button type="button" class="btn btn-sm btn-secondary" @click="$dispatch('open-modal', 'locations')"><x-icon name="map-pin" class="w-4 h-4"/> {{ __('Shelf locations') }}</button>@endif
    </x-slot:actions>
    @if(! $product->holdsStock())
        <div class="px-5 py-4 text-sm text-muted">{{ $product->type === 'kit' ? __('Kits hold no stock of their own; components are drawn at sale.') : __('Stock is not tracked for this product.') }}</div>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Store') }}</th><th class="num">{{ __('On hand') }}</th><th class="num">{{ __('Reserved') }}</th><th class="num">{{ __('Available') }}</th>@if($canCost)<th class="num">{{ __('Avg cost') }}</th><th class="num">{{ __('Value') }}</th>@endif<th class="num">{{ __('Reorder level') }}</th><th>{{ __('Location') }}</th></tr></thead>
            <tbody>
            @foreach($stockRows as $row)
                <tr>
                    <td class="font-medium">{{ $row['store']->name }}</td>
                    <td class="num {{ $row['on_hand'] < 0 ? 'text-rose-600 font-semibold' : '' }}">@qty($row['on_hand']) {{ $product->unit?->code }}</td>
                    <td class="num text-muted">@qty($row['reserved'])</td>
                    <td class="num font-semibold">@qty($row['available'])</td>
                    @if($canCost)<td class="num text-muted">@money($row['avg_cost'])</td><td class="num text-muted">@money($row['on_hand'] * $row['avg_cost'])</td>@endif
                    <td class="num">
                        @qty($row['reorder_level'])
                        @if($row['reorder_level'] > 0 && $row['on_hand'] <= $row['reorder_level'])<x-badge tone="warning" class="ml-1">{{ __('Low') }}</x-badge>@endif
                    </td>
                    <td class="text-muted">{{ $row['location']?->label ?: __('—') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</x-card>

{{-- Variants --}}
@if($product->type === 'variant' || $product->variants->isNotEmpty())
<x-card :title="__('Variants')" :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Variant') }}</th><th>{{ __('SKU') }}</th><th>{{ __('Barcode') }}</th><th class="num">{{ __('Selling') }}</th>@if($canCost)<th class="num">{{ __('Cost') }}</th>@endif<th class="num">{{ __('MRP') }}</th>@foreach($stores as $s)<th class="num">{{ $s->code }}</th>@endforeach<th>{{ __('Status') }}</th></tr></thead>
            <tbody>
            @forelse($product->variants as $v)
                <tr>
                    <td class="font-medium">{{ $v->name }}</td>
                    <td class="font-mono text-xs">{{ $v->sku }}</td>
                    <td class="font-mono text-xs text-muted">{{ $v->barcode ?? __('—') }}</td>
                    <td class="num">@money($v->selling_price ?? $product->selling_price)</td>
                    @if($canCost)<td class="num text-muted">@money($v->cost_price ?? $product->cost_price)</td>@endif
                    <td class="num text-muted">{{ ($v->mrp ?? $product->mrp) !== null ? money($v->mrp ?? $product->mrp) : __('—') }}</td>
                    @foreach($stores as $s)
                        @php($lvl = $variantStock->get($v->id)?->get($s->id))
                        <td class="num {{ $lvl && $lvl->on_hand < 0 ? 'text-rose-600' : '' }}">@qty($lvl?->on_hand ?? 0)</td>
                    @endforeach
                    <td><x-status-badge :status="$v->is_active ? 'active' : 'inactive'"/></td>
                </tr>
            @empty
                <tr><td colspan="{{ 7 + $stores->count() }}" class="text-center text-muted py-6">{{ __('No variants.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-card>
@endif

{{-- Kit components --}}
@if($product->type === 'kit')
<x-card :title="__('Kit components')" :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Component') }}</th><th>{{ __('SKU') }}</th><th class="num">{{ __('Qty per kit') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Line') }}</th></tr></thead>
            <tbody>
            @php($kitTotal = 0)
            @php($priceStore = current_store() ?? $stores->first())
            @forelse($product->kitComponents as $c)
                @php($price = $c->component ? ($priceStore ? \App\Services\PriceResolver::sellingPrice($c->component, $c->componentVariant, $priceStore) : (float) ($c->componentVariant?->selling_price ?? $c->component->selling_price)) : 0)
                @php($kitTotal += $price * (float) $c->qty)
                <tr>
                    <td class="font-medium">
                        @if($c->component)<a href="{{ route('products.show', $c->component) }}" class="text-primary hover:underline">{{ $c->component->name }}{{ $c->componentVariant ? ' - '.$c->componentVariant->name : '' }}</a>@else {{ __('—') }}@endif
                    </td>
                    <td class="font-mono text-xs">{{ $c->componentVariant?->sku ?? $c->component?->sku }}</td>
                    <td class="num">@qty($c->qty) {{ $c->component?->unit?->code }}</td>
                    <td class="num text-muted">@money($price)</td>
                    <td class="num">@money($price * (float) $c->qty)</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-muted py-6">{{ __('No components.') }}</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr class="bg-slate-50"><td colspan="4" class="px-4 py-2 text-right text-sm font-medium">{{ __('Sum of components') }}</td><td class="num font-semibold">@money($kitTotal)</td></tr></tfoot>
        </table>
    </div>
</x-card>
@endif

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    {{-- Batches --}}
    <x-card :title="__('Batches')" :padding="false">
        <x-slot:actions><a href="{{ route('batches.index', ['product_id' => $product->id]) }}" class="text-sm text-primary hover:underline">{{ __('All batches') }}</a></x-slot:actions>
        @if($batches->isEmpty())
            <div class="px-5 py-6 text-sm text-muted text-center">{{ $product->tracksBatches() ? __('No open batches.') : __('This product does not track batches.') }}</div>
        @else
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr><th>{{ __('Batch') }}</th><th>{{ __('Store') }}</th><th>{{ __('Expires') }}</th><th class="num">{{ __('On hand') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                @foreach($batches as $b)
                    <tr>
                        <td class="font-mono text-xs">{{ $b->batch_number }}{{ $b->variant ? ' · '.$b->variant->name : '' }}</td>
                        <td class="text-muted">{{ $b->store?->code }}</td>
                        <td class="text-muted">{{ $b->expires_at?->translatedFormat(\App\Services\Localization::datePattern()) ?? __('—') }}</td>
                        <td class="num">@qty($b->on_hand)</td>
                        <td><x-status-badge :status="$b->status()"/></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </x-card>

    {{-- Recent movements --}}
    <x-card :title="__('Recent movements')" :padding="false">
        <x-slot:actions><a href="{{ route('stock-activity.index', ['product_id' => $product->id]) }}" class="text-sm text-primary hover:underline">{{ __('Full history') }}</a></x-slot:actions>
        @if($movements->isEmpty())
            <div class="px-5 py-6 text-sm text-muted text-center">{{ __('No stock movements yet.') }}</div>
        @else
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr><th>{{ __('When') }}</th><th>{{ __('Type') }}</th><th>{{ __('Store') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Balance') }}</th><th>{{ __('Reference') }}</th></tr></thead>
                <tbody>
                @foreach($movements as $m)
                    <tr>
                        <td class="text-muted whitespace-nowrap">{{ $m->occurred_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</td>
                        <td>{{ $m->typeLabel() }}{{ $m->variant ? ' · '.$m->variant->name : '' }}</td>
                        <td class="text-muted">{{ $m->store?->code }}</td>
                        <td class="num {{ $m->qty < 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $m->qty > 0 ? '+' : '' }}@qty($m->qty)</td>
                        <td class="num text-muted">@qty($m->balance_after)</td>
                        <td>
                            @if($m->referenceUrl())<a href="{{ $m->referenceUrl() }}" class="text-primary hover:underline">{{ $m->reference_number ?? '#'.$m->reference_id }}</a>
                            @else<span class="text-muted">{{ $m->reference_number ?? $m->reason ?? __('—') }}</span>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </x-card>
</div>

@if($canEdit)
{{-- Edit-in-place: store prices --}}
<x-modal name="store-prices" :title="__('Per-store price overrides')" width="max-w-2xl">
    <form method="post" action="{{ route('products.store-prices', $product) }}" class="space-y-4">
        @csrf
        <p class="text-sm text-muted">{{ __('Blank fields inherit the product default (:price).', ['price' => money($product->selling_price)]) }}</p>
        <table class="table-list">
            <thead><tr><th>{{ __('Store') }}</th><th class="num">{{ __('Selling') }}</th>@if($canCost)<th class="num">{{ __('Cost') }}</th>@endif<th class="num">{{ __('MRP') }}</th></tr></thead>
            <tbody>
            @foreach($stores as $s)
                @php($sp = $storePrices->get($s->id))
                <tr>
                    <td class="font-medium">{{ $s->name }}</td>
                    <td class="num"><input type="number" step="0.01" min="0" name="store_prices[{{ $s->id }}][selling_price]" value="{{ $sp?->selling_price }}" class="form-input form-input-sm w-28 text-right" placeholder="{{ __('inherit') }}"></td>
                    @if($canCost)<td class="num"><input type="number" step="0.01" min="0" name="store_prices[{{ $s->id }}][cost_price]" value="{{ $sp?->cost_price }}" class="form-input form-input-sm w-28 text-right" placeholder="{{ __('inherit') }}"></td>@endif
                    <td class="num"><input type="number" step="0.01" min="0" name="store_prices[{{ $s->id }}][mrp]" value="{{ $sp?->mrp }}" class="form-input form-input-sm w-28 text-right" placeholder="{{ __('inherit') }}"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'store-prices')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('Save prices') }}</button>
        </div>
    </form>
</x-modal>

{{-- Edit-in-place: shelf locations --}}
@if(! empty($locationFields))
<x-modal name="locations" :title="__('Main shelf location per store')" width="max-w-2xl">
    <form method="post" action="{{ route('products.locations', $product) }}" class="space-y-4">
        @csrf
        <table class="table-list">
            <thead><tr><th>{{ __('Store') }}</th>@foreach($locationFields as $label)<th>{{ __($label) }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach($stores as $s)
                @php($loc = $mainLocations->get($s->id))
                <tr>
                    <td class="font-medium">{{ $s->name }}</td>
                    @foreach($locationFields as $field => $label)
                        <td><input type="text" name="locations[{{ $s->id }}][{{ $field }}]" value="{{ $loc?->{$field} }}" maxlength="30" class="form-input form-input-sm w-24"></td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'locations')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('Save locations') }}</button>

        </div>
    </form>
</x-modal>
@endif
@endif
@endsection
