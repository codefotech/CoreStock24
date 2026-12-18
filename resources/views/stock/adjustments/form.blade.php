@extends('layouts.app')
@section('title', $adjustment->exists ? __('Edit :number', ['number' => $adjustment->number]) : __('New adjustment'))

@section('content')
<x-page-header :title="$adjustment->exists ? __('Edit :number', ['number' => $adjustment->number]) : __('New stock adjustment')"
               :subtitle="__('Quantities are always positive; the direction decides the sign (FR-ADJ-02). Saving keeps the document in draft.')"
               :back="$adjustment->exists ? route('adjustments.show', $adjustment) : route('adjustments.index')"/>

<form method="post" action="{{ $adjustment->exists ? route('adjustments.update', $adjustment) : route('adjustments.store') }}"
      x-data="adjustmentForm(@js($lines))" x-on:product-picked.window="addLine($event.detail)" class="space-y-5">
    @csrf
    @if($adjustment->exists) @method('PUT') @endif

    <x-card :title="__('Header')">
        <div class="grid md:grid-cols-4 gap-4">
            <x-select name="store_id" :label="__('Store')" :options="$stores" :value="$adjustment->store_id" required :placeholder="__('— Choose store —')"/>
            <x-input name="adjustment_date" type="date" :label="__('Date')" :value="$adjustment->adjustment_date?->toDateString()" required/>
            <x-select name="reason_id" :label="__('Reason')" :options="$reasons" :value="$adjustment->reason_id" :placeholder="__('— None —')" :help="__('Opening stock entry posts movements of type Opening.')"/>
            <x-input name="reason_text" :label="__('Free-text reason')" :value="$adjustment->reason_text" :placeholder="__('e.g. Broken during unloading')"/>
        </div>
        <div class="mt-4">
            <x-textarea name="notes" :label="__('Notes')" :value="$adjustment->notes" rows="2"/>
        </div>
    </x-card>

    <x-card :title="__('Lines')" :padding="false">
        <x-slot:actions>
            <span class="text-xs text-muted" x-text="(lines.length === 1 ? @js(__(':count line')) : @js(__(':count lines'))).replace(':count', lines.length)"></span>
        </x-slot:actions>
        <div class="px-5 py-4 border-b border-slate-100">
            <x-product-picker :store="$adjustment->store_id ?? current_store()?->id"/>
            <p class="text-xs text-muted mt-1">{{ __('Search by name, SKU or barcode, or scan. Stock shown in the results is for the store selected when the page opened.') }}</p>
        </div>

        <div class="overflow-x-auto">
            <table class="table-list">
                <thead>
                <tr>
                    <th>{{ __('Product') }}</th>
                    <th class="w-28">{{ __('Direction') }}</th>
                    <th class="num w-32">{{ __('Qty') }}</th>
                    <th class="num w-36">{{ __('Unit cost') }}</th>
                    <th class="w-64">{{ __('Batch / expiry') }}</th>
                    <th>{{ __('Line notes') }}</th>
                    <th class="w-10"></th>
                </tr>
                </thead>
                <tbody>
                <template x-if="lines.length === 0">
                    <tr><td colspan="7" class="text-center text-muted py-8">{{ __('No lines yet — pick a product above (F8 focuses the search box).') }}</td></tr>
                </template>
                <template x-for="(l, i) in lines" :key="i">
                    <tr>
                        <td>
                            <input type="hidden" :name="'lines['+i+'][product_id]'" :value="l.product_id">
                            <input type="hidden" :name="'lines['+i+'][variant_id]'" :value="l.variant_id || ''">
                            <input type="hidden" :name="'lines['+i+'][name]'" :value="l.name">
                            <input type="hidden" :name="'lines['+i+'][sku]'" :value="l.sku">
                            <input type="hidden" :name="'lines['+i+'][unit]'" :value="l.unit || ''">
                            <input type="hidden" :name="'lines['+i+'][track_batches]'" :value="l.track_batches ? 1 : ''">
                            <div class="font-medium" x-text="l.name"></div>
                            <div class="text-xs text-muted"><span x-text="l.sku"></span><template x-if="l.on_hand !== null && l.on_hand !== undefined"><span> · {{ __('on hand') }} <span x-text="l.on_hand"></span> <span x-text="l.unit"></span></span></template></div>
                        </td>
                        <td>
                            <select :name="'lines['+i+'][direction]'" x-model="l.direction" class="form-select form-input-sm" :class="l.direction === 'in' ? 'text-emerald-700' : 'text-rose-700'">
                                <option value="in">{{ __('In (+)') }}</option>
                                <option value="out">{{ __('Out (−)') }}</option>
                            </select>
                        </td>
                        <td class="num">
                            <input type="number" step="0.0001" min="0.0001" :name="'lines['+i+'][qty]'" x-model="l.qty" :data-qty="i" class="form-input form-input-sm text-right" required>
                        </td>
                        <td class="num">
                            @can('products.update_cost')
                                <input type="number" step="0.0001" min="0" :name="'lines['+i+'][unit_cost]'" x-model="l.unit_cost" x-show="l.direction === 'in'" class="form-input form-input-sm text-right" placeholder="{{ __('avg cost') }}">
                                <span x-show="l.direction !== 'in'" class="text-xs text-muted">{{ __('avg cost') }}</span>
                            @else
                                <input type="hidden" :name="'lines['+i+'][unit_cost]'" :value="l.direction === 'in' ? (l.unit_cost ?? '') : ''">
                                <span class="text-xs text-muted" x-text="l.direction === 'in' ? @js(__('product cost')) : @js(__('avg cost'))"></span>
                            @endcan
                        </td>
                        <td>
                            <template x-if="l.track_batches">
                                <div class="flex gap-1">
                                    <input type="text" :name="'lines['+i+'][batch_number]'" x-model="l.batch_number" placeholder="{{ __('Batch no.') }}" class="form-input form-input-sm w-28" required>
                                    <input type="date" :name="'lines['+i+'][expires_at]'" x-model="l.expires_at" class="form-input form-input-sm w-36" title="{{ __("Expiry (In lines; leave blank to keep the batch's or product default)") }}">
                                </div>
                            </template>
                            <template x-if="!l.track_batches"><span class="text-xs text-muted">{{ __('—') }}</span></template>
                        </td>
                        <td><input type="text" :name="'lines['+i+'][notes]'" x-model="l.notes" class="form-input form-input-sm" placeholder="{{ __('Optional') }}"></td>
                        <td class="text-right"><button type="button" @click="remove(i)" class="btn btn-sm btn-ghost text-rose-600" title="{{ __('Remove line') }}"><x-icon name="x" class="w-4 h-4"/></button></td>
                    </tr>
                </template>
                </tbody>
            </table>
        </div>

        <div class="px-5 py-4 border-t border-slate-100 flex flex-wrap items-center justify-end gap-6 text-sm">
            <div>{{ __('Total in') }} <span class="font-semibold text-emerald-600" x-text="'+' + fmt(totalIn)"></span></div>
            <div>{{ __('Total out') }} <span class="font-semibold text-rose-600" x-text="'−' + fmt(totalOut)"></span></div>
            <div>{{ __('Net change') }} <span class="font-bold" :class="net < 0 ? 'text-rose-600' : 'text-emerald-600'" x-text="(net > 0 ? '+' : '') + fmt(net)"></span></div>
        </div>
    </x-card>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary" :disabled="lines.length === 0"><x-icon name="check" class="w-4 h-4"/> {{ __('Save draft') }}</button>
        <a href="{{ $adjustment->exists ? route('adjustments.show', $adjustment) : route('adjustments.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        <span class="text-xs text-muted ml-auto">{{ __('Posting happens from the adjustment page after you review the draft.') }}</span>
    </div>
</form>
@endsection

@push('scripts')
<script>
function adjustmentForm(initial) {
    return {
        lines: (initial || []).map(l => ({
            product_id: l.product_id, variant_id: l.variant_id || '', name: l.name, sku: l.sku, unit: l.unit || '',
            track_batches: l.track_batches == 1 || l.track_batches === true,
            direction: l.direction || 'out', qty: l.qty ?? 1, unit_cost: l.unit_cost ?? '',
            batch_number: l.batch_number || '', expires_at: l.expires_at || '', notes: l.notes || '', on_hand: l.on_hand ?? null,
        })),
        addLine(p) {
            this.lines.push({
                product_id: p.product_id, variant_id: p.variant_id || '', name: p.name, sku: p.sku, unit: p.unit || '',
                track_batches: !!p.track_batches, direction: 'out', qty: 1, unit_cost: p.cost_price ?? '',
                batch_number: '', expires_at: '', notes: '', on_hand: p.on_hand ?? null,
            });
            const i = this.lines.length - 1;
            this.$nextTick(() => { const el = document.querySelector('[data-qty="' + i + '"]'); if (el) { el.focus(); el.select(); } });
        },
        remove(i) { this.lines.splice(i, 1); },
        get totalIn() { return this.lines.filter(l => l.direction === 'in').reduce((s, l) => s + (parseFloat(l.qty) || 0), 0); },
        get totalOut() { return this.lines.filter(l => l.direction === 'out').reduce((s, l) => s + (parseFloat(l.qty) || 0), 0); },
        get net() { return this.totalIn - this.totalOut; },
        fmt(n) { return (Math.round(n * 10000) / 10000).toLocaleString(undefined, { maximumFractionDigits: 4 }); },
    };
}
</script>
@endpush
