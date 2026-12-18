@extends('layouts.app')
@section('title', $transfer->exists ? __('Edit :number', ['number' => $transfer->number]) : __('New transfer'))

@section('content')
<x-page-header :title="$transfer->exists ? __('Edit :number', ['number' => $transfer->number]) : __('New stock transfer')"
               :subtitle="__('Stock leaves the source on Dispatch and arrives at the destination on Receive; nothing moves while the transfer is a draft.')"
               :back="$transfer->exists ? route('transfers.show', $transfer) : route('transfers.index')"/>

<form method="post" action="{{ $transfer->exists ? route('transfers.update', $transfer) : route('transfers.store') }}"
      x-data="transferForm(@js($lines), @js((int) old('from_store_id', $transfer->from_store_id)), @js(route('batches.lookup')))"
      x-on:product-picked.window="addLine($event.detail)" class="space-y-5">
    @csrf
    @if($transfer->exists) @method('PUT') @endif

    <x-card :title="__('Header')">
        <div class="grid md:grid-cols-4 gap-4">
            <div>
                <label for="from_store_id" class="block text-sm font-medium text-ink mb-1">{{ __('From store') }} <span class="text-rose-500">*</span></label>
                <select id="from_store_id" name="from_store_id" x-model="from_store_id" @change="reloadBatches()" required class="form-select {{ $errors->has('from_store_id') ? 'is-invalid' : '' }}">
                    <option value="">{{ __('— Source —') }}</option>
                    @foreach($stores as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
                @error('from_store_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <x-select name="to_store_id" :label="__('To store')" :options="$stores" :value="$transfer->to_store_id" required :placeholder="__('— Destination —')"/>
            <x-input name="transfer_date" type="date" :label="__('Transfer date')" :value="$transfer->transfer_date?->toDateString()" required/>
            <x-input name="expected_arrival_date" type="date" :label="__('Expected arrival')" :value="$transfer->expected_arrival_date?->toDateString()"/>
        </div>
        <div class="mt-4 grid md:grid-cols-4 gap-4">
            <x-textarea name="notes" :label="__('Notes')" :value="$transfer->notes" rows="2" class="md:col-span-3"/>
            <div class="pt-6">
                @if($canTransfer)
                    @if(! $transfer->exists || $transfer->status === 'requested')
                        <x-checkbox name="as_request" :label="__('Save as request')" :help="__('The source store approves it before dispatch (FR-TRF-09).')" :checked="$transfer->status === 'requested'"/>
                    @endif
                @else
                    <input type="hidden" name="as_request" value="1">
                    <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">{!! __('You can raise a :request; a user with the transfer permission at the source approves and dispatches it (FR-TRF-09).', ['request' => '<strong>'.__('request').'</strong>']) !!}</p>
                @endif
            </div>
        </div>
    </x-card>

    <x-card :title="__('Lines')" :padding="false">
        <x-slot:actions><span class="text-xs text-muted" x-text="(lines.length === 1 ? @js(__(':count line')) : @js(__(':count lines'))).replace(':count', lines.length) + ' · ' + @js(__(':qty units')).replace(':qty', fmt(totalQty))"></span></x-slot:actions>
        <div class="px-5 py-4 border-b border-slate-100">
            <x-product-picker :store="old('from_store_id', $transfer->from_store_id) ?: current_store()?->id"/>
            <p class="text-xs text-muted mt-1">{{ __('Stock shown in the results is for the source store selected when the page opened. Batch-tracked items pick a batch in FEFO order.') }}</p>
        </div>

        <div class="overflow-x-auto">
            <table class="table-list">
                <thead>
                <tr>
                    <th>{{ __('Product') }}</th>
                    <th class="num w-36">{{ __('Available at source') }}</th>
                    <th class="num w-32">{{ __('Qty') }}</th>
                    <th class="w-72">{{ __('Batch') }}</th>
                    <th>{{ __('Line notes') }}</th>
                    <th class="w-10"></th>
                </tr>
                </thead>
                <tbody>
                <template x-if="lines.length === 0">
                    <tr><td colspan="6" class="text-center text-muted py-8">{{ __('No lines yet — pick a product above (F8 focuses the search box).') }}</td></tr>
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
                            <div class="text-xs text-muted" x-text="l.sku"></div>
                        </td>
                        <td class="num text-muted">
                            <template x-if="l.on_hand !== null && l.on_hand !== undefined"><span><span x-text="l.on_hand"></span> <span x-text="l.unit"></span></span></template>
                            <template x-if="l.on_hand === null || l.on_hand === undefined"><span>{{ __('—') }}</span></template>
                        </td>
                        <td class="num">
                            <input type="number" step="0.0001" min="0.0001" :name="'lines['+i+'][qty]'" x-model="l.qty" :data-qty="i" class="form-input form-input-sm text-right" required
                                   :class="l.on_hand !== null && l.on_hand !== undefined && parseFloat(l.qty) > parseFloat(l.on_hand) ? 'border-rose-400' : ''">
                        </td>
                        <td>
                            <template x-if="l.track_batches">
                                <div>
                                    <select :name="'lines['+i+'][batch_number]'" x-model="l.batch_number" class="form-select form-input-sm" required>
                                        <option value="">{{ __('— Choose batch (FEFO) —') }}</option>
                                        <template x-for="(b, bi) in l.batches" :key="b.id">
                                            <option :value="b.batch_number" x-text="b.batch_number + (b.expires_at ? ' · ' + @js(__('exp :date')).replace(':date', b.expires_at) : '') + ' · ' + b.on_hand + (bi === 0 ? ' ' + @js(__('(first to expire)')) : '') + (b.status === 'expired' ? ' · ' + @js(__('EXPIRED')) : '')"></option>
                                        </template>
                                    </select>
                                    <p class="text-xs text-muted mt-1" x-show="l.batches.length === 0 && l.loaded">{{ __('No batch with stock at the source store.') }}</p>
                                </div>
                            </template>
                            <template x-if="!l.track_batches">
                                <input type="hidden" :name="'lines['+i+'][batch_number]'" value="">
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
    </x-card>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary" :disabled="lines.length === 0"><x-icon name="check" class="w-4 h-4"/> {{ $transfer->exists ? __('Save changes') : __('Save transfer') }}</button>
        <a href="{{ $transfer->exists ? route('transfers.show', $transfer) : route('transfers.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        <span class="text-xs text-muted ml-auto">{{ __('Dispatch from the transfer page after you review it; available stock at the source is checked then (FR-TRF-02).') }}</span>
    </div>
</form>
@endsection

@push('scripts')
<script>
function transferForm(initial, fromStoreId, lookupUrl) {
    return {
        from_store_id: fromStoreId || '',
        lines: (initial || []).map(l => ({
            product_id: l.product_id, variant_id: l.variant_id || '', name: l.name, sku: l.sku, unit: l.unit || '',
            track_batches: l.track_batches == 1 || l.track_batches === true,
            qty: l.qty ?? 1, batch_number: l.batch_number || '', notes: l.notes || '', on_hand: l.on_hand ?? null, batches: [], loaded: false,
        })),
        init() { this.reloadBatches(); },
        addLine(p) {
            this.lines.push({
                product_id: p.product_id, variant_id: p.variant_id || '', name: p.name, sku: p.sku, unit: p.unit || '',
                track_batches: !!p.track_batches, qty: 1, batch_number: '', notes: '', on_hand: p.on_hand ?? null, batches: [], loaded: false,
            });
            const i = this.lines.length - 1;
            if (this.lines[i].track_batches) this.loadBatches(i);
            this.$nextTick(() => { const el = document.querySelector('[data-qty="' + i + '"]'); if (el) { el.focus(); el.select(); } });
        },
        async loadBatches(i) {
            const l = this.lines[i];
            if (!l || !l.track_batches || !this.from_store_id) return;
            const url = new URL(lookupUrl, window.location.origin);
            url.searchParams.set('product_id', l.product_id);
            if (l.variant_id) url.searchParams.set('variant_id', l.variant_id);
            url.searchParams.set('store_id', this.from_store_id);
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                l.batches = res.ok ? await res.json() : [];
            } catch (e) { l.batches = []; }
            l.loaded = true;
            if (l.batch_number && !l.batches.find(b => b.batch_number === l.batch_number)) l.batch_number = '';
            if (!l.batch_number && l.batches.length) l.batch_number = l.batches[0].batch_number;   // FEFO default
        },
        reloadBatches() { this.lines.forEach((l, i) => { if (l.track_batches) this.loadBatches(i); }); },
        remove(i) { this.lines.splice(i, 1); },
        get totalQty() { return this.lines.reduce((s, l) => s + (parseFloat(l.qty) || 0), 0); },
        fmt(n) { return (Math.round(n * 10000) / 10000).toLocaleString(undefined, { maximumFractionDigits: 4 }); },
    };
}
</script>
@endpush
