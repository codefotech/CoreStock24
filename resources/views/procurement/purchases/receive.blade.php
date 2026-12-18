@extends('layouts.app')
@section('title', __('Receive :number', ['number' => $purchase->number]))

@section('content')
<x-page-header :title="__('Receive :number', ['number' => $purchase->number])" :subtitle="$purchase->supplier?->name.' → '.$purchase->store?->name.' · '.__('enter what arrived now; the rest stays outstanding (FR-PUR-04).')" :back="route('purchases.show', $purchase)"/>

<form method="post" action="{{ route('purchases.receive', $purchase) }}" x-data="{ lines: @js($purchase->lines->mapWithKeys(fn ($l) => [$l->id => (string) old('lines.'.$l->id, $l->outstandingQty() + 0)])) }" class="space-y-5">
    @csrf
    <x-card :title="__('Lines')" :padding="false">
        <x-slot:actions>
            <button type="button" class="btn btn-sm btn-secondary" @click="@foreach($purchase->lines as $l) lines[{{ $l->id }}] = '{{ $l->outstandingQty() + 0 }}'; @endforeach">{{ __('Receive all outstanding') }}</button>
            <button type="button" class="btn btn-sm btn-ghost" @click="Object.keys(lines).forEach(k => lines[k] = '0')">{{ __('Clear') }}</button>
        </x-slot:actions>
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr>
                    <th>{{ __('Product') }}</th><th class="num">{{ __('Ordered') }}</th><th class="num">{{ __('Already received') }}</th><th class="num">{{ __('Outstanding') }}</th><th class="w-40">{{ __('Receive now') }}</th><th class="num">{{ __('Landed cost / stock unit') }}</th><th>{{ __('Batch') }}</th>
                </tr></thead>
                <tbody>
                @foreach($purchase->lines as $line)
                    @php($outstanding = $line->outstandingQty())
                    <tr class="{{ $outstanding <= 0 ? 'opacity-60' : '' }}">
                        <td>
                            <div class="font-medium">{{ $line->product?->name }}@if($line->variant) <span class="text-muted">— {{ $line->variant->name }}</span>@endif</div>
                            <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product?->sku }} · {{ $line->unit?->code }}@if((float) $line->unit_factor != 1) (1 = @qty($line->unit_factor) {{ $line->product?->unit?->code }})@endif</div>
                        </td>
                        <td class="num">@qty($line->qty)</td>
                        <td class="num">@qty($line->received_qty)</td>
                        <td class="num font-medium">@qty($outstanding)</td>
                        <td>
                            @if($outstanding > 0)
                                <input type="number" step="0.0001" min="0" max="{{ $outstanding + 0 }}" name="lines[{{ $line->id }}]" x-model="lines[{{ $line->id }}]" class="form-input form-input-sm text-right {{ $errors->has('lines.'.$line->id) ? 'is-invalid' : '' }}">
                            @else
                                <span class="text-xs text-muted">{{ __('Fully received') }}</span>
                            @endif
                        </td>
                        <td class="num text-muted">@money($line->landedUnitCostBase())</td>
                        <td class="text-xs">
                            @if($line->batch_number)<span class="font-mono">{{ $line->batch_number }}</span>@if($line->expires_at)<div class="text-muted">{{ __('Exp. :date', ['date' => $line->expires_at->translatedFormat(\App\Services\Localization::datePattern())]) }}</div>@endif
                            @elseif($line->product?->tracksBatches())<span class="text-rose-600">{{ __('Batch missing — edit the purchase first') }}</span>
                            @else —
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    <x-card :title="__('Receipt')">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-input name="received_date" :label="__('Received date')" type="date" :value="today()->toDateString()" required/>
            <x-textarea name="notes" :label="__('Notes')" rows="2" class="md:col-span-2" :placeholder="__('Delivery note number, condition of goods…')"/>
        </div>
        @if($hasMarkup)
            <div class="mt-4 rounded-xl border border-primary-100 bg-primary-50 p-4">
                <x-checkbox name="apply_markup" :label="__('Update selling prices using markup')" :checked="$applyMarkupDefault"
                    :help="__('FR-PUR-03: for markup-managed products, selling price = new landed cost × (1 + markup %).')"/>
                @can('products.update_cost')
                    <ul class="mt-3 text-xs text-muted space-y-0.5">
                        @foreach($purchase->lines->filter(fn ($l) => $l->variant_id === null && $l->product->markup_percent !== null) as $l)
                            <li>{{ __(':product: markup :markup% → new selling price :price', ['product' => $l->product->name, 'markup' => qty($l->product->markup_percent), 'price' => money($l->landedUnitCostBase() * (1 + $l->product->markup_percent / 100))]) }} <span class="text-slate-400">{{ __('(currently :price)', ['price' => money($l->product->selling_price)]) }}</span></li>
                        @endforeach
                    </ul>
                @endcan
            </div>
        @endif
        <p class="mt-4 text-xs text-muted">{{ __('Receiving posts a Purchase stock movement per line at the landed unit cost (unit cost × (1 − discount) × exchange rate, converted to the stock unit) and updates the moving average cost at :store (FR-PUR-01, FR-PUR-02).', ['store' => $purchase->store?->name]) }}</p>
        <div class="mt-5 flex items-center gap-2">
            <button type="submit" class="btn btn-primary"><x-icon name="truck" class="w-4 h-4"/> {{ __('Receive goods') }}</button>
            <a href="{{ route('purchases.show', $purchase) }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        </div>
    </x-card>
</form>
@endsection
