@extends('layouts.app')
@section('title', $transfer->number)

@php
    $steps = ['requested' => __('Requested'), 'draft' => __('Draft'), 'in_transit' => __('In transit'), 'received' => __('Received')];
    $order = array_keys($steps);
    $current = array_search($transfer->status, $order, true);
    $cancelled = $transfer->status === 'cancelled';
    $user = auth()->user();
    $showCost = $user->can('products.update_cost');
@endphp

@section('content')
<x-page-header :title="__('Transfer :number', ['number' => $transfer->number])" :back="route('transfers.index')"
               :subtitle="$transfer->fromStore->name.' → '.$transfer->toStore->name.' · '.$transfer->transfer_date->translatedFormat(\App\Services\Localization::datePattern())">
    @if($transfer->status === 'requested')
        @can('products.transfer_stock')
            <x-confirm-button :action="route('transfers.approve', $transfer)" :confirm="__('Approve this request? It becomes a draft ready to dispatch.')" class="btn btn-primary"><x-icon name="check" class="w-4 h-4"/> {{ __('Approve') }}</x-confirm-button>
        @endcan
    @endif
    @if($transfer->isEditableBy(auth()->user()))
        <a href="{{ route('transfers.edit', $transfer) }}" class="btn btn-secondary"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Edit') }}</a>
        @can('products.transfer_stock')
            <x-confirm-button :action="route('transfers.cancel', $transfer)" :confirm="__('Cancel :number? No stock has moved.', ['number' => $transfer->number])" class="btn btn-ghost">{{ __('Cancel transfer') }}</x-confirm-button>
        @endcan
        <x-confirm-button :action="route('transfers.destroy', $transfer)" method="DELETE" :confirm="__('Delete :number? This cannot be undone.', ['number' => $transfer->number])" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</x-confirm-button>
    @endif
    @if($transfer->status === 'draft')
        @can('products.transfer_stock')
            <x-confirm-button :action="route('transfers.dispatch', $transfer)" :confirm="__('Dispatch :number? Stock leaves :store now and the lines are locked.', ['number' => $transfer->number, 'store' => $transfer->fromStore->name])" class="btn btn-primary"><x-icon name="truck" class="w-4 h-4"/> {{ __('Dispatch') }}</x-confirm-button>
        @endcan
    @endif
    @if($transfer->status === 'in_transit')
        @can('transfers.receive')
            <a href="{{ route('transfers.receive', $transfer) }}" class="btn btn-primary"><x-icon name="check-circle" class="w-4 h-4"/> {{ __('Receive at :store', ['store' => $transfer->toStore->name]) }}</a>
        @endcan
    @endif
    @if(in_array($transfer->status, ['in_transit', 'received'], true))
        <a href="{{ route('stock-activity.index', ['store_id' => '', 'q' => $transfer->number]) }}" class="btn btn-secondary"><x-icon name="list" class="w-4 h-4"/> {{ __('Movements') }}</a>
    @endif
</x-page-header>

{{-- Status timeline --}}
<x-card>
    @if($cancelled)
        <div class="flex items-center gap-3"><x-status-badge status="cancelled"/><span class="text-sm text-muted">{{ __('This transfer was cancelled before dispatch; no stock moved.') }}</span></div>
    @else
    <ol class="flex items-center gap-0">
        @foreach($order as $i => $key)
            @php
                $done = $current !== false && $i < $current;
                $active = $i === $current;
            @endphp
            <li class="flex items-center {{ $loop->last ? '' : 'flex-1' }}">
                <div class="flex items-center gap-2">
                    <span class="h-8 w-8 rounded-full flex items-center justify-center text-xs font-bold {{ $active ? 'bg-primary text-white ring-4 ring-primary-100' : ($done ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-400') }}">
                        @if($done)<x-icon name="check" class="w-4 h-4"/>@else{{ $i + 1 }}@endif
                    </span>
                    <div class="text-sm">
                        <div class="font-semibold {{ $active ? 'text-primary' : ($done ? 'text-ink' : 'text-muted') }}">{{ $steps[$key] }}</div>
                        <div class="text-xs text-muted">
                            @if($key === 'requested' && $transfer->creator) {{ $transfer->creator->name }} · {{ $transfer->created_at->translatedFormat('d M H:i') }}
                            @elseif($key === 'in_transit' && $transfer->dispatched_at) {{ $transfer->dispatcher?->name }} · {{ $transfer->dispatched_at->translatedFormat('d M H:i') }}
                            @elseif($key === 'received' && $transfer->received_at) {{ $transfer->receiver?->name }} · {{ $transfer->received_at->translatedFormat('d M H:i') }}
                            @elseif($key === 'received' && $transfer->expected_arrival_date) {{ __('ETA :date', ['date' => $transfer->expected_arrival_date->translatedFormat(\App\Services\Localization::datePattern())]) }}
                            @endif
                        </div>
                    </div>
                </div>
                @unless($loop->last)<div class="flex-1 h-0.5 mx-4 {{ $done ? 'bg-emerald-400' : 'bg-slate-200' }}"></div>@endunless
            </li>
        @endforeach
    </ol>
    @endif
</x-card>

<div class="grid lg:grid-cols-3 gap-5">
    <x-card :title="__('Details')" class="lg:col-span-2">
        <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-xs text-muted">{{ __('Status') }}</dt><dd class="mt-0.5"><x-status-badge :status="$transfer->status"/></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Number') }}</dt><dd class="mt-0.5 font-medium">{{ $transfer->number }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('From') }}</dt><dd class="mt-0.5 font-medium">{{ $transfer->fromStore->name }} <span class="text-muted">({{ $transfer->fromStore->code }})</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('To') }}</dt><dd class="mt-0.5 font-medium">{{ $transfer->toStore->name }} <span class="text-muted">({{ $transfer->toStore->code }})</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Transfer date') }}</dt><dd class="mt-0.5">{{ $transfer->transfer_date->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Expected arrival') }}</dt><dd class="mt-0.5">{{ $transfer->expected_arrival_date?->translatedFormat(\App\Services\Localization::datePattern()) ?? __('—') }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-xs text-muted">{{ __('Notes') }}</dt><dd class="mt-0.5 whitespace-pre-line">{{ $transfer->notes ?: __('—') }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Created by') }}</dt><dd class="mt-0.5">{{ $transfer->creator?->name ?? __('—') }} <span class="text-xs text-muted">{{ $transfer->created_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Dispatched by') }}</dt><dd class="mt-0.5">{{ $transfer->dispatcher?->name ?? __('—') }} <span class="text-xs text-muted">{{ $transfer->dispatched_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Received by') }}</dt><dd class="mt-0.5">{{ $transfer->receiver?->name ?? __('—') }} <span class="text-xs text-muted">{{ $transfer->received_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
        </dl>
    </x-card>
    <div class="grid gap-4">
        <x-kpi :label="__('Lines')" :value="$transfer->lines->count()" icon="list" tone="primary"/>
        <x-kpi :label="__('Units dispatched')" :value="qty($transfer->lines->sum('qty'))" icon="truck" tone="warning"/>
        @if($showCost)
            <x-kpi :label="__('Value at dispatch cost')" :value="money($transfer->lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_cost))" :hint="$transfer->status === 'requested' || $transfer->status === 'draft' ? __('Set from source average cost on dispatch') : null" icon="currency" tone="success"/>
        @endif
    </div>
</div>

<x-card :title="__('Lines')" :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>#</th>
                <th>{{ __('Product') }}</th>
                <th>{{ __('Batch') }}</th>
                @if($transfer->isEditable())<th class="num">{{ __('Available at source') }}</th>@endif
                <th class="num">{{ __('Qty') }}</th>
                @if($showCost)<th class="num">{{ __('Unit cost') }}</th><th class="num">{{ __('Value') }}</th>@endif
                @if($transfer->status === 'received')
                    <th class="num">{{ __('Received') }}</th>
                    <th class="num">{{ __('Returned') }}</th>
                    <th class="num">{{ __('Written off') }}</th>
                @endif
                <th>{{ __('Notes') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($transfer->lines as $line)
                @php($avail = $available[$line->id] ?? null)
                <tr>
                    <td class="text-muted">{{ $loop->iteration }}</td>
                    <td>
                        <a href="{{ route('products.show', $line->product_id) }}" class="font-medium hover:text-primary">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</a>
                        <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }} · {{ $line->product->unit?->code }}</div>
                    </td>
                    <td class="font-mono text-sm">{{ $line->batch_number ?: __('—') }}</td>
                    @if($transfer->isEditable())
                        <td class="num {{ $avail !== null && $avail < (float) $line->qty ? 'text-rose-600 font-medium' : 'text-muted' }}">{{ $avail !== null ? qty($avail) : __('—') }}@if($avail !== null && $avail < (float) $line->qty) <x-badge tone="danger">{{ __('short') }}</x-badge>@endif</td>
                    @endif
                    <td class="num font-semibold">@qty($line->qty)</td>
                    @if($showCost)
                        <td class="num text-muted">@money($line->unit_cost)</td>
                        <td class="num">@money((float) $line->qty * (float) $line->unit_cost)</td>
                    @endif
                    @if($transfer->status === 'received')
                        <td class="num text-emerald-600 font-medium">@qty($line->received_qty)</td>
                        <td class="num {{ $line->returned_qty > 0 ? 'text-amber-600 font-medium' : 'text-muted' }}">@qty($line->returned_qty)</td>
                        <td class="num {{ $line->written_off_qty > 0 ? 'text-rose-600 font-medium' : 'text-muted' }}">@qty($line->written_off_qty)</td>
                    @endif
                    <td class="text-muted">{{ $line->notes ?: __('—') }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted py-8">{{ __('No lines. Edit the transfer to add products.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-card>
@endsection
