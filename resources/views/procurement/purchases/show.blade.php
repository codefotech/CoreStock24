@extends('layouts.app')
@section('title', $purchase->number)

@section('content')
<x-page-header :title="$purchase->number" :subtitle="$purchase->supplier?->name.' · '.$purchase->store?->name" :back="route('purchases.index')">
    <x-status-badge :status="$purchase->status"/>
    @if($purchase->isOverdue())<x-status-badge status="overdue"/>@endif
    <a href="{{ route('purchases.print', $purchase) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="w-4 h-4"/> {{ __('Print') }}</a>
    @if($purchase->isEditable())
        @can('purchases.update')<a href="{{ route('purchases.edit', $purchase) }}" class="btn btn-secondary"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Edit') }}</a>@endcan
        @if($purchase->status === 'draft')
            @can('purchases.update')<x-confirm-button :action="route('purchases.submit', $purchase)" :confirm="__('Submit this purchase to the supplier?')" class="btn btn-secondary"><x-icon name="paper-airplane" class="w-4 h-4"/> {{ __('Submit') }}</x-confirm-button>@endcan
            @can('purchases.delete')<x-confirm-button :action="route('purchases.destroy', $purchase)" method="DELETE" :confirm="__('Delete this draft purchase?')" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</x-confirm-button>@endcan
        @endif
        @can('purchases.update')<x-confirm-button :action="route('purchases.cancel', $purchase)" :confirm="__('Cancel this purchase? It cannot be received afterwards.')" class="btn btn-danger">{{ __('Cancel') }}</x-confirm-button>@endcan
    @endif
    @if($purchase->canReceive())
        @can('purchases.receive')<a href="{{ route('purchases.receive', $purchase) }}" class="btn btn-primary"><x-icon name="truck" class="w-4 h-4"/> {{ __('Receive') }}</a>@endcan
    @endif
    @if($purchase->isReceived())
        @can('purchase_returns.manage')<a href="{{ route('purchase-returns.create', ['purchase_id' => $purchase->id]) }}" class="btn btn-secondary"><x-icon name="arrow-uturn-left" class="w-4 h-4"/> {{ __('Create return') }}</a>@endcan
        @if((float) $purchase->balance > 0)
            @can('supplier_payments.create')<a href="{{ route('supplier-payments.create', ['supplier_id' => $purchase->supplier_id, 'purchase_id' => $purchase->id]) }}" class="btn btn-primary"><x-icon name="banknotes" class="w-4 h-4"/> {{ __('Record payment') }}</a>@endcan
        @endif
    @endif
</x-page-header>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <x-card :title="__('Details')" class="lg:col-span-2">
        <dl class="grid grid-cols-2 md:grid-cols-3 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-xs text-muted">{{ __('Supplier') }}</dt><dd class="font-medium"><a href="{{ route('suppliers.show', $purchase->supplier_id) }}" class="hover:text-primary">{{ $purchase->supplier?->name }}</a></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Receiving store') }}</dt><dd class="font-medium">{{ $purchase->store?->name }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Supplier invoice') }}</dt><dd class="font-medium">{{ $purchase->supplier_invoice_number ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Purchase date') }}</dt><dd class="font-medium">{{ $purchase->purchase_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Due date') }}</dt><dd class="font-medium {{ $purchase->isOverdue() ? 'text-rose-600' : '' }}">{{ $purchase->due_date?->translatedFormat(\App\Services\Localization::datePattern()) ?? '—' }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Currency / rate') }}</dt><dd class="font-medium">{{ $purchase->currency_code }} @if((float) $purchase->exchange_rate_to_base != 1)<span class="text-muted">× {{ rtrim(rtrim(number_format($purchase->exchange_rate_to_base, 6), '0'), '.') }}</span>@endif</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Created by') }}</dt><dd class="font-medium">{{ $purchase->creator?->name ?? '—' }} <span class="text-muted">{{ $purchase->created_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Received') }}</dt><dd class="font-medium">@if($purchase->received_at){{ $purchase->receiver?->name }} <span class="text-muted">{{ $purchase->received_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span>@else — @endif</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Attachment') }}</dt><dd class="font-medium">@if($purchase->attachment_path)<a href="{{ asset('storage/'.$purchase->attachment_path) }}" target="_blank" class="text-primary hover:underline">{{ basename($purchase->attachment_path) }}</a>@else — @endif</dd></div>
            @if($purchase->notes)<div class="col-span-full"><dt class="text-xs text-muted">{{ __('Notes') }}</dt><dd class="whitespace-pre-line">{{ $purchase->notes }}</dd></div>@endif
        </dl>
    </x-card>

    <x-card :title="__('Totals')">
        <dl class="text-sm space-y-1.5">
            <div class="flex justify-between"><dt class="text-muted">{{ __('Subtotal') }}</dt><dd class="tabular-nums">@money($purchase->subtotal, true, $purchase->currency_code, false)</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Discount') }}</dt><dd class="tabular-nums">− @money($purchase->discount, true, $purchase->currency_code, false)</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Tax') }}</dt><dd class="tabular-nums">@money($purchase->tax, true, $purchase->currency_code, false)</dd></div>
            <div class="flex justify-between border-t border-slate-200 pt-2 font-bold"><dt>{{ __('Total') }}</dt><dd class="tabular-nums">@money($purchase->total, true, $purchase->currency_code, false)</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Paid') }}</dt><dd class="tabular-nums text-emerald-700">@money($purchase->paid, true, $purchase->currency_code, false)</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Returned') }}</dt><dd class="tabular-nums text-violet-700">@money($purchase->returned, true, $purchase->currency_code, false)</dd></div>
            <div class="flex justify-between border-t border-slate-200 pt-2 font-bold"><dt>{{ __('Balance due') }}</dt><dd class="tabular-nums {{ (float) $purchase->balance < 0 ? 'text-emerald-700' : ((float) $purchase->balance > 0 && $purchase->isReceived() ? 'text-amber-700' : '') }}">@money($purchase->balance, true, $purchase->currency_code, false)</dd></div>
            @if((float) $purchase->balance < 0)<p class="text-xs text-muted">{{ __('A negative balance is supplier credit (FR-PRT-04).') }}</p>@endif
        </dl>
    </x-card>
</div>

<x-card :title="__('Lines')" :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr>
                <th>{{ __('Product') }}</th><th class="num">{{ __('Qty') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Disc %') }}</th><th class="num">{{ __('Tax %') }}</th><th class="num">{{ __('Line total') }}</th><th class="num">{{ __('Received') }}</th><th class="num">{{ __('Outstanding') }}</th><th>{{ __('Batch') }}</th>
            </tr></thead>
            <tbody>
            @foreach($purchase->lines as $line)
                <tr>
                    <td>
                        <a href="{{ route('products.show', $line->product_id) }}" class="font-medium text-ink hover:text-primary">{{ $line->product?->name }}</a>@if($line->variant) <span class="text-muted">— {{ $line->variant->name }}</span>@endif
                        <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product?->sku }}</div>
                    </td>
                    <td class="num">@qty($line->qty)</td>
                    <td>{{ $line->unit?->code ?? $line->product?->unit?->code }}@if((float) $line->unit_factor != 1) <span class="text-xs text-muted">(× @qty($line->unit_factor))</span>@endif</td>
                    <td class="num">@money($line->unit_cost)</td>
                    <td class="num">{{ (float) $line->discount_percent > 0 ? qty($line->discount_percent).'%' : '—' }}</td>
                    <td class="num">{{ (float) $line->tax_percent > 0 ? qty($line->tax_percent).'%' : '—' }}</td>
                    <td class="num font-medium">@money($line->line_total)</td>
                    <td class="num">@qty($line->received_qty)</td>
                    <td class="num {{ $line->outstandingQty() > 0 && $purchase->canReceive() ? 'text-amber-700 font-medium' : 'text-muted' }}">@qty($line->outstandingQty())</td>
                    <td class="text-xs">
                        @if($line->batch_number)
                            <span class="font-mono">{{ $line->batch_number }}</span>
                            @if($line->expires_at)<div class="text-muted">{{ __('Exp. :date', ['date' => $line->expires_at->translatedFormat(\App\Services\Localization::datePattern())]) }}</div>@endif
                        @else —
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-card>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    <x-card :title="__('Goods receipts (GRN)')" :padding="false">
        @if($purchase->receipts->isEmpty())
            <x-empty-state :title="__('Nothing received yet')" icon="truck"/>
        @else
            <div class="divide-y divide-slate-100">
            @foreach($purchase->receipts->sortByDesc('id') as $receipt)
                <div class="px-5 py-3">
                    <div class="flex items-center justify-between text-sm">
                        <div><span class="font-mono text-xs font-semibold">{{ $receipt->number }}</span> <span class="text-muted">· {{ $receipt->received_date?->translatedFormat(\App\Services\Localization::datePattern()) }} · {{ $receipt->receiver?->name }}</span></div>
                        <span class="text-xs text-muted">{{ trans_choice(':count line|:count lines', $receipt->lines->count(), ['count' => $receipt->lines->count()]) }}</span>
                    </div>
                    @if($receipt->notes)<p class="text-xs text-muted mt-0.5">{{ $receipt->notes }}</p>@endif
                    <table class="mt-2 w-full text-xs">
                        @foreach($receipt->lines as $rl)
                            <tr>
                                <td class="py-0.5">{{ $rl->purchaseLine?->product?->name }}</td>
                                <td class="py-0.5 text-right tabular-nums">@qty($rl->qty) {{ $rl->purchaseLine?->unit?->code }}</td>
                                <td class="py-0.5 text-right tabular-nums text-muted">{{ __('at :cost per stock unit', ['cost' => money($rl->unit_cost_base)]) }}</td>
                            </tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
            </div>
        @endif
    </x-card>

    <div class="space-y-5">
        <x-card :title="__('Payments allocated')" :padding="false">
            @if($purchase->allocations->isEmpty())
                <x-empty-state :title="__('No payments allocated')" icon="banknotes"/>
            @else
            <table class="table-list">
                <thead><tr><th>{{ __('Payment') }}</th><th>{{ __('Date') }}</th><th>{{ __('Method') }}</th><th class="num">{{ __('Allocated') }}</th></tr></thead>
                <tbody>
                @foreach($purchase->allocations as $alloc)
                    <tr class="{{ $alloc->payment?->isVoided() ? 'opacity-60 line-through' : '' }}">
                        <td><a href="{{ route('supplier-payments.show', $alloc->supplier_payment_id) }}" class="font-mono text-xs text-primary hover:underline">{{ $alloc->payment?->number }}</a> @if($alloc->payment?->isVoided())<x-status-badge status="voided"/>@endif</td>
                        <td class="whitespace-nowrap">{{ $alloc->payment?->payment_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                        <td>{{ __(\App\Models\SupplierPayment::METHODS[$alloc->payment?->method] ?? $alloc->payment?->method) }}</td>
                        <td class="num">@money($alloc->amount)</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </x-card>

        <x-card :title="__('Returns')" :padding="false">
            @if($purchase->returns->isEmpty())
                <x-empty-state :title="__('No returns')" icon="arrow-uturn-left"/>
            @else
            <table class="table-list">
                <thead><tr><th>{{ __('Return') }}</th><th>{{ __('Date') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
                <tbody>
                @foreach($purchase->returns as $ret)
                    <tr>
                        <td><a href="{{ route('purchase-returns.show', $ret) }}" class="font-mono text-xs text-primary hover:underline">{{ $ret->number }}</a></td>
                        <td class="whitespace-nowrap">{{ $ret->return_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                        <td class="num">@money($ret->total)</td>
                        <td><x-status-badge :status="$ret->status"/></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </x-card>
    </div>
</div>
@endsection
