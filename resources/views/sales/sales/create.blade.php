@extends('layouts.app')
@section('title', __('New sale'))

@section('content')
<x-page-header :title="__('New sale')" :subtitle="__('Counter sale: scan or search products, adjust prices, complete. Stock leaves the selected store immediately.')" :back="route('sales.index')"/>

@if(!$store)
    <x-empty-state :title="__('No store available')" :message="__('You are not assigned to an active store, so a sale cannot be recorded.')" icon="store"/>
@else
<form method="post" action="{{ route('sales.store') }}" x-data="saleForm({{ (int) $store->id }}, @js($oldLines))" @submit="if (!lines.length) { $event.preventDefault(); alert(@js(__('Add at least one product.'))); }">
    @csrf
    <div class="grid lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-5">
            <x-card :title="__('Items')" :padding="false">
                <div class="p-5 border-b border-slate-100">
                    <x-product-picker :store="$store->id"/>
                    <p class="text-xs text-muted mt-2">{{ __("Pick a product to add a line (qty 1 at the store's selling price). Picking it again adds one more unit.") }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-list">
                        <thead><tr><th class="min-w-[14rem]">{{ __('Product') }}</th><th class="w-40">{{ __('Batch') }}</th><th class="num w-24">{{ __('Qty') }}</th><th class="num w-32">{{ __('Unit price') }}</th><th class="num w-24">{{ __('Disc %') }}</th><th class="num w-24">{{ __('Tax %') }}</th><th class="num w-32">{{ __('Line total') }}</th><th class="w-10"></th></tr></thead>
                        <tbody>
                        <template x-if="!lines.length">
                            <tr><td colspan="8" class="text-center text-muted py-10">{{ __('No items yet. Scan a barcode or search above (F8).') }}</td></tr>
                        </template>
                        <template x-for="(line, i) in lines" :key="line.key">
                            <tr>
                                <td>
                                    <div class="font-medium" x-text="line.name"></div>
                                    <div class="text-xs text-muted"><span x-text="line.sku"></span> <template x-if="line.on_hand !== null && line.on_hand !== undefined"><span>· <span x-text="line.on_hand"></span> <span x-text="line.unit"></span> {{ __('on hand') }}</span></template></div>
                                    <input type="hidden" :name="`lines[${i}][product_id]`" :value="line.product_id">
                                    <input type="hidden" :name="`lines[${i}][variant_id]`" :value="line.variant_id || ''">
                                    <input type="hidden" :name="`lines[${i}][name]`" :value="line.name">
                                    <input type="hidden" :name="`lines[${i}][sku]`" :value="line.sku">
                                    <input type="hidden" :name="`lines[${i}][unit]`" :value="line.unit || ''">
                                    <input type="hidden" :name="`lines[${i}][track_batches]`" :value="line.track_batches ? 1 : 0">
                                </td>
                                <td>
                                    <template x-if="line.track_batches">
                                        <select :name="`lines[${i}][batch_id]`" x-model="line.batch_id" class="form-select form-input-sm">
                                            <option value="">{{ __('Auto (FEFO)') }}</option>
                                            <template x-for="b in line.batches" :key="b.id">
                                                <option :value="b.id" x-text="batchLabel(b)"></option>
                                            </template>
                                        </select>
                                    </template>
                                    <template x-if="!line.track_batches"><span class="text-muted text-xs">—</span></template>
                                </td>
                                <td class="num"><input type="number" step="0.0001" min="0.0001" :name="`lines[${i}][qty]`" x-model.number="line.qty" class="form-input form-input-sm text-right" required></td>
                                <td class="num"><input type="number" step="0.01" min="0" :name="`lines[${i}][unit_price]`" x-model.number="line.unit_price" class="form-input form-input-sm text-right" required></td>
                                <td class="num"><input type="number" step="0.01" min="0" max="100" :name="`lines[${i}][discount_percent]`" x-model.number="line.discount_percent" class="form-input form-input-sm text-right"></td>
                                <td class="num"><input type="number" step="0.001" min="0" max="100" :name="`lines[${i}][tax_percent]`" x-model.number="line.tax_percent" class="form-input form-input-sm text-right"></td>
                                <td class="num font-medium" x-text="fmt(lineTotal(line))"></td>
                                <td><button type="button" @click="remove(i)" class="btn btn-sm btn-ghost text-rose-600" title="{{ __('Remove') }}"><x-icon name="x" class="w-4 h-4"/></button></td>
                            </tr>
                        </template>
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        <div class="space-y-5">
            <x-card :title="__('Sale details')">
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-ink mb-1">{{ __('Store') }} <span class="text-rose-500">*</span></label>
                        <select name="store_id" class="form-select" @change="changeStore($event.target.value)">
                            @foreach($stores as $s)<option value="{{ $s->id }}" @selected($s->id === $store->id)>{{ $s->name }} ({{ $s->code }})</option>@endforeach
                        </select>
                        <p class="text-xs text-muted mt-1">{{ __('Prices and batches come from this store.') }}</p>
                    </div>
                    <x-input name="customer_name" :label="__('Customer')" :placeholder="__('Walk-in')"/>
                    <x-input name="sold_at" :label="__('Sold at')" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" required/>
                    <x-textarea name="notes" :label="__('Notes')" rows="2"/>
                </div>
            </x-card>

            <x-card :title="__('Totals')">
                <dl class="text-sm space-y-1.5">
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Items') }}</dt><dd><span x-text="lines.length"></span> {{ __('lines') }} · <span x-text="totalQty()"></span> {{ __('units') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Subtotal') }}</dt><dd x-text="fmt(subtotal())"></dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Discount') }}</dt><dd>− <span x-text="fmt(discount())"></span></dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Tax') }}</dt><dd x-text="fmt(tax())"></dd></div>
                    <div class="flex justify-between text-lg font-bold border-t border-slate-200 pt-2"><dt>{{ __('Total') }}</dt><dd>{{ config('corestock.currency_symbol') }} <span x-text="fmt(total())"></span></dd></div>
                </dl>
                <div class="mt-5 flex flex-col gap-2">
                    <button type="submit" class="btn btn-primary justify-center" :disabled="!lines.length"><x-icon name="check" class="w-4 h-4"/> {{ __('Complete sale') }}</button>
                    <a href="{{ route('sales.index') }}" class="btn btn-ghost justify-center">{{ __('Cancel') }}</a>
                </div>
            </x-card>
        </div>
    </div>
</form>
@endif
@endsection

@push('scripts')
<script>
function saleForm(storeId, oldLines) {
    return {
        storeId,
        lines: [],
        seq: 0,
        init() {
            (oldLines || []).forEach(l => this.push({
                product_id: l.product_id, variant_id: l.variant_id || null, name: l.name || @js(__('Product #:id')).replace(':id', l.product_id), sku: l.sku || '',
                unit: l.unit || '', selling_price: l.unit_price, track_batches: !!Number(l.track_batches), on_hand: null,
            }, l));
            window.addEventListener('product-picked', (e) => this.addLine(e.detail));
        },
        addLine(p) {
            const existing = this.lines.find(l => l.product_id == p.product_id && (l.variant_id || null) == (p.variant_id || null));
            if (existing) { existing.qty = Math.round((Number(existing.qty) + 1) * 10000) / 10000; return; }
            this.push(p);
        },
        push(p, old) {
            const line = {
                key: ++this.seq, product_id: p.product_id, variant_id: p.variant_id || null, name: p.name, sku: p.sku, unit: p.unit || '',
                qty: old ? Number(old.qty) || 1 : 1,
                unit_price: old ? Number(old.unit_price) || 0 : Number(p.selling_price) || 0,
                discount_percent: old ? Number(old.discount_percent) || 0 : 0,
                tax_percent: old ? Number(old.tax_percent) || 0 : 0,
                track_batches: !!p.track_batches, batch_id: old ? (old.batch_id || '') : '', batches: [], on_hand: p.on_hand ?? null,
            };
            this.lines.push(line);
            if (line.track_batches) this.loadBatches(line);
        },
        async loadBatches(line) {
            try {
                const url = new URL('{{ route('batches.lookup') }}', window.location.origin);
                url.searchParams.set('product_id', line.product_id);
                if (line.variant_id) url.searchParams.set('variant_id', line.variant_id);
                url.searchParams.set('store_id', this.storeId);
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const json = await res.json();
                line.batches = Array.isArray(json) ? json : (json.data || json.batches || []);
            } catch (e) { line.batches = []; }
        },
        batchLabel(b) {
            const parts = [b.batch_number || b.number || ('#' + b.id)];
            if (b.expires_at) parts.push(@js(__('exp :date')).replace(':date', String(b.expires_at).substring(0, 10)));
            if (b.on_hand !== undefined && b.on_hand !== null) parts.push(@js(__(':qty on hand')).replace(':qty', b.on_hand));
            return parts.join(' · ');
        },
        remove(i) { this.lines.splice(i, 1); },
        changeStore(id) {
            if (this.lines.length && !confirm(@js(__('Changing the store clears the items. Continue?')))) { this.$el.querySelector('[name=store_id]').value = this.storeId; return; }
            window.location = '{{ route('sales.create') }}?store_id=' + id;
        },
        lineNet(l) { return (Number(l.qty) || 0) * (Number(l.unit_price) || 0) * (1 - (Number(l.discount_percent) || 0) / 100); },
        lineTotal(l) { return this.lineNet(l) * (1 + (Number(l.tax_percent) || 0) / 100); },
        subtotal() { return this.lines.reduce((s, l) => s + (Number(l.qty) || 0) * (Number(l.unit_price) || 0), 0); },
        discount() { return this.lines.reduce((s, l) => s + (Number(l.qty) || 0) * (Number(l.unit_price) || 0) * (Number(l.discount_percent) || 0) / 100, 0); },
        tax() { return this.lines.reduce((s, l) => s + this.lineNet(l) * (Number(l.tax_percent) || 0) / 100, 0); },
        total() { return this.subtotal() - this.discount() + this.tax(); },
        totalQty() { return Math.round(this.lines.reduce((s, l) => s + (Number(l.qty) || 0), 0) * 10000) / 10000; },
        fmt(n) { return (Math.round(n * 100) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    }
}
</script>
@endpush
