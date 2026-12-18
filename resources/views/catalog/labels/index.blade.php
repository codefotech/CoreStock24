@extends('layouts.app')
@section('title', __('Print labels'))

@section('content')
<x-page-header :title="__('Print labels')" :subtitle="__('Add products and quantities, pick a sheet or roll size and the fields to print (FR-LBL-01).').($store ? ' '.__('Prices and locations are for :store.', ['store' => $store->name]) : '')" :back="route('products.index')"/>

<form method="post" action="{{ route('labels.print') }}" target="_blank" x-data="labelsPage(@js(['items' => $preselected]))" x-on:product-picked.window="add($event.detail)" class="grid grid-cols-1 xl:grid-cols-3 gap-5">
    @csrf
    <div class="xl:col-span-2 space-y-5">
        <x-card :title="__('Products')">
            <x-product-picker :store="$store?->id"/>
            <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                <table class="table-list">
                    <thead><tr><th>{{ __('Product') }}</th><th>{{ __('SKU') }}</th><th>{{ __('Barcode') }}</th><th class="num">{{ __('Price') }}</th><th>{{ __('Location') }}</th><th class="num w-28">{{ __('Labels') }}</th><th class="w-10"></th></tr></thead>
                    <tbody>
                    <template x-for="(it, i) in items" :key="it.key">
                        <tr>
                            <td>
                                <input type="hidden" :name="'items['+i+'][product_id]'" :value="it.product_id">
                                <input type="hidden" :name="'items['+i+'][variant_id]'" :value="it.variant_id || ''">
                                <span class="font-medium" x-text="it.name"></span>
                            </td>
                            <td class="font-mono text-xs" x-text="it.sku"></td>
                            <td class="font-mono text-xs text-muted" x-text="it.barcode || @js(__('(SKU)'))"></td>
                            <td class="num tabular-nums" x-text="(+it.price || 0).toFixed(2)"></td>
                            <td class="text-muted text-xs" x-text="it.location || @js(__('—'))"></td>
                            <td class="num"><input type="number" min="1" max="500" :name="'items['+i+'][qty]'" x-model="it.qty" class="form-input form-input-sm w-20 text-right" required></td>
                            <td><button type="button" class="btn btn-sm btn-ghost text-rose-600" @click="remove(i)" title="{{ __('Remove') }}"><x-icon name="x" class="w-4 h-4"/></button></td>
                        </tr>
                    </template>
                    <tr x-show="! items.length"><td colspan="7" class="text-center text-muted py-8">{{ __('Search above (or scan) to add products.') }}</td></tr>
                    </tbody>
                    <tfoot x-show="items.length">
                        <tr class="bg-slate-50"><td colspan="5" class="px-4 py-2 text-right text-sm font-medium">{{ __('Total labels') }}</td><td class="num font-semibold" x-text="total()"></td><td></td></tr>
                    </tfoot>
                </table>
            </div>
        </x-card>
    </div>

    <div class="space-y-5">
        <x-card :title="__('Layout')">
            <div class="space-y-3">
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="radio" name="layout" value="sheet" x-model="layout" class="mt-1 h-4 w-4 text-primary border-slate-300">
                    <span class="flex-1">
                        <span class="block text-sm font-medium text-ink">{{ __('A4 sheet') }}</span>
                        <select name="sheet" class="form-select mt-1" :disabled="layout !== 'sheet'">
                            @foreach($sheets as $key => $s)<option value="{{ $key }}" @selected($key === '30')>{{ $s['label'] }}</option>@endforeach
                        </select>
                    </span>
                </label>
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="radio" name="layout" value="roll" x-model="layout" class="mt-1 h-4 w-4 text-primary border-slate-300">
                    <span class="flex-1">
                        <span class="block text-sm font-medium text-ink">{{ __('Roll (one label per page)') }}</span>
                        <select name="roll" x-model="roll" class="form-select mt-1" :disabled="layout !== 'roll'">
                            @foreach($rolls as $key => [$w, $h])<option value="{{ $key }}">{{ $w }} × {{ $h }} mm</option>@endforeach
                            <option value="custom">{{ __('Custom size…') }}</option>
                        </select>
                        <span class="grid grid-cols-2 gap-2 mt-2" x-show="layout === 'roll' && roll === 'custom'" x-cloak>
                            <input type="number" name="custom_width" min="10" max="300" step="0.1" placeholder="{{ __('Width mm') }}" class="form-input form-input-sm">
                            <input type="number" name="custom_height" min="10" max="300" step="0.1" placeholder="{{ __('Height mm') }}" class="form-input form-input-sm">
                        </span>
                    </span>
                </label>
            </div>
        </x-card>

        <x-card :title="__('Fields')">
            <div class="space-y-2">
                @foreach($fields as $key => $label)
                    <label class="flex items-center gap-2.5 text-sm cursor-pointer">
                        <input type="checkbox" name="fields[]" value="{{ $key }}" @checked($key !== 'location') class="h-4 w-4 rounded border-slate-300 text-primary"> {{ $label }}
                    </label>
                @endforeach
            </div>
            <p class="text-xs text-muted mt-3">{{ __('Barcodes print as EAN-13 when the code is 13 valid digits, otherwise CODE128. Products without a barcode use their SKU.') }}</p>
        </x-card>

        <button type="submit" class="btn btn-primary w-full justify-center" :disabled="! items.length"><x-icon name="printer" class="w-4 h-4"/> {{ __('Open print page') }}</button>

    </div>
</form>
@endsection

@push('scripts')
<script>
function labelsPage(cfg) {
    return {
        layout: 'sheet', roll: '50x30',
        items: (cfg.items || []).map(it => Object.assign({ key: (it.variant_id ? 'v' + it.variant_id : 'p' + it.product_id) }, it)),
        add(d) {
            const key = d.variant_id ? 'v' + d.variant_id : 'p' + d.product_id;
            const i = this.items.findIndex(it => it.key === key);
            if (i >= 0) { this.items[i].qty = (+this.items[i].qty || 0) + 1; return; }
            this.items.push({ key, product_id: d.product_id, variant_id: d.variant_id || null, name: d.name, sku: d.sku, barcode: d.barcode || '', price: d.selling_price || 0, location: d.location || '', qty: 1 });
        },
        remove(i) { this.items.splice(i, 1); },
        total() { return this.items.reduce((s, it) => s + (+it.qty || 0), 0); }
    }
}
</script>
@endpush
