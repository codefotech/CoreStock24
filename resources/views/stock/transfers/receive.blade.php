@extends('layouts.app')
@section('title', __('Receive :number', ['number' => $transfer->number]))

@php
    $jsLines = $transfer->lines->map(fn ($l) => [
        'id' => $l->id,
        'qty' => (float) $l->qty,
        'received' => (float) old("lines.{$l->id}.received_qty", $l->qty),
        'returned' => (float) old("lines.{$l->id}.returned_qty", 0),
        'written_off' => (float) old("lines.{$l->id}.written_off_qty", 0),
    ])->values();
@endphp

@section('content')
<x-page-header :title="__('Receive :number', ['number' => $transfer->number])" :back="route('transfers.show', $transfer)"
               :subtitle="__('Goods arriving at :to from :from. Received + returned + written off must equal the dispatched quantity on every line (FR-TRF-04).', ['to' => $transfer->toStore->name, 'from' => $transfer->fromStore->name])"/>

<form method="post" action="{{ route('transfers.receive', $transfer) }}" x-data="receiveForm(@js($jsLines))" class="space-y-5">
    @csrf
    <div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800 flex items-start gap-2">
        <x-icon name="info" class="w-5 h-5 mt-0.5 text-sky-600"/>
        <div>{!! __(':received adds stock at :to at the dispatched unit cost. :returned puts the shortfall back at :from. :written_off is lost in transit and recorded on the line. Batches travel with the stock (FR-TRF-06).', ['received' => '<strong>'.__('Received').'</strong>', 'to' => e($transfer->toStore->name), 'returned' => '<strong>'.__('Returned').'</strong>', 'from' => e($transfer->fromStore->name), 'written_off' => '<strong>'.__('Written off').'</strong>']) !!}</div>
    </div>

    <x-card :title="__('Lines')" :padding="false">
        <x-slot:actions>
            <span class="text-xs" :class="allOk ? 'text-emerald-600' : 'text-rose-600'" x-text="allOk ? @js(__('All lines balance')) : @js(__('Some lines do not add up'))"></span>
        </x-slot:actions>
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Product') }}</th>
                    <th>{{ __('Batch') }}</th>
                    <th class="num">{{ __('Dispatched') }}</th>
                    @can('products.update_cost')<th class="num">{{ __('Unit cost') }}</th>@endcan
                    <th class="num w-32">{{ __('Received') }}</th>
                    <th class="num w-32">{{ __('Returned to source') }}</th>
                    <th class="num w-32">{{ __('Written off') }}</th>
                    <th class="w-28"></th>
                </tr>
                </thead>
                <tbody>
                @foreach($transfer->lines as $i => $line)
                    <tr :class="ok(lines[{{ $i }}]) ? '' : 'bg-rose-50/50'">
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>
                            <div class="font-medium">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</div>
                            <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }} · {{ $line->product->unit?->code }}</div>
                        </td>
                        <td class="font-mono text-sm">{{ $line->batch_number ?: __('—') }}</td>
                        <td class="num font-semibold">@qty($line->qty)</td>
                        @can('products.update_cost')<td class="num text-muted">@money($line->unit_cost)</td>@endcan
                        <td class="num"><input type="number" step="0.0001" min="0" name="lines[{{ $line->id }}][received_qty]" x-model="lines[{{ $i }}].received" class="form-input form-input-sm text-right" required></td>
                        <td class="num"><input type="number" step="0.0001" min="0" name="lines[{{ $line->id }}][returned_qty]" x-model="lines[{{ $i }}].returned" class="form-input form-input-sm text-right"></td>
                        <td class="num"><input type="number" step="0.0001" min="0" name="lines[{{ $line->id }}][written_off_qty]" x-model="lines[{{ $i }}].written_off" class="form-input form-input-sm text-right"></td>
                        <td class="text-xs whitespace-nowrap">
                            <span x-show="ok(lines[{{ $i }}])" class="text-emerald-600">✓ {{ __('balances') }}</span>
                            <span x-show="!ok(lines[{{ $i }}])" class="text-rose-600" x-text="@js(__('off by :diff')).replace(':diff', fmt(diff(lines[{{ $i }}])))"></span>
                            <button type="button" class="block text-primary hover:underline mt-0.5" @click="fill(lines[{{ $i }}])">{{ __('Receive all') }}</button>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4 border-t border-slate-100 flex flex-wrap items-center gap-2">
            <button type="submit" class="btn btn-primary" :disabled="!allOk" onclick="return confirm(@js(__('Confirm receipt of :number at :store? Stock is updated and the transfer becomes read-only.', ['number' => $transfer->number, 'store' => $transfer->toStore->name])));"><x-icon name="check-circle" class="w-4 h-4"/> {{ __('Confirm receipt') }}</button>
            <button type="button" class="btn btn-secondary" @click="lines.forEach(l => fill(l))">{{ __('Receive everything in full') }}</button>
            <a href="{{ route('transfers.show', $transfer) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
            <span class="text-xs text-muted ml-auto">{{ __('Totals: received') }} <span class="font-semibold" x-text="fmt(sum('received'))"></span> · {{ __('returned') }} <span class="font-semibold" x-text="fmt(sum('returned'))"></span> · {{ __('written off') }} <span class="font-semibold" x-text="fmt(sum('written_off'))"></span></span>
        </div>
    </x-card>
</form>
@endsection

@push('scripts')
<script>
function receiveForm(lines) {
    return {
        lines,
        diff(l) { return Math.round(((parseFloat(l.received) || 0) + (parseFloat(l.returned) || 0) + (parseFloat(l.written_off) || 0) - l.qty) * 10000) / 10000; },
        ok(l) { return (parseFloat(l.received) || 0) >= 0 && (parseFloat(l.returned) || 0) >= 0 && (parseFloat(l.written_off) || 0) >= 0 && Math.abs(this.diff(l)) < 0.0001; },
        get allOk() { return this.lines.every(l => this.ok(l)); },
        fill(l) { l.received = l.qty; l.returned = 0; l.written_off = 0; },
        sum(k) { return this.lines.reduce((s, l) => s + (parseFloat(l[k]) || 0), 0); },
        fmt(n) { return (Math.round(n * 10000) / 10000).toLocaleString(undefined, { maximumFractionDigits: 4 }); },
    };
}
</script>
@endpush
