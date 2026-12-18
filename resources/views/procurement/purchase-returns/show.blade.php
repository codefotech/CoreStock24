@extends('layouts.app')
@section('title', $return->number)

@section('content')
<x-page-header :title="$return->number" :subtitle="__('Return to :supplier against :number', ['supplier' => $return->supplier?->name, 'number' => $return->purchase?->number])" :back="route('purchase-returns.index')">
    <x-status-badge :status="$return->status"/>
    @if($return->isDraft())
        <x-confirm-button :action="route('purchase-returns.post', $return)" :confirm="__('Post this return? Stock will be deducted for lines marked “Deduct stock” and the supplier balance reduced. This cannot be undone.')" class="btn btn-primary"><x-icon name="check" class="w-4 h-4"/> {{ __('Post return') }}</x-confirm-button>
        <x-confirm-button :action="route('purchase-returns.destroy', $return)" method="DELETE" :confirm="__('Delete this draft return?')" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</x-confirm-button>
    @endif
</x-page-header>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <x-card :title="__('Details')" class="lg:col-span-2">
        <dl class="grid grid-cols-2 md:grid-cols-3 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-xs text-muted">{{ __('Supplier') }}</dt><dd class="font-medium"><a href="{{ route('suppliers.show', $return->supplier_id) }}" class="hover:text-primary">{{ $return->supplier?->name }}</a></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Purchase') }}</dt><dd class="font-medium"><a href="{{ route('purchases.show', $return->purchase_id) }}" class="font-mono text-xs text-primary hover:underline">{{ $return->purchase?->number }}</a></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Store') }}</dt><dd class="font-medium">{{ $return->store?->name }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Return date') }}</dt><dd class="font-medium">{{ $return->return_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Created by') }}</dt><dd class="font-medium">{{ $return->creator?->name ?? '—' }} <span class="text-muted">{{ $return->created_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Posted') }}</dt><dd class="font-medium">@if($return->posted_at){{ $return->poster?->name }} <span class="text-muted">{{ $return->posted_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span>@else — @endif</dd></div>
            @if($return->notes)<div class="col-span-full"><dt class="text-xs text-muted">{{ __('Notes') }}</dt><dd class="whitespace-pre-line">{{ $return->notes }}</dd></div>@endif
        </dl>
    </x-card>
    <x-card :title="__('Totals')">
        <dl class="text-sm space-y-1.5">
            <div class="flex justify-between"><dt class="text-muted">{{ __('Subtotal') }}</dt><dd class="tabular-nums">@money($return->subtotal)</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Tax') }}</dt><dd class="tabular-nums">@money($return->tax)</dd></div>
            <div class="flex justify-between border-t border-slate-200 pt-2 font-bold"><dt>{{ __('Return total') }}</dt><dd class="tabular-nums">@money($return->total)</dd></div>
        </dl>
        @if($return->isDraft())
            <p class="mt-3 text-xs text-muted">{{ __('Posting reduces the purchase balance by this amount; any excess over the balance becomes supplier credit (FR-PRT-04).') }}</p>
        @endif
    </x-card>
</div>

<x-card :title="__('Lines')" :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Batch') }}</th><th class="num">{{ __('Qty (stock unit)') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Tax %') }}</th><th class="num">{{ __('Line total') }}</th><th>{{ __('Stock') }}</th></tr></thead>
            <tbody>
            @foreach($return->lines as $line)
                <tr>
                    <td>
                        <div class="font-medium">{{ $line->product?->name }}@if($line->variant) <span class="text-muted">— {{ $line->variant->name }}</span>@endif</div>
                        <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product?->sku }}</div>
                    </td>
                    <td class="font-mono text-xs">{{ $line->batch_number ?: '—' }}</td>
                    <td class="num">@qty($line->qty) {{ $line->product?->unit?->code }}</td>
                    <td class="num">@money($line->unit_cost)</td>
                    <td class="num">{{ (float) $line->tax_percent > 0 ? qty($line->tax_percent).'%' : '—' }}</td>
                    <td class="num font-medium">@money($line->line_total)</td>
                    <td>@if($line->deduct_stock)<x-badge tone="violet" dot>{{ __('Stock out') }}</x-badge>@else<x-badge tone="slate" dot>{{ __('Credit only') }}</x-badge>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-card>
@endsection
