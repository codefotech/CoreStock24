@extends('layouts.app')
@section('title', __('Record supplier payment'))

@section('content')
<x-page-header :title="__('Record supplier payment')" :subtitle="__('Pay one or more open purchases for a supplier; anything unallocated becomes supplier credit (FR-PAY-02).')" :back="route('supplier-payments.index')"/>

@php
    $oldAlloc = old('allocations');
    $prefill = [];
    if ($oldAlloc === null && $purchase && (float) $purchase->balance > 0) {
        $prefill = [$purchase->id => round((float) $purchase->balance, 2)];
    }
@endphp

<form method="post" action="{{ route('supplier-payments.store') }}"
      x-data="paymentForm(@js([
          'url' => route('supplier-payments.open-purchases', ['supplier' => '__ID__']),
          'supplier_id' => old('supplier_id', $supplierId),
          'amount' => old('amount', $prefill ? array_sum($prefill) : ''),
          'mode' => old('mode', $prefill ? 'manual' : 'auto'),
          'allocations' => $oldAlloc ?? $prefill,
          'symbol' => config('corestock.currency_symbol'),
      ]))" class="space-y-5">
    @csrf

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <x-card :title="__('Payment')" class="lg:col-span-1">
            <div class="space-y-4">
                <div>
                    <label for="supplier_id" class="block text-sm font-medium text-ink mb-1">{{ __('Supplier') }}<span class="text-rose-500"> *</span></label>
                    <select id="supplier_id" name="supplier_id" x-model="supplier_id" @change="allocations = {}; load()" required class="form-select {{ $errors->has('supplier_id') ? 'is-invalid' : '' }}">
                        <option value="">{{ __('— Choose supplier —') }}</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}">{{ $s->name }}{{ $s->is_active ? '' : ' '.__('(inactive)') }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <x-select name="store_id" :label="__('Store')" :options="$stores->pluck('name', 'id')->all()" :value="$defaultStoreId" required :placeholder="__('— Choose store —')"/>
                <x-input name="payment_date" :label="__('Payment date')" type="date" :value="today()->toDateString()" required/>
                <x-select name="method" :label="__('Method')" :options="array_map(fn ($m) => __($m), $methods)" value="bank_transfer" required/>
                <x-input name="reference" :label="__('Reference')" :placeholder="__('Cheque no., transaction ID, bank ref…')" :help="__('Unique per supplier and method (BR-DOC-07).')"/>
                <div>
                    <label for="amount" class="block text-sm font-medium text-ink mb-1">{{ __('Amount') }}<span class="text-rose-500"> *</span></label>
                    <input type="number" step="0.01" min="0.01" id="amount" name="amount" x-model.number="amount" required class="form-input text-right text-lg font-semibold {{ $errors->has('amount') ? 'is-invalid' : '' }}">
                    @error('amount')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <x-textarea name="notes" :label="__('Notes')" rows="2"/>
            </div>
        </x-card>

        <x-card :title="__('Allocation')" :padding="false" class="lg:col-span-2">
            <x-slot:actions>
                <label class="inline-flex items-center gap-1.5 text-sm cursor-pointer"><input type="radio" name="mode" value="auto" x-model="mode" class="text-primary"> {{ __('Auto (oldest due first)') }}</label>
                <label class="inline-flex items-center gap-1.5 text-sm cursor-pointer ml-3"><input type="radio" name="mode" value="manual" x-model="mode" class="text-primary"> {{ __('Manual') }}</label>
            </x-slot:actions>

            <template x-if="!supplier_id">
                <div class="py-12 text-center text-sm text-muted">{{ __('Choose a supplier to see its open purchases.') }}</div>
            </template>
            <template x-if="supplier_id && loading">
                <div class="py-12 text-center text-sm text-muted">{{ __('Loading open purchases…') }}</div>
            </template>
            <template x-if="supplier_id && !loading && purchases.length === 0">
                <div class="py-12 text-center text-sm text-muted">{{ __('This supplier has no open purchases. The full amount will be recorded as supplier credit.') }}</div>
            </template>

            <template x-if="supplier_id && !loading && purchases.length > 0">
                <div class="overflow-x-auto">
                    <table class="table-list">
                        <thead><tr><th>{{ __('Purchase') }}</th><th>{{ __('Date') }}</th><th>{{ __('Due') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Balance') }}</th><th class="w-44 num">{{ __('Allocate') }}</th></tr></thead>
                        <tbody>
                        <template x-for="p in purchases" :key="p.id">
                            <tr>
                                <td><span class="font-mono text-xs font-semibold" x-text="p.number"></span></td>
                                <td class="whitespace-nowrap" x-text="fmtDate(p.purchase_date)"></td>
                                <td class="whitespace-nowrap"><span x-text="fmtDate(p.due_date)"></span> <template x-if="p.overdue"><span class="ml-1 inline-flex rounded-full bg-rose-50 text-rose-700 px-2 py-0.5 text-[11px] font-semibold">{{ __('Overdue') }}</span></template></td>
                                <td class="num" x-text="fmt(p.total)"></td>
                                <td class="num font-medium" x-text="fmt(p.balance)"></td>
                                <td class="num">
                                    <template x-if="mode === 'manual'">
                                        <div class="flex items-center justify-end gap-1">
                                            <input type="number" step="0.01" min="0" :max="p.balance" :name="`allocations[${p.id}]`" x-model.number="allocations[p.id]" class="form-input form-input-sm text-right w-28">
                                            <button type="button" class="btn btn-sm btn-ghost" title="{{ __('Pay in full') }}" @click="allocations[p.id] = p.balance">{{ __('Full') }}</button>
                                        </div>
                                    </template>
                                    <template x-if="mode === 'auto'">
                                        <span class="text-muted" x-text="fmt(autoPreview()[p.id] || 0)"></span>
                                    </template>
                                </td>
                            </tr>
                        </template>
                        </tbody>
                    </table>
                </div>
            </template>

            <div class="px-5 py-4 border-t border-slate-100 grid grid-cols-3 gap-4 text-sm">
                <div><div class="text-xs text-muted">{{ __('Payment amount') }}</div><div class="font-semibold tabular-nums" x-text="symbol + ' ' + fmt(amount)"></div></div>
                <div><div class="text-xs text-muted">{{ __('Allocated') }}</div><div class="font-semibold tabular-nums" x-text="symbol + ' ' + fmt(allocated())"></div></div>
                <div>
                    <div class="text-xs text-muted">{{ __('Unallocated (supplier credit)') }}</div>
                    <div class="font-semibold tabular-nums" :class="unallocated() < -0.004 ? 'text-rose-600' : (unallocated() > 0.004 ? 'text-amber-700' : 'text-emerald-700')" x-text="symbol + ' ' + fmt(unallocated())"></div>
                    <p class="text-xs text-rose-600" x-show="unallocated() < -0.004">{{ __('Allocations exceed the payment amount.') }}</p>
                </div>
            </div>
        </x-card>
    </div>

    {{-- FR-PAY-03 (cash till check) is out of scope: tills belong to the POS integration, so cash payments are not checked against a till. --}}
    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary" :disabled="!supplier_id || !(amount > 0) || unallocated() < -0.004"><x-icon name="banknotes" class="w-4 h-4"/> {{ __('Record payment') }}</button>
        <a href="{{ route('supplier-payments.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
function paymentForm(cfg) {
    const num = v => { const n = parseFloat(v); return isNaN(n) ? 0 : n; };
    return {
        url: cfg.url, supplier_id: cfg.supplier_id ? String(cfg.supplier_id) : '', amount: cfg.amount === '' ? '' : num(cfg.amount),
        mode: cfg.mode || 'auto', allocations: cfg.allocations || {}, purchases: [], loading: false, symbol: cfg.symbol,
        init() { if (Array.isArray(this.allocations)) this.allocations = {}; this.load(); },
        async load() {
            this.purchases = [];
            if (!this.supplier_id) return;
            this.loading = true;
            try {
                const res = await fetch(this.url.replace('__ID__', this.supplier_id), { headers: { 'Accept': 'application/json' } });
                this.purchases = res.ok ? await res.json() : [];
            } catch (e) { this.purchases = []; }
            this.loading = false;
        },
        autoPreview() {
            const out = {}; let left = num(this.amount);
            for (const p of this.purchases) { if (left <= 0) break; const take = Math.min(left, num(p.balance)); out[p.id] = take; left = Math.round((left - take) * 100) / 100; }
            return out;
        },
        allocated() {
            if (this.mode === 'auto') return Object.values(this.autoPreview()).reduce((s, v) => s + v, 0);
            return this.purchases.reduce((s, p) => s + num(this.allocations[p.id]), 0);
        },
        unallocated() { return num(this.amount) - this.allocated(); },
        fmt(n) { return num(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        fmtDate(d) { if (!d) return '—'; const x = new Date(d + 'T00:00:00'); return isNaN(x) ? d : x.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' }); },
    };
}
</script>
@endpush
