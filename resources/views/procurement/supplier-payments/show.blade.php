@extends('layouts.app')
@section('title', $payment->number)

@section('content')
<x-page-header :title="$payment->number" :subtitle="__('Payment to :supplier', ['supplier' => $payment->supplier?->name]).' · '.$payment->payment_date?->translatedFormat(\App\Services\Localization::datePattern())" :back="route('supplier-payments.index')">
    @if($payment->isVoided())
        <x-status-badge status="voided"/>
    @else
        <x-badge tone="success" dot>{{ __('Recorded') }}</x-badge>
        @can('supplier_payments.void')
            <button type="button" class="btn btn-danger" @click="$dispatch('open-modal', 'void-payment')"><x-icon name="x" class="w-4 h-4"/> {{ __('Void payment') }}</button>
            <x-modal name="void-payment" :title="__('Void :number', ['number' => $payment->number])">
                <form method="post" action="{{ route('supplier-payments.void', $payment) }}" class="space-y-4" onsubmit="return confirm(@js(__('Void this payment? Its allocations will be reversed and the purchases reopened (FR-PAY-05).')));">
                    @csrf
                    <p class="text-sm text-muted">{{ __('Voiding reverses :amount across :allocations and removes any unallocated credit. The payment stays on record as voided.', ['amount' => money($payment->amount), 'allocations' => trans_choice(':count allocation|:count allocations', $payment->allocations->count(), ['count' => $payment->allocations->count()])]) }}</p>
                    <x-input name="reason" :label="__('Reason (optional)')" :placeholder="__('Bounced cheque, duplicate entry…')"/>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'void-payment')">{{ __('Cancel') }}</button>
                        <button type="submit" class="btn btn-danger">{{ __('Void payment') }}</button>
                    </div>
                </form>
            </x-modal>
        @endcan
    @endif
</x-page-header>

@if($payment->isVoided())
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
        {{ __('Voided on :date', ['date' => $payment->voided_at->translatedFormat(\App\Services\Localization::dateTimePattern())]) }}@if($payment->voided_by) {{ __('by :name', ['name' => \App\Models\User::find($payment->voided_by)?->name]) }}@endif.
        @if($payment->void_reason) {{ __('Reason: :reason', ['reason' => $payment->void_reason]) }}@endif
    </div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
    <x-card :title="__('Payment details')" class="lg:col-span-2">
        <dl class="grid grid-cols-2 md:grid-cols-3 gap-x-6 gap-y-3 text-sm">
            <div><dt class="text-xs text-muted">{{ __('Supplier') }}</dt><dd class="font-medium"><a href="{{ route('suppliers.show', $payment->supplier_id) }}" class="hover:text-primary">{{ $payment->supplier?->name }}</a></dd></div>
            <div><dt class="text-xs text-muted">{{ __('Store') }}</dt><dd class="font-medium">{{ $payment->store?->name }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Payment date') }}</dt><dd class="font-medium">{{ $payment->payment_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Method') }}</dt><dd class="font-medium">{{ __(\App\Models\SupplierPayment::METHODS[$payment->method] ?? $payment->method) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Reference') }}</dt><dd class="font-medium">{{ $payment->reference ?: '—' }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('Recorded by') }}</dt><dd class="font-medium">{{ $payment->creator?->name ?? '—' }} <span class="text-muted">{{ $payment->created_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
            @if($payment->notes)<div class="col-span-full"><dt class="text-xs text-muted">{{ __('Notes') }}</dt><dd class="whitespace-pre-line">{{ $payment->notes }}</dd></div>@endif
        </dl>
    </x-card>
    <x-card :title="__('Amounts')">
        <dl class="text-sm space-y-1.5">
            <div class="flex justify-between font-bold"><dt>{{ __('Amount') }}</dt><dd class="tabular-nums {{ $payment->isVoided() ? 'line-through text-muted' : '' }}">@money($payment->amount)</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Allocated') }}</dt><dd class="tabular-nums">@money($payment->allocations->sum('amount'))</dd></div>
            <div class="flex justify-between"><dt class="text-muted">{{ __('Unallocated credit') }}</dt><dd class="tabular-nums {{ (float) $payment->unallocated > 0 ? 'text-amber-700 font-medium' : '' }}">@money($payment->unallocated)</dd></div>
        </dl>
    </x-card>
</div>

<x-card :title="__('Allocations')" :padding="false">
    @if($payment->allocations->isEmpty())
        <x-empty-state :title="__('No allocations')" :message="__('The whole amount was recorded as supplier credit.')" icon="banknotes"/>
    @else
    <table class="table-list">
        <thead><tr><th>{{ __('Purchase') }}</th><th>{{ __('Purchase date') }}</th><th>{{ __('Due') }}</th><th class="num">{{ __('Purchase total') }}</th><th class="num">{{ __('Allocated') }}</th><th class="num">{{ __('Balance now') }}</th><th>{{ __('Status') }}</th></tr></thead>
        <tbody>
        @foreach($payment->allocations as $alloc)
            <tr>
                <td><a href="{{ route('purchases.show', $alloc->purchase_id) }}" class="font-mono text-xs text-primary hover:underline">{{ $alloc->purchase?->number }}</a></td>
                <td class="whitespace-nowrap">{{ $alloc->purchase?->purchase_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                <td class="whitespace-nowrap">{{ $alloc->purchase?->due_date?->translatedFormat(\App\Services\Localization::datePattern()) ?? '—' }}</td>
                <td class="num">@money($alloc->purchase?->total)</td>
                <td class="num font-medium">@money($alloc->amount)</td>
                <td class="num">@money($alloc->purchase?->balance)</td>
                <td><x-status-badge :status="$alloc->purchase?->status"/></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</x-card>
@endsection
