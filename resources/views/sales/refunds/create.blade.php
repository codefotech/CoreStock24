@extends('layouts.app')
@section('title', __('Refund sale :number', ['number' => $sale->number]))

@section('content')
<x-page-header :title="__('Refund against :number', ['number' => $sale->number])" :subtitle="__(':store · sold :date · :customer', ['store' => $sale->store->name, 'date' => $sale->sold_at->translatedFormat(\App\Services\Localization::dateTimePattern()), 'customer' => $sale->customer_name ?: __('Walk-in')])" :back="route('sales.show', $sale)"/>

@php
    $restockDefaults = $reasons->mapWithKeys(fn ($r) => [$r->id => (bool) $r->restocks_by_default])->all();
    $firstReason = old('reason_id', $reasons->first()?->id);
    $initialLines = $sale->lines->map(fn ($l) => [
        'id' => $l->id,
        'qty' => (float) old("lines.{$l->id}.qty", 0),
        'restock' => (bool) old("lines.{$l->id}.restock", $restockDefaults[$firstReason] ?? true),
        'max' => $l->refundableQty(),
        'unit_net' => (float) $l->unit_price * (1 - (float) $l->discount_percent / 100) * (1 + (float) $l->tax_percent / 100),
        'kit' => $l->product->type === 'kit',
    ])->values();
    $threshold = (float) $sale->store->discount_threshold_percent;
@endphp

<form method="post" action="{{ route('refunds.store') }}" x-data="refundForm(@js($initialLines), @js($restockDefaults), @js((string) $firstReason))">
    @csrf
    <input type="hidden" name="sale_id" value="{{ $sale->id }}">
    <div class="grid lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2">
            <x-card :title="__('Lines to refund')" :padding="false">
                <div class="overflow-x-auto">
                    <table class="table-list">
                        <thead><tr><th>{{ __('Product') }}</th><th class="num">{{ __('Sold') }}</th><th class="num">{{ __('Already refunded') }}</th><th class="num w-32">{{ __('Refund qty') }}</th><th class="num">{{ __('Amount') }}</th><th class="w-28">{{ __('Restock') }}</th></tr></thead>
                        <tbody>
                        @foreach($sale->lines as $i => $line)
                            <tr>
                                <td>
                                    <div class="font-medium">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</div>
                                    <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }} · {{ __(':price each', ['price' => money($line->unit_price)]) }}@if($line->discount_percent > 0), {{ __(':percent% off', ['percent' => qty($line->discount_percent)]) }}@endif</div>
                                </td>
                                <td class="num">@qty($line->qty)</td>
                                <td class="num text-muted">@qty($line->refunded_qty)</td>
                                <td class="num">
                                    <input type="number" step="0.0001" min="0" max="{{ $line->refundableQty() }}" name="lines[{{ $line->id }}][qty]" x-model.number="lines[{{ $i }}].qty"
                                           class="form-input form-input-sm text-right" @disabled($line->refundableQty() <= 0)>
                                    <div class="text-xs text-muted mt-0.5">{{ __('max :qty', ['qty' => qty($line->refundableQty())]) }}</div>
                                </td>
                                <td class="num font-medium" x-text="fmt(lineAmount(lines[{{ $i }}]))"></td>
                                <td>
                                    <input type="hidden" name="lines[{{ $line->id }}][restock]" :value="lines[{{ $i }}].restock ? 1 : 0">
                                    @if($line->product->type === 'kit')
                                        <span class="text-xs text-muted">{{ __('Kit: no restock') }}</span>
                                    @else
                                        <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                            <input type="checkbox" x-model="lines[{{ $i }}].restock" class="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200"> {{ __('Restock') }}
                                        </label>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-5 py-3 text-xs text-muted border-t border-slate-100">{{ __('Restocked lines create Return movements at the original sale cost (BR-COST-04). Untick Restock for damaged or scrapped goods.') }}</p>
            </x-card>
        </div>

        <div class="space-y-5">
            <x-card :title="__('Refund details')">
                <div class="space-y-4">
                    <div>
                        <label for="reason_id" class="block text-sm font-medium text-ink mb-1">{{ __('Reason') }} <span class="text-rose-500">*</span></label>
                        <select id="reason_id" name="reason_id" x-model="reasonId" @change="applyReason()" class="form-select" required>
                            @foreach($reasons as $r)<option value="{{ $r->id }}">{{ $r->name }}{{ $r->restocks_by_default ? '' : ' '.__('(no restock)') }}</option>@endforeach
                        </select>
                        <p class="text-xs text-muted mt-1">{{ __("Changing the reason resets the Restock toggles to the reason's default.") }}</p>
                        @error('reason_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <x-textarea name="notes" :label="__('Notes')" rows="3"/>
                </div>
            </x-card>
            <x-card :title="__('Summary')">
                <dl class="text-sm space-y-1.5">
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Sale total') }}</dt><dd>@money($sale->total)</dd></div>
                    <div class="flex justify-between"><dt class="text-muted">{{ __('Units to refund') }}</dt><dd x-text="totalQty()"></dd></div>
                    <div class="flex justify-between text-lg font-bold border-t border-slate-200 pt-2"><dt>{{ __('Refund total') }}</dt><dd>{{ config('corestock.currency_symbol') }} <span x-text="fmt(total())"></span></dd></div>
                </dl>
                @if($threshold > 0)
                    <div class="mt-3 text-xs rounded-lg px-3 py-2" :class="total() > {{ (float) $sale->total * $threshold / 100 }} ? 'bg-amber-50 text-amber-800' : 'bg-slate-50 text-muted'">
                        {{ __('Store threshold: refunds above :percent% of the sale (:amount) need approval permission.', ['percent' => qty($threshold), 'amount' => money($sale->total * $threshold / 100)]) }}
                    </div>
                @endif
                <div class="mt-5 flex flex-col gap-2">
                    <button type="submit" class="btn btn-primary justify-center" :disabled="total() <= 0"><x-icon name="check" class="w-4 h-4"/> {{ __('Complete refund') }}</button>
                    <a href="{{ route('sales.show', $sale) }}" class="btn btn-ghost justify-center">{{ __('Cancel') }}</a>
                </div>
            </x-card>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
function refundForm(lines, defaults, reasonId) {
    return {
        lines, defaults, reasonId,
        applyReason() {
            const d = this.defaults[this.reasonId];
            this.lines.forEach(l => { if (!l.kit) l.restock = d === undefined ? true : !!d; });
        },
        lineAmount(l) { return Math.min(Math.max(Number(l.qty) || 0, 0), l.max) * l.unit_net; },
        total() { return this.lines.reduce((s, l) => s + this.lineAmount(l), 0); },
        totalQty() { return Math.round(this.lines.reduce((s, l) => s + (Number(l.qty) || 0), 0) * 10000) / 10000; },
        fmt(n) { return (Math.round(n * 100) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    }
}
</script>
@endpush
