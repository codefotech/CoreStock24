@props(['store' => null])
{{--
    Reusable product search box for line-item forms. Searches name / SKU / barcode via /lookup/products
    (F8 or a scanner into this box also works: an exact SKU/barcode match is chosen instantly).
    Emits a "product-picked" event on the window with {product_id, variant_id, name, sku, unit, cost_price,
    selling_price, track_batches, on_hand}. Pages listen with x-on:product-picked.window="addLine($event.detail)".
--}}
<div x-data="productPicker({{ $store ? (int) $store : 'null' }})" class="relative" {{ $attributes }}>
    <label class="relative block">
        <span class="absolute inset-y-0 left-3 flex items-center text-muted"><x-icon name="barcode" class="w-4 h-4"/></span>
        <input type="text" x-ref="input" x-model="q" @input.debounce.250ms="search()" @keydown.enter.prevent="pickFirst()"
               @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @focus="if (results.length) open = true"
               placeholder="{{ __('Search product by name, SKU or barcode — or scan (F8)') }}" class="form-input pl-9" autocomplete="off">
    </label>
    <div x-show="open && results.length" @click.away="open = false" x-cloak
         class="absolute z-30 mt-1 w-full max-h-72 overflow-auto rounded-xl bg-white shadow-lg border border-slate-100">
        <template x-for="(r, i) in results" :key="r.key">
            <button type="button" @click="pick(r)" :class="i === cursor ? 'bg-primary-50' : ''"
                    class="w-full text-left px-4 py-2 text-sm hover:bg-primary-50 flex items-center justify-between gap-3">
                <span class="min-w-0">
                    <span class="block font-medium truncate" x-text="r.name"></span>
                    <span class="block text-xs text-muted" x-text="r.sku + (r.barcode ? ' · ' + r.barcode : '')"></span>
                </span>
                <span class="text-xs text-muted whitespace-nowrap" x-text="(r.on_hand !== null ? r.on_hand + ' ' + r.unit : '')"></span>
            </button>
        </template>
    </div>
</div>
@once
@push('scripts')
<script>
function productPicker(storeId) {
    return {
        q: '', results: [], open: false, cursor: 0, storeId,
        async search() {
            if (this.q.trim().length < 1) { this.results = []; this.open = false; return; }
            const url = new URL('{{ route('lookup.products') }}', window.location.origin);
            url.searchParams.set('q', this.q.trim());
            if (this.storeId) url.searchParams.set('store_id', this.storeId);
            const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
            this.results = await res.json();
            this.cursor = 0;
            this.open = this.results.length > 0;
            const exact = this.results.find(r => r.exact);
            if (exact && this.results.length === 1) this.pick(exact);
        },
        move(d) { this.cursor = Math.max(0, Math.min(this.results.length - 1, this.cursor + d)); },
        pickFirst() { if (this.results[this.cursor]) this.pick(this.results[this.cursor]); },
        pick(r) {
            window.dispatchEvent(new CustomEvent('product-picked', { detail: r }));
            this.q = ''; this.results = []; this.open = false;
            this.$nextTick(() => this.focusInput());
        },
        init() {
            window.addEventListener('keydown', (e) => { if (e.key === 'F8') { e.preventDefault(); this.focusInput(); } });
        },
        // $refs is not reliable from inside the x-for result list, so look the box up from the component root.
        focusInput() {
            const el = this.$root && this.$root.querySelector('input[type=text]');
            if (el) el.focus();
        }
    }
}
</script>
@endpush
@endonce
