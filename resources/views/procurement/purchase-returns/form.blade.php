@extends('layouts.app')
@section('title', __('Return against :number', ['number' => $purchase->number]))

@section('content')
<x-page-header :title="__('Return against :number', ['number' => $purchase->number])" :subtitle="$purchase->supplier?->name.' · '.$purchase->store?->name.' · '.__('quantities are in the stock unit')" :back="route('purchases.show', $purchase)"/>

@php
    $rows = $purchase->lines->map(function ($l) {
        $returnable = round($l->receivedStockQty() - (float) $l->returned_qty, 4);
        $old = old('lines.'.$l->id, []);
        return [
            'id' => $l->id,
            'qty' => (float) ($old['qty'] ?? 0),
            'returnable' => $returnable,
            'unit_cost' => round($l->landedUnitCostBase(), 4),
            'tax_percent' => (float) ($old['tax_percent'] ?? $l->tax_percent),
            'deduct_stock' => isset($old['qty']) ? (bool) ($old['deduct_stock'] ?? false) : true,
            'batch_number' => $old['batch_number'] ?? $l->batch_number,
        ];
    })->keyBy('id');
@endphp

<form method="post" action="{{ route('purchase-returns.store') }}" x-data="returnForm(@js($rows))" class="space-y-5">
    @csrf
    <input type="hidden" name="purchase_id" value="{{ $purchase->id }}">

    <x-card :title="__('Lines')" :padding="false">
        <x-slot:actions><span class="text-xs text-muted" x-text="count() + ' ' + @js(__('of :total lines selected', ['total' => $purchase->lines->count()]))"></span></x-slot:actions>
        @error('lines')<p class="px-5 pt-3 text-xs text-rose-600">{{ $message }}</p>@enderror
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr>
                    <th>{{ __('Product') }}</th><th class="num">{{ __('Received (stock)') }}</th><th class="num">{{ __('Already returned') }}</th><th class="num">{{ __('Returnable') }}</th><th class="w-36">{{ __('Return qty') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="w-24">{{ __('Tax %') }}</th><th class="w-36">{{ __('Batch') }}</th><th>{{ __('Deduct stock') }}</th><th class="num">{{ __('Line total') }}</th>
                </tr></thead>
                <tbody>
                @foreach($purchase->lines as $line)
                    @php($r = $rows[$line->id])
                    <tr class="{{ $r['returnable'] <= 0 ? 'opacity-60' : '' }}">
                        <td>
                            <div class="font-medium">{{ $line->product?->name }}@if($line->variant) <span class="text-muted">— {{ $line->variant->name }}</span>@endif</div>
                            <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product?->sku }} · {{ $line->product?->unit?->code }}</div>
                        </td>
                        <td class="num">@qty($line->receivedStockQty())</td>
                        <td class="num">@qty($line->returned_qty)</td>
                        <td class="num font-medium">@qty($r['returnable'])</td>
                        <td>
                            @if($r['returnable'] > 0)
                                <input type="number" step="0.0001" min="0" max="{{ $r['returnable'] }}" name="lines[{{ $line->id }}][qty]" x-model.number="lines[{{ $line->id }}].qty" class="form-input form-input-sm text-right {{ $errors->has('lines.'.$line->id.'.qty') ? 'is-invalid' : '' }}">
                            @else
                                <span class="text-xs text-muted">{{ __('Nothing to return') }}</span>
                            @endif
                        </td>
                        <td class="num text-muted">@money($r['unit_cost'])</td>
                        <td><input type="number" step="0.001" min="0" max="100" name="lines[{{ $line->id }}][tax_percent]" x-model.number="lines[{{ $line->id }}].tax_percent" class="form-input form-input-sm text-right"></td>
                        <td>
                            @if($line->product?->tracksBatches())
                                <input type="text" name="lines[{{ $line->id }}][batch_number]" x-model="lines[{{ $line->id }}].batch_number" placeholder="{{ __('Batch no.') }}" class="form-input form-input-sm {{ $errors->has('lines.'.$line->id.'.batch_number') ? 'is-invalid' : '' }}">
                            @else
                                <span class="text-xs text-muted">—</span>
                            @endif
                        </td>
                        <td>
                            <label class="inline-flex items-center gap-2 text-xs">
                                <input type="hidden" name="lines[{{ $line->id }}][deduct_stock]" value="0">
                                <input type="checkbox" name="lines[{{ $line->id }}][deduct_stock]" value="1" x-model="lines[{{ $line->id }}].deduct_stock" class="h-4 w-4 rounded border-slate-300 text-primary">
                                <span x-text="lines[{{ $line->id }}].deduct_stock ? @js(__('Stock out')) : @js(__('Credit only'))"></span>
                            </label>
                        </td>
                        <td class="num font-medium" x-text="fmt(lineTotal(lines[{{ $line->id }}]))"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-slate-100 flex justify-end">
            <dl class="w-full max-w-xs text-sm space-y-1.5">
                <div class="flex justify-between"><dt class="text-muted">{{ __('Subtotal') }}</dt><dd class="tabular-nums" x-text="fmt(subtotal())"></dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Tax') }}</dt><dd class="tabular-nums" x-text="fmt(tax())"></dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-bold"><dt>{{ __('Return total') }}</dt><dd class="tabular-nums" x-text="fmt(subtotal() + tax())"></dd></div>
            </dl>
        </div>
    </x-card>

    <x-card :title="__('Return details')">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-input name="return_date" :label="__('Return date')" type="date" :value="$return->return_date?->toDateString()" required/>
            <x-textarea name="notes" :label="__('Notes')" rows="2" class="md:col-span-2" :placeholder="__('Reason for return, supplier credit note number…')"/>
        </div>
        <ul class="mt-4 text-xs text-muted list-disc pl-5 space-y-0.5">
            <li>{{ __('Return qty per line cannot exceed received − already returned (BR-DOC-03).') }}</li>
            <li>{{ __('Unit cost is the landed cost per stock unit in :currency (BR-COST-05); the credit is qty × cost × (1 + tax).', ['currency' => config('corestock.base_currency')]) }}</li>
            <li>{{ __('“Deduct stock” posts a Purchase return movement; switch it off for goods already written off by adjustment (FR-PRT-03).') }}</li>
            <li>{{ __('Batch-tracked lines must name the batch being returned (FR-PRT-05).') }}</li>
        </ul>
        <div class="mt-5 flex items-center gap-2">
            <button type="submit" class="btn btn-primary" :disabled="count() === 0">{{ __('Save return as draft') }}</button>
            <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        </div>
    </x-card>
</form>
@endsection

@push('scripts')
<script>
function returnForm(rows) {
    const num = v => { const n = parseFloat(v); return isNaN(n) ? 0 : n; };
    return {
        lines: rows,
        selected() { return Object.values(this.lines).filter(l => num(l.qty) > 0); },
        count() { return this.selected().length; },
        lineTotal(l) { return num(l.qty) * num(l.unit_cost) * (1 + num(l.tax_percent) / 100); },
        subtotal() { return this.selected().reduce((s, l) => s + num(l.qty) * num(l.unit_cost), 0); },
        tax() { return this.selected().reduce((s, l) => s + num(l.qty) * num(l.unit_cost) * num(l.tax_percent) / 100, 0); },
        fmt(n) { return num(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    };
}
</script>
@endpush
