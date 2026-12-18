@extends('layouts.app')
@section('title', $product->exists ? __('Edit product') : __('New product'))

@php
    $canCost = auth()->user()->can('products.update_cost');
    $unitList = $units->map(fn ($u) => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'category_id' => $u->unit_category_id, 'category' => $u->category?->name])->values();
    $cfg = [
        'productId' => $product->id,
        'tab' => old('_tab', 'general'),
        'type' => old('type', $product->type ?? 'simple'),
        'barcode' => old('barcode', $product->barcode),
        'selling' => old('selling_price', $product->selling_price ?? 0),
        'cost' => old('cost_price', $product->cost_price ?? 0),
        'mrp' => old('mrp', $product->mrp),
        'markup' => old('markup_percent', $product->markup_percent),
        'unitId' => old('unit_id', $product->unit_id),
        'purchaseUnitId' => old('purchase_unit_id', $product->purchase_unit_id),
        'units' => $unitList,
        'variants' => $variants,
        'components' => $components,
        'soldByWeight' => (bool) old('sold_by_weight', $product->sold_by_weight),
        'trackExpiry' => (bool) old('track_expiry', $product->track_expiry),
        'barcodePrefix' => $barcodePrefix,
    ];
    $existingImage = $product->image_path ? (\Illuminate\Support\Str::startsWith($product->image_path, ['http://', 'https://']) ? $product->image_path : asset('storage/'.$product->image_path)) : null;
@endphp

@section('content')
<x-page-header :title="$product->exists ? __('Edit product') : __('New product')" :subtitle="$product->exists ? $product->name.' · '.$product->sku : __('Products are named once and stocked in every store.')" :back="$product->exists ? route('products.show', $product) : route('products.index')"/>

<form method="post" action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}" enctype="multipart/form-data"
      x-data="productForm(@js($cfg))" x-on:product-picked.window="addComponent($event.detail)" class="space-y-5">
    @csrf
    @if($product->exists) @method('PUT') @endif
    <input type="hidden" name="_tab" :value="tab">

    {{-- Tabs (SRS 4.2 "Product form, grouped by tab") --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-card">
        <div class="flex flex-wrap gap-1 px-3 pt-3 border-b border-slate-100">
            <template x-for="t in tabs()" :key="t.key">
                <button type="button" @click="tab = t.key" class="px-4 py-2 text-sm font-medium rounded-t-lg border-b-2 -mb-px"
                        :class="tab === t.key ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink'" x-text="t.label"></button>
            </template>
        </div>

        {{-- ---------------------------------------------------------------- General --}}
        <div x-show="tab === 'general'" class="p-5 grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2 space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <x-input name="name" :label="__('Display name')" :value="$product->name" required class="md:col-span-2"/>
                    <div>
                        <label for="type" class="block text-sm font-medium text-ink mb-1">{{ __('Product type') }}</label>
                        <select id="type" name="type" class="form-select" :value="type" @change="changeType($event)">
                            @foreach(\App\Models\Product::TYPES as $k => $label)<option value="{{ $k }}" @selected(old('type', $product->type ?? 'simple') === $k)>{{ __($label) }}</option>@endforeach
                        </select>
                        @error('type')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <x-input name="sku" :label="__('SKU')" :value="$product->sku" :placeholder="__('Leave blank to generate (:format)', ['format' => $skuFormat])" :help="__('Unique across the company. A typed SKU is kept exactly (FR-PRD-01).')"/>
                    <div>
                        <label for="barcode" class="block text-sm font-medium text-ink mb-1">{{ __('Barcode') }}</label>
                        <div class="flex gap-2">
                            <input type="text" id="barcode" name="barcode" x-model="barcode" maxlength="60" class="form-input {{ $errors->has('barcode') ? 'is-invalid' : '' }}" placeholder="{{ __('Manufacturer barcode') }}">
                            <button type="button" class="btn btn-secondary whitespace-nowrap" @click="generateBarcode()" title="{{ __('In-store EAN-13 from prefix :prefix', ['prefix' => $barcodePrefix]) }}"><x-icon name="barcode" class="w-4 h-4"/> {{ __('Generate EAN-13') }}</button>
                        </div>
                        @error('barcode')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
                <x-input name="short_description" :label="__('Short description')" :value="$product->short_description" :placeholder="__('Shown on receipts and pickers')"/>
                <x-textarea name="description" :label="__('Description')" :value="$product->description" rows="4"/>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="category_id" class="block text-sm font-medium text-ink mb-1">{{ __('Category') }}</label>
                        <select id="category_id" name="category_id" class="form-select {{ $errors->has('category_id') ? 'is-invalid' : '' }}">
                            <option value="">{{ __('— Uncategorized —') }}</option>
                            @foreach($categories as $c)
                                <option value="{{ $c->id }}" @selected((string) old('category_id', $product->category_id) === (string) $c->id)>{{ str_repeat('— ', $c->depth) }}{{ $c->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <x-select name="brand_id" :label="__('Brand')" :options="$brands" :value="$product->brand_id" :placeholder="__('— No brand —')"/>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="unit_id" class="block text-sm font-medium text-ink mb-1">{{ __('Stock unit') }} <span class="text-rose-500">*</span></label>
                        <select id="unit_id" name="unit_id" class="form-select {{ $errors->has('unit_id') ? 'is-invalid' : '' }}" x-model="unitId" @change="unitChanged()" required>
                            <option value="">{{ __('— Select —') }}</option>
                            @foreach($unitCategories as $uc)
                                <optgroup label="{{ $uc->name }}">
                                    @foreach($units->where('unit_category_id', $uc->id) as $u)
                                        <option value="{{ $u->id }}" @selected((string) old('unit_id', $product->unit_id) === (string) $u->id)>{{ $u->name }} ({{ $u->code }})</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <p class="text-xs text-muted mt-1">{{ __('All stock quantities are kept in this unit (FR-UOM-01).') }}</p>
                        @error('unit_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="purchase_unit_id" class="block text-sm font-medium text-ink mb-1">{{ __('Default purchase unit') }}</label>
                        <select id="purchase_unit_id" name="purchase_unit_id" x-ref="purchaseUnit" x-model="purchaseUnitId" class="form-select {{ $errors->has('purchase_unit_id') ? 'is-invalid' : '' }}">
                            <option value="">{{ __('Same as stock unit') }}</option>
                            <template x-for="u in purchaseUnits()" :key="u.id">
                                <option :value="u.id" x-text="u.name + ' (' + u.code + ')'" :selected="String(u.id) === String(purchaseUnitId)"></option>
                            </template>
                        </select>
                        <p class="text-xs text-muted mt-1">{{ __('Only units of the same measurement category (FR-UOM-03).') }}</p>
                        @error('purchase_unit_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <x-input name="purchase_unit_factor" :label="__('Pack factor')" type="number" step="0.0001" min="0" :value="$product->purchase_unit_factor" :placeholder="__('e.g. 24')" :help="__('Optional: 1 purchase unit = this many stock units for this SKU (FR-UOM-04).')"/>
                </div>
            </div>

            <div class="space-y-4">
                <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                    <div class="text-sm font-semibold text-ink">{{ __('Image') }}</div>
                    @if($existingImage)
                        <img src="{{ $existingImage }}" alt="" class="h-28 w-28 rounded-lg object-cover border border-slate-100">
                        <x-checkbox name="remove_image" :label="__('Remove current image')"/>
                    @endif
                    <div>
                        <label class="block text-sm font-medium mb-1">{{ __('Upload') }} <span class="text-muted font-normal">{{ __('(≤ 2 MB)') }}</span></label>
                        <input type="file" name="image" accept="image/*" class="block text-sm text-muted file:mr-3 file:btn file:btn-secondary file:btn-sm">
                        @error('image')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <x-input name="image_url" :label="__('…or https link')" :value="old('image_url')" placeholder="https://"/>
                </div>
                <div class="rounded-xl border border-slate-200 p-4 space-y-3">
                    <x-checkbox name="available_for_sale" :label="__('Available for sale')" :checked="$product->available_for_sale ?? true" :help="__('Shown at checkout and in sale pickers.')"/>
                    <x-checkbox name="is_featured" :label="__('Featured (Quick Picks)')" :checked="$product->is_featured"/>
                    <x-checkbox name="is_active" :label="__('Active')" :checked="$product->is_active ?? true" :help="__('Inactive products keep their history but are hidden from pickers (FR-PRD-08).')"/>
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------------------- Pricing & Tax --}}
        <div x-show="tab === 'pricing'" x-cloak class="p-5 space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
                <div class="lg:col-span-2 grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div>
                        <label for="selling_price" class="block text-sm font-medium text-ink mb-1">{{ __('Selling price') }}</label>
                        <input type="number" step="0.01" min="0" id="selling_price" name="selling_price" x-model="selling" class="form-input {{ $errors->has('selling_price') ? 'is-invalid' : '' }}">
                        @error('selling_price')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="cost_price" class="block text-sm font-medium text-ink mb-1">{{ __('Cost price') }}</label>
                        <input type="number" step="0.01" min="0" id="cost_price" name="cost_price" x-model="cost" class="form-input" @if(! $canCost) readonly @endif>
                        @if(! $canCost)<p class="text-xs text-muted mt-1">{{ __('You cannot change cost prices.') }}</p>@endif
                        @error('cost_price')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="mrp" class="block text-sm font-medium text-ink mb-1">{{ __('MRP') }}</label>
                        <input type="number" step="0.01" min="0" id="mrp" name="mrp" x-model="mrp" class="form-input" placeholder="{{ __('Optional') }}">
                        @error('mrp')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="markup_percent" class="block text-sm font-medium text-ink mb-1">{{ __('Target markup %') }}</label>
                        <div class="flex gap-1">
                            <input type="number" step="0.01" min="0" id="markup_percent" name="markup_percent" x-model="markup" class="form-input" placeholder="{{ __('Optional') }}">
                            <button type="button" class="btn btn-secondary btn-sm" @click="applyMarkup()" title="{{ __('Set selling price = cost × (1 + markup ÷ 100)') }}">{{ __('Apply') }}</button>
                        </div>
                        <p class="text-xs text-muted mt-1">{{ __('Used when receiving at a new cost (FR-PRD-06).') }}</p>
                    </div>
                    <div class="col-span-2 md:col-span-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <x-select name="tax_rule_id" :label="__('Tax rule')" :options="$taxRules" :value="$product->tax_rule_id" :placeholder="__('Use category\'s rule')"/>
                        <div class="pt-6"><x-checkbox name="is_tax_inclusive" :label="__('Price includes tax')" :checked="$product->is_tax_inclusive"/></div>
                    </div>
                </div>
                {{-- Live margin / markup / profit (FR-PRD-05) --}}
                <div class="rounded-xl bg-surface border border-slate-200 p-4">
                    <div class="text-xs font-semibold uppercase tracking-wide text-muted mb-3">{{ __('Live per unit') }}</div>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-muted">{{ __('Profit') }}</dt><dd class="font-semibold tabular-nums" :class="profit < 0 ? 'text-rose-600' : 'text-ink'" x-text="'{{ config('corestock.currency_symbol') }} ' + fmt(profit)"></dd></div>
                        <div class="flex justify-between"><dt class="text-muted">{{ __('Margin') }}</dt><dd class="font-semibold tabular-nums" x-text="margin === null ? '—' : fmt(margin) + ' %'"></dd></div>
                        <div class="flex justify-between"><dt class="text-muted">{{ __('Markup') }}</dt><dd class="font-semibold tabular-nums" x-text="markupCalc === null ? '—' : fmt(markupCalc) + ' %'"></dd></div>
                    </dl>
                    <p class="text-xs text-muted mt-3">{{ __('Margin = (selling − cost) ÷ selling · Markup = (selling − cost) ÷ cost') }}</p>
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-ink">{{ __('Per-store overrides') }}</h3>
                    <span class="text-xs text-muted">{{ __('Blank = inherit the default above (FR-PRD-04)') }}</span>
                </div>
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="table-list">
                        <thead><tr><th>{{ __('Store') }}</th><th class="num">{{ __('Selling price') }}</th>@if($canCost)<th class="num">{{ __('Cost price') }}</th>@endif<th class="num">{{ __('MRP') }}</th></tr></thead>
                        <tbody>
                        @foreach($stores as $s)
                            @php($sp = $storePrices->get($s->id))
                            <tr>
                                <td class="font-medium">{{ $s->name }} <span class="text-xs text-muted">({{ $s->code }})</span>@if($s->is_default)<x-badge tone="primary" class="ml-2">{{ __('Default') }}</x-badge>@endif</td>
                                <td class="num"><input type="number" step="0.01" min="0" name="store_prices[{{ $s->id }}][selling_price]" value="{{ old('store_prices.'.$s->id.'.selling_price', $sp?->selling_price) }}" class="form-input form-input-sm w-32 text-right" placeholder="{{ __('inherit') }}"></td>
                                @if($canCost)<td class="num"><input type="number" step="0.01" min="0" name="store_prices[{{ $s->id }}][cost_price]" value="{{ old('store_prices.'.$s->id.'.cost_price', $sp?->cost_price) }}" class="form-input form-input-sm w-32 text-right" placeholder="{{ __('inherit') }}"></td>@endif
                                <td class="num"><input type="number" step="0.01" min="0" name="store_prices[{{ $s->id }}][mrp]" value="{{ old('store_prices.'.$s->id.'.mrp', $sp?->mrp) }}" class="form-input form-input-sm w-32 text-right" placeholder="{{ __('inherit') }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ---------------------------------------------------------------- Inventory --}}
        <div x-show="tab === 'inventory'" x-cloak class="p-5 space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div class="space-y-3 rounded-xl border border-slate-200 p-4">
                    <x-checkbox name="track_stock" :label="__('Track stock')" :checked="$product->track_stock ?? true" :help="__('Off for services and made-to-order items: no stock movements are created (FR-PRD-07).')"/>
                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="hidden" name="sold_by_weight" value="0">
                        <input type="checkbox" name="sold_by_weight" value="1" x-model="soldByWeight" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary">
                        <span><span class="block text-sm font-medium text-ink">{{ __('Sold by weight') }}</span><span class="block text-xs text-muted">{{ __('Quantity comes from the scale label.') }}</span></span>
                    </label>
                    <div x-show="soldByWeight" x-cloak class="pl-7">
                        <x-input name="scale_plu" :label="__('Scale PLU code')" :value="$product->scale_plu" :placeholder="__('e.g. 00123')"/>
                    </div>
                    <x-checkbox name="track_batches" :label="__('Track batches / lot numbers')" :checked="$product->track_batches"/>
                    <label class="flex items-start gap-2.5 cursor-pointer">
                        <input type="hidden" name="track_expiry" value="0">
                        <input type="checkbox" name="track_expiry" value="1" x-model="trackExpiry" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary">
                        <span><span class="block text-sm font-medium text-ink">{{ __('Track expiry') }}</span><span class="block text-xs text-muted">{{ __('Every receipt asks for an expiry date; FEFO at checkout.') }}</span></span>
                    </label>
                    <div x-show="trackExpiry" x-cloak class="pl-7">
                        <x-input name="default_expiry_date" :label="__('Default expiry date')" type="date" :value="$product->default_expiry_date?->format('Y-m-d')"/>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4 content-start">
                    <x-input name="reorder_level" :label="__('Reorder at')" type="number" step="0.0001" min="0" :value="$product->reorder_level ?? 0" :help="__('Low-stock alert when on hand ≤ this.')"/>
                    <x-input name="reorder_quantity" :label="__('Reorder quantity')" type="number" step="0.0001" min="0" :value="$product->reorder_quantity ?? 0" :help="__('Suggested order quantity.')"/>
                    <x-select name="preferred_supplier_id" :label="__('Preferred supplier')" :options="$suppliers" :value="$product->preferred_supplier_id" :placeholder="__('— None —')"/>
                    <x-input name="supplier_sku" :label="__('Supplier SKU')" :value="$product->supplier_sku"/>
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-ink">{{ __('Shelf locations') }}</h3>
                    <span class="text-xs text-muted">{{ __('Main shelf per store (FR-LOC-02). Place only, never quantity.') }}</span>
                </div>
                @if(empty($locationFields))
                    <p class="text-sm text-muted">{{ __('All location coordinates are switched off in Settings.') }}</p>
                @else
                <div class="overflow-x-auto rounded-xl border border-slate-200">
                    <table class="table-list">
                        <thead><tr><th>{{ __('Store') }}</th>@foreach($locationFields as $label)<th>{{ __($label) }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach($stores as $s)
                            @php($loc = $locations->get($s->id))
                            <tr>
                                <td class="font-medium">{{ $s->name }} <span class="text-xs text-muted">({{ $s->code }})</span></td>
                                @foreach($locationFields as $field => $label)
                                    <td><input type="text" name="locations[{{ $s->id }}][{{ $field }}]" value="{{ old('locations.'.$s->id.'.'.$field, $loc?->{$field}) }}" maxlength="30" class="form-input form-input-sm w-28"></td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>

        {{-- ---------------------------------------------------------------- Variants --}}
        <div x-show="tab === 'variants'" x-cloak class="p-5 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-ink">{{ __('Variants') }}</h3>
                    <p class="text-xs text-muted">{{ __("Each variant has its own SKU, barcode, prices and stock. Blank prices inherit the product's.") }}</p>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" @click="addVariant()"><x-icon name="plus" class="w-4 h-4"/> {{ __('Add variant') }}</button>
            </div>
            @error('variants')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="table-list">
                    <thead><tr><th>{{ __('Name (e.g. Red / Large)') }}</th><th>{{ __('SKU') }}</th><th>{{ __('Barcode') }}</th><th class="num">{{ __('Selling') }}</th>@if($canCost)<th class="num">{{ __('Cost') }}</th>@endif<th class="num">{{ __('MRP') }}</th><th>{{ __('Active') }}</th><th class="w-10"></th></tr></thead>
                    <tbody>
                    <template x-for="(v, i) in variants" :key="i">
                        <tr>
                            <td>
                                <input type="hidden" :name="'variants['+i+'][id]'" :value="v.id || ''">
                                <input type="text" :name="'variants['+i+'][name]'" x-model="v.name" class="form-input form-input-sm" required>
                            </td>
                            <td><input type="text" :name="'variants['+i+'][sku]'" x-model="v.sku" class="form-input form-input-sm w-36" maxlength="60" required></td>
                            <td><input type="text" :name="'variants['+i+'][barcode]'" x-model="v.barcode" class="form-input form-input-sm w-40" maxlength="60"></td>
                            <td class="num"><input type="number" step="0.01" min="0" :name="'variants['+i+'][selling_price]'" x-model="v.selling_price" class="form-input form-input-sm w-28 text-right" placeholder="{{ __('inherit') }}"></td>
                            @if($canCost)<td class="num"><input type="number" step="0.01" min="0" :name="'variants['+i+'][cost_price]'" x-model="v.cost_price" class="form-input form-input-sm w-28 text-right" placeholder="{{ __('inherit') }}"></td>@endif
                            <td class="num"><input type="number" step="0.01" min="0" :name="'variants['+i+'][mrp]'" x-model="v.mrp" class="form-input form-input-sm w-28 text-right" placeholder="{{ __('inherit') }}"></td>
                            <td>
                                <input type="hidden" :name="'variants['+i+'][is_active]'" :value="v.is_active ? 1 : 0">
                                <input type="checkbox" x-model="v.is_active" class="h-4 w-4 rounded border-slate-300 text-primary">
                            </td>
                            <td><button type="button" class="btn btn-sm btn-ghost text-rose-600" @click="removeVariant(i)" title="{{ __('Remove') }}"><x-icon name="x" class="w-4 h-4"/></button></td>
                        </tr>
                    </template>
                    <tr x-show="! variants.length"><td colspan="8" class="text-center text-muted py-6">{{ __('No variants yet. Add one above.') }}</td></tr>
                    </tbody>
                </table>
            </div>
            @if($errors->any())
                @foreach($errors->keys() as $key)
                    @if(\Illuminate\Support\Str::startsWith($key, 'variants.'))<p class="text-xs text-rose-600">{{ $errors->first($key) }}</p>@endif
                @endforeach
            @endif
        </div>

        {{-- ---------------------------------------------------------------- Kit --}}
        <div x-show="tab === 'kit'" x-cloak class="p-5 space-y-4">
            <div>
                <h3 class="font-semibold text-ink">{{ __('Kit components') }}</h3>
                <p class="text-xs text-muted">{{ __('Selling the kit draws stock from each component; the kit itself holds no stock.') }}</p>
            </div>
            @error('components')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <x-product-picker :store="$store?->id" class="max-w-xl"/>
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="table-list">
                    <thead><tr><th>{{ __('Component') }}</th><th>{{ __('SKU') }}</th><th class="num">{{ __('Qty') }}</th><th class="num">{{ __('Unit price') }}</th><th class="num">{{ __('Line') }}</th><th class="w-10"></th></tr></thead>
                    <tbody>
                    <template x-for="(c, i) in components" :key="i">
                        <tr>
                            <td>
                                <input type="hidden" :name="'components['+i+'][component_product_id]'" :value="c.component_product_id">
                                <input type="hidden" :name="'components['+i+'][component_variant_id]'" :value="c.component_variant_id || ''">
                                <span class="font-medium" x-text="c.name"></span>
                            </td>
                            <td class="font-mono text-xs" x-text="c.sku"></td>
                            <td class="num"><input type="number" step="0.0001" min="0.0001" :name="'components['+i+'][qty]'" x-model="c.qty" class="form-input form-input-sm w-24 text-right" required></td>
                            <td class="num tabular-nums" x-text="fmt(+c.selling_price || 0)"></td>
                            <td class="num tabular-nums" x-text="fmt((+c.qty || 0) * (+c.selling_price || 0))"></td>
                            <td><button type="button" class="btn btn-sm btn-ghost text-rose-600" @click="removeComponent(i)" title="{{ __('Remove') }}"><x-icon name="x" class="w-4 h-4"/></button></td>
                        </tr>
                    </template>
                    <tr x-show="! components.length"><td colspan="6" class="text-center text-muted py-6">{{ __('Search above to add components.') }}</td></tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50">
                            <td colspan="4" class="px-4 py-2 text-right text-sm font-medium">{{ __('Sum of component prices') }}</td>
                            <td class="num font-semibold tabular-nums" x-text="fmt(kitTotal())"></td>
                            <td><button type="button" class="btn btn-sm btn-secondary" @click="recalc()" title="{{ __('Set selling price to the sum of components') }}">{{ __('Recalculate') }}</button></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @foreach($errors->keys() as $key)
                @if(\Illuminate\Support\Str::startsWith($key, 'components.'))<p class="text-xs text-rose-600">{{ $errors->first($key) }}</p>@endif
            @endforeach
        </div>

        {{-- ---------------------------------------------------------------- Compliance --}}
        <div x-show="tab === 'compliance'" x-cloak class="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 max-w-3xl">
            <x-input name="hsn_code" :label="__('HSN / tax code')" :value="$product->hsn_code"/>
            <x-input name="pharmacy_schedule" :label="__('Drug schedule')" :value="$product->pharmacy_schedule" :placeholder="__('e.g. OTC, H, H1')"/>
            <x-input name="generic_name" :label="__('Generic name')" :value="$product->generic_name"/>
            <x-input name="manufacturer" :label="__('Manufacturer')" :value="$product->manufacturer"/>
        </div>
    </div>

    <div class="flex items-center gap-2 sticky bottom-0 bg-surface/90 backdrop-blur py-3">
        <button type="submit" class="btn btn-primary">{{ $product->exists ? __('Save changes') : __('Create product') }}</button>
        <a href="{{ $product->exists ? route('products.show', $product) : route('products.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        <span class="text-xs text-muted ml-auto" x-show="type === 'variant'">{{ __('Variants removed from the list are deleted on save.') }}</span>
    </div>
</form>
@endsection

@push('scripts')
<script>
function productForm(cfg) {
    return {
        tab: cfg.tab || 'general',
        productId: cfg.productId,
        type: cfg.type || 'simple',
        barcode: cfg.barcode || '',
        selling: cfg.selling ?? 0,
        cost: cfg.cost ?? 0,
        mrp: cfg.mrp ?? '',
        markup: cfg.markup ?? '',
        unitId: cfg.unitId ?? '',
        purchaseUnitId: cfg.purchaseUnitId ?? '',
        units: cfg.units || [],
        variants: cfg.variants || [],
        components: cfg.components || [],
        soldByWeight: !! cfg.soldByWeight,
        trackExpiry: !! cfg.trackExpiry,
        prefix: cfg.barcodePrefix || '20',

        tabs() {
            const t = [
                { key: 'general', label: @js(__('General')) },
                { key: 'pricing', label: @js(__('Pricing & Tax')) },
                { key: 'inventory', label: @js(__('Inventory')) },
            ];
            if (this.type === 'variant') t.push({ key: 'variants', label: @js(__('Variants')) });
            if (this.type === 'kit') t.push({ key: 'kit', label: @js(__('Kit')) });
            t.push({ key: 'compliance', label: @js(__('Compliance')) });
            return t;
        },

        // FR-PRD-05 live margin / markup / profit
        get profit() { return (+this.selling || 0) - (+this.cost || 0); },
        get margin() { const s = +this.selling || 0; return s > 0 ? this.profit / s * 100 : null; },
        get markupCalc() { const c = +this.cost || 0; return c > 0 ? this.profit / c * 100 : null; },
        fmt(n) { return (n === null || isNaN(n)) ? '—' : (+n).toFixed(2); },
        applyMarkup() {
            if (this.markup === '' || this.markup === null || ! (+this.cost)) return;
            this.selling = (+this.cost * (1 + (+this.markup) / 100)).toFixed(2);
        },

        // Units: purchase unit limited to the stock unit's measurement category (FR-UOM-03)
        unitCategory(id) { const u = this.units.find(u => String(u.id) === String(id)); return u ? u.category_id : null; },
        purchaseUnits() { const cat = this.unitCategory(this.unitId); return cat ? this.units.filter(u => u.category_id === cat) : []; },
        unitChanged() {
            if (this.purchaseUnitId && this.unitCategory(this.purchaseUnitId) !== this.unitCategory(this.unitId)) this.purchaseUnitId = '';
        },

        changeType(e) {
            const next = e.target.value;
            if (this.type === 'variant' && next !== 'variant' && this.variants.length
                && ! confirm(@js(__("Switching away from Variant deletes this product's variants when you save. Continue?")))) {
                e.target.value = this.type;
                return;
            }
            this.type = next;
            if ((this.tab === 'variants' && next !== 'variant') || (this.tab === 'kit' && next !== 'kit')) this.tab = 'general';
            if (next === 'variant' && ! this.variants.length) this.addVariant();
            if (next === 'variant') this.tab = 'variants';
            if (next === 'kit') this.tab = 'kit';
        },

        addVariant() { this.variants.push({ id: '', name: '', sku: '', barcode: '', selling_price: '', cost_price: '', mrp: '', is_active: true }); },
        removeVariant(i) { this.variants.splice(i, 1); },

        addComponent(d) {
            if (this.type !== 'kit') return;
            if (this.productId && String(d.product_id) === String(this.productId)) { alert(@js(__('A kit cannot contain itself.')));
 return; }
            const i = this.components.findIndex(c => String(c.component_product_id) === String(d.product_id) && String(c.component_variant_id || '') === String(d.variant_id || ''));
            if (i >= 0) { this.components[i].qty = (+this.components[i].qty || 0) + 1; return; }
            this.components.push({ component_product_id: d.product_id, component_variant_id: d.variant_id || '', name: d.name, sku: d.sku, qty: 1, selling_price: d.selling_price || 0 });
        },
        removeComponent(i) { this.components.splice(i, 1); },
        kitTotal() { return this.components.reduce((s, c) => s + (+c.qty || 0) * (+c.selling_price || 0), 0); },
        recalc() { this.selling = this.kitTotal().toFixed(2); },

        // FR-PRD-03: in-store EAN-13 = prefix + timestamp-based counter + check digit
        generateBarcode() {
            const prefix = String(this.prefix || '20').replace(/\D/g, '').slice(0, 6) || '20';
            const need = 12 - prefix.length;
            const stamp = (Date.now().toString() + String(Math.floor(Math.random() * 1000)).padStart(3, '0')).slice(-need);
            const body = prefix + stamp;
            let sum = 0;
            for (let i = 0; i < 12; i++) sum += (+body[i]) * (i % 2 === 0 ? 1 : 3);
            this.barcode = body + String((10 - (sum % 10)) % 10);
        },

        init() {
            this.variants.forEach(v => { v.is_active = (v.is_active === true || v.is_active === 1 || v.is_active === '1'); });
            this.$nextTick(() => { if (this.$refs.purchaseUnit) this.$refs.purchaseUnit.value = this.purchaseUnitId || ''; });
        }
    }
}
</script>
@endpush
