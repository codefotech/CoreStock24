@extends('layouts.app')
@section('title', $purchase->exists ? __('Edit :number', ['number' => $purchase->number]) : __('New purchase'))

@section('content')
<x-page-header :title="$purchase->exists ? __('Edit :number', ['number' => $purchase->number]) : __('New purchase')" :subtitle="$purchase->exists ? __('Status: :status', ['status' => __(\App\Models\Purchase::STATUSES[$purchase->status] ?? $purchase->status)]) : __('Order stock from a supplier for one receiving store.')" :back="$purchase->exists ? route('purchases.show', $purchase) : route('purchases.index')"/>

<form method="post" action="{{ $purchase->exists ? route('purchases.update', $purchase) : route('purchases.store') }}" enctype="multipart/form-data"
      x-data="purchaseForm(@js([
          'lines' => $lines,
          'units' => $units,
          'purchaseUnits' => $purchaseUnits,
          'terms' => $supplierTerms,
          'supplier_id' => old('supplier_id', $purchase->supplier_id),
          'purchase_date' => old('purchase_date', $purchase->purchase_date?->toDateString()),
          'due_date' => old('due_date', $purchase->due_date?->toDateString()),
          'rate' => old('exchange_rate_to_base', $purchase->exchange_rate_to_base ?: 1),
          'symbol' => \App\Services\Money::base()->symbol,
          'currency' => old('currency_code', $purchase->currency_code ?? \App\Services\Money::base()->code),
          'rates' => \App\Models\Currency::active()->get()->mapWithKeys(fn ($c) => [$c->code => round(\App\Services\Money::rateToBase($c->code), 8)])->all(),
      ]))" class="space-y-5">
    @csrf
    @if($purchase->exists) @method('PUT') @endif

    <x-card :title="__('Header')">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label for="supplier_id" class="block text-sm font-medium text-ink mb-1">{{ __('Supplier') }}<span class="text-rose-500"> *</span></label>
                <select id="supplier_id" name="supplier_id" x-model="supplier_id" @change="updateDue()" required class="form-select {{ $errors->has('supplier_id') ? 'is-invalid' : '' }}">
                    <option value="">{{ __('— Choose supplier —') }}</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}{{ $s->is_active ? '' : ' '.__('(inactive)') }}</option>
                    @endforeach
                </select>
                @error('supplier_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <x-select name="store_id" :label="__('Receiving store')" :options="$stores->pluck('name', 'id')->all()" :value="$purchase->store_id" required :placeholder="__('— Choose store —')"/>
            <div>
                <label for="purchase_date" class="block text-sm font-medium text-ink mb-1">{{ __('Purchase date') }}<span class="text-rose-500"> *</span></label>
                <input type="date" id="purchase_date" name="purchase_date" x-model="purchase_date" @change="updateDue()" required class="form-input {{ $errors->has('purchase_date') ? 'is-invalid' : '' }}">
                @error('purchase_date')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="due_date" class="block text-sm font-medium text-ink mb-1">{{ __('Due date') }}</label>
                <input type="date" id="due_date" name="due_date" x-model="due_date" @input="dueTouched = true" class="form-input {{ $errors->has('due_date') ? 'is-invalid' : '' }}">
                <p class="text-xs text-muted mt-1">{{ __('Defaults to purchase date + supplier terms') }} (<span x-text="(terms[supplier_id] ?? 0) + ' ' + @js(__('days'))"></span>).</p>
                @error('due_date')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <x-input name="supplier_invoice_number" :label="__('Supplier invoice no.')" :value="$purchase->supplier_invoice_number"/>
            <div class="grid grid-cols-2 gap-3">
                @php($baseCode = \App\Services\Money::base()->code)
                <div>
                    <label for="currency_code" class="block text-sm font-medium text-ink mb-1">{{ __('Currency') }}<span class="text-rose-500"> *</span></label>
                    <select id="currency_code" name="currency_code" x-model="currency" @change="rate = rates[currency] || 1" class="form-select {{ $errors->has('currency_code') ? 'is-invalid' : '' }}" required>
                        @foreach(\App\Models\Currency::active()->orderByDesc('is_base')->orderBy('code')->get() as $cur)
                            <option value="{{ $cur->code }}">{{ $cur->code }} · {{ $cur->name }}</option>
                        @endforeach
                    </select>
                    @error('currency_code')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="exchange_rate_to_base" class="block text-sm font-medium text-ink mb-1">{{ __('Rate to :currency', ['currency' => $baseCode]) }}<span class="text-rose-500"> *</span></label>
                    <input type="number" step="0.000001" min="0.000001" id="exchange_rate_to_base" name="exchange_rate_to_base" x-model.number="rate" required class="form-input {{ $errors->has('exchange_rate_to_base') ? 'is-invalid' : '' }}">
                    @error('exchange_rate_to_base')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            <x-textarea name="notes" :label="__('Notes')" :value="$purchase->notes" rows="2" class="md:col-span-2"/>
            <div>
                <label class="block text-sm font-medium text-ink mb-1">{{ __('Invoice attachment') }} <span class="text-muted font-normal">{{ __('(PDF / image / document, ≤ 10 MB)') }}</span></label>
                <input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.doc,.docx,.xls,.xlsx" class="block text-sm text-muted file:mr-3 file:btn file:btn-secondary file:btn-sm">
                @if($purchase->attachment_path)
                    <p class="text-xs text-muted mt-1">{{ __('Current:') }} <a href="{{ asset('storage/'.$purchase->attachment_path) }}" target="_blank" class="text-primary hover:underline">{{ basename($purchase->attachment_path) }}</a> {{ __('— uploading a new file replaces it.') }}</p>
                @endif
                @error('attachment')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </x-card>

    <x-card :title="__('Lines')" :padding="false">
        <x-slot:actions><span class="text-xs text-muted" x-text="lines.length + ' ' + (lines.length === 1 ? @js(__('line')) : @js(__('lines')))"></span></x-slot:actions>
        <div class="px-5 py-4 border-b border-slate-100">
            <x-product-picker x-on:product-picked.window="addLine($event.detail)"/>
            @error('lines')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
        </div>
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr>
                    <th class="min-w-[220px]">{{ __('Product') }}</th>
                    <th class="w-28">{{ __('Qty') }}</th>
                    <th class="w-32">{{ __('Unit') }}</th>
                    <th class="w-32">{{ __('Unit cost') }}</th>
                    <th class="w-24">{{ __('Disc %') }}</th>
                    <th class="w-24">{{ __('Tax %') }}</th>
                    <th class="num w-32">{{ __('Line total') }}</th>
                    <th class="w-10"></th>
                </tr></thead>
                <tbody>
                <template x-if="lines.length === 0">
                    <tr><td colspan="8" class="text-center text-muted py-10">{{ __('Search a product above (or scan with F8) to add a line.') }}</td></tr>
                </template>
                <template x-for="(line, i) in lines" :key="line.key">
                    <tr class="align-top">
                        <td>
                            <input type="hidden" :name="`lines[${i}][product_id]`" :value="line.product_id">
                            <input type="hidden" :name="`lines[${i}][variant_id]`" :value="line.variant_id ?? ''">
                            <input type="hidden" :name="`lines[${i}][name]`" :value="line.name">
                            <input type="hidden" :name="`lines[${i}][sku]`" :value="line.sku">
                            <input type="hidden" :name="`lines[${i}][stock_unit]`" :value="line.stock_unit">
                            <input type="hidden" :name="`lines[${i}][track_batches]`" :value="line.track_batches ? 1 : 0">
                            <input type="hidden" :name="`lines[${i}][unit_factor]`" :value="line.unit_factor">
                            <div class="font-medium text-ink" x-text="line.name"></div>
                            <div class="text-xs text-muted"><span x-text="line.sku"></span> · {{ __('stock unit') }} <span x-text="line.stock_unit"></span>
                                <template x-if="Number(line.unit_factor) !== 1"><span>· 1 <span x-text="unitCode(line.unit_id)"></span> = <span x-text="fmtQty(line.unit_factor)"></span> <span x-text="line.stock_unit"></span></span></template>
                            </div>
                            <template x-if="line.track_batches">
                                <div class="mt-2 grid grid-cols-2 lg:grid-cols-5 gap-2 rounded-lg bg-amber-50/60 border border-amber-100 p-2">
                                    <div><label class="block text-[11px] text-muted">{{ __('Batch no.') }} *</label><input type="text" :name="`lines[${i}][batch_number]`" x-model="line.batch_number" class="form-input form-input-sm" required></div>
                                    <div><label class="block text-[11px] text-muted">{{ __('Manufactured') }}</label><input type="date" :name="`lines[${i}][manufactured_at]`" x-model="line.manufactured_at" class="form-input form-input-sm"></div>
                                    <div><label class="block text-[11px] text-muted">{{ __('Expires') }}</label><input type="date" :name="`lines[${i}][expires_at]`" x-model="line.expires_at" class="form-input form-input-sm"></div>
                                    <div><label class="block text-[11px] text-muted">{{ __('Batch selling price') }}</label><input type="number" step="0.0001" min="0" :name="`lines[${i}][batch_selling_price]`" x-model="line.batch_selling_price" class="form-input form-input-sm"></div>
                                    <div><label class="block text-[11px] text-muted">{{ __('Batch MRP') }}</label><input type="number" step="0.0001" min="0" :name="`lines[${i}][batch_mrp]`" x-model="line.batch_mrp" class="form-input form-input-sm"></div>
                                </div>
                            </template>
                        </td>
                        <td><input type="number" step="0.0001" min="0.0001" :name="`lines[${i}][qty]`" x-model.number="line.qty" required class="form-input form-input-sm text-right"></td>
                        <td>
                            <select :name="`lines[${i}][unit_id]`" x-model.number="line.unit_id" @change="unitChanged(line)" class="form-select form-input-sm">
                                <template x-for="u in unitOptions(line)" :key="u.id">
                                    <option :value="u.id" :selected="u.id === Number(line.unit_id)" x-text="u.code + ' — ' + u.name"></option>
                                </template>
                            </select>
                        </td>
                        <td><input type="number" step="0.0001" min="0" :name="`lines[${i}][unit_cost]`" x-model.number="line.unit_cost" required class="form-input form-input-sm text-right"></td>
                        <td><input type="number" step="0.001" min="0" max="100" :name="`lines[${i}][discount_percent]`" x-model.number="line.discount_percent" class="form-input form-input-sm text-right"></td>
                        <td><input type="number" step="0.001" min="0" max="100" :name="`lines[${i}][tax_percent]`" x-model.number="line.tax_percent" class="form-input form-input-sm text-right"></td>
                        <td class="num font-medium pt-3" x-text="fmt(lineTotal(line))"></td>
                        <td class="pt-2"><button type="button" @click="remove(i)" class="btn btn-sm btn-ghost text-rose-600" title="{{ __('Remove') }}"><x-icon name="x" class="w-4 h-4"/></button></td>
                    </tr>
                </template>
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-slate-100 flex justify-end">
            <dl class="w-full max-w-xs text-sm space-y-1.5">
                <div class="flex justify-between"><dt class="text-muted">{{ __('Subtotal') }}</dt><dd class="tabular-nums" x-text="fmt(subtotal())"></dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Discount') }}</dt><dd class="tabular-nums" x-text="'− ' + fmt(discount())"></dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Tax') }}</dt><dd class="tabular-nums" x-text="fmt(tax())"></dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-bold"><dt>{{ __('Grand total') }}</dt><dd class="tabular-nums" x-text="fmt(grand())"></dd></div>
                <div class="flex justify-between text-xs text-muted" x-show="Number(rate) !== 1"><dt>{{ __('In :currency (× rate)', ['currency' => $baseCode]) }}</dt><dd class="tabular-nums" x-text="symbol + ' ' + fmt(grand() * Number(rate || 1))"></dd></div>
                <p class="text-xs text-muted pt-1">{{ __('Totals are recomputed by the server on save.') }}</p>
            </dl>
        </div>
    </x-card>

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" name="action" value="draft" class="btn btn-secondary" :disabled="lines.length === 0">{{ $purchase->exists ? __('Save changes') : __('Save as draft') }}</button>
        @if(! $purchase->exists || $purchase->status === 'draft')
            <button type="submit" name="action" value="submit" class="btn btn-primary" :disabled="lines.length === 0"><x-icon name="paper-airplane" class="w-4 h-4"/> {{ __('Save & submit') }}</button>
        @endif
        <a href="{{ $purchase->exists ? route('purchases.show', $purchase) : route('purchases.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
function purchaseForm(cfg) {
    let seq = 0;
    const num = (v, d = 0) => { const n = parseFloat(v); return isNaN(n) ? d : n; };
    return {
        lines: [], units: cfg.units, purchaseUnits: cfg.purchaseUnits || {}, terms: cfg.terms || {},
        supplier_id: cfg.supplier_id ? String(cfg.supplier_id) : '', purchase_date: cfg.purchase_date || '', due_date: cfg.due_date || '',
        rate: cfg.rate || 1, symbol: cfg.symbol, dueTouched: !!cfg.due_date, currency: cfg.currency, rates: cfg.rates || {},
        init() {
            this.lines = (cfg.lines || []).map(l => this.normalize(l));
            if (!this.due_date) this.updateDue();
        },
        normalize(l) {
            return Object.assign({ key: ++seq, variant_id: null, batch_number: '', manufactured_at: '', expires_at: '', batch_selling_price: '', batch_mrp: '' }, l, {
                qty: num(l.qty, 1), unit_id: l.unit_id ? Number(l.unit_id) : null, unit_factor: num(l.unit_factor, 1), unit_cost: num(l.unit_cost),
                discount_percent: num(l.discount_percent), tax_percent: num(l.tax_percent), track_batches: !!Number(l.track_batches),
            });
        },
        unitByCode(code) { return this.units.find(u => u.code === code); },
        unitById(id) { return this.units.find(u => u.id === Number(id)); },
        unitCode(id) { const u = this.unitById(id); return u ? u.code : ''; },
        unitOptions(line) {
            const stock = this.unitByCode(line.stock_unit);
            if (!stock) return this.units;
            return this.units.filter(u => u.category_id === stock.category_id);
        },
        addLine(p) {
            const stock = this.unitByCode(p.unit);
            const pu = this.purchaseUnits[p.product_id];
            // A variant line keeps the product's purchase unit; the pack factor is product-wide (FR-UOM-04).
            const unitId = pu ? pu.unit_id : (stock ? stock.id : null);
            const factor = pu ? num(pu.factor, 1) : 1;
            this.lines.push(this.normalize({
                product_id: p.product_id, variant_id: p.variant_id ?? null, name: p.name, sku: p.sku, stock_unit: p.unit,
                track_batches: p.track_batches ? 1 : 0, qty: 1, unit_id: unitId, unit_factor: factor,
                unit_cost: Math.round(num(p.cost_price) * factor * 10000) / 10000, discount_percent: 0, tax_percent: 0,
            }));
            this.$nextTick(() => { const inputs = this.$root.querySelectorAll('input[name$="[qty]"]'); const last = inputs[inputs.length - 1]; if (last) last.select(); });
        },
        unitChanged(line) {
            const stock = this.unitByCode(line.stock_unit);
            const chosen = this.unitById(line.unit_id);
            const pu = this.purchaseUnits[line.product_id];
            if (pu && Number(pu.unit_id) === Number(line.unit_id)) line.unit_factor = num(pu.factor, 1);
            else if (stock && chosen) line.unit_factor = Math.round(chosen.factor / stock.factor * 10000) / 10000;
            else line.unit_factor = 1;
        },
        remove(i) { this.lines.splice(i, 1); },
        gross(l) { return num(l.qty) * num(l.unit_cost); },
        disc(l) { return this.gross(l) * num(l.discount_percent) / 100; },
        taxOf(l) { return (this.gross(l) - this.disc(l)) * num(l.tax_percent) / 100; },
        lineTotal(l) { return this.gross(l) - this.disc(l) + this.taxOf(l); },
        subtotal() { return this.lines.reduce((s, l) => s + this.gross(l), 0); },
        discount() { return this.lines.reduce((s, l) => s + this.disc(l), 0); },
        tax() { return this.lines.reduce((s, l) => s + this.taxOf(l), 0); },
        grand() { return this.subtotal() - this.discount() + this.tax(); },
        fmt(n) { return num(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        fmtQty(n) { return num(n).toLocaleString(undefined, { maximumFractionDigits: 4 }); },
        updateDue() {
            if (this.dueTouched || !this.purchase_date) return;
            const days = parseInt(this.terms[this.supplier_id] ?? 0, 10) || 0;
            const d = new Date(this.purchase_date + 'T00:00:00');
            if (isNaN(d.getTime())) return;
            d.setDate(d.getDate() + days);
            const pad = n => String(n).padStart(2, '0');
            this.due_date = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;   // BR-DOC-05
        },
    };
}
</script>
@endpush
