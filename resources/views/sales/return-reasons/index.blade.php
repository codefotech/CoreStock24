@extends('layouts.app')
@section('title', __('Return reasons'))

@section('content')
<x-page-header :title="__('Return reasons')" :subtitle="__('Reasons offered on a refund. “Restocks by default” sets the Restock toggle on each refund line (FR-RFD-03).')" :back="route('refunds.index')">
    <button type="button" class="btn btn-primary" @click="$dispatch('open-modal', 'reason-new')"><x-icon name="plus" class="w-4 h-4"/> {{ __('New reason') }}</button>
</x-page-header>

<x-modal name="reason-new" :title="__('New return reason')">
    @include('sales.return-reasons._form', ['reason' => null, 'action' => route('return-reasons.store'), 'method' => 'POST', 'modal' => 'reason-new'])
</x-modal>

<x-card :padding="false">
    @if($reasons->isEmpty())
        <x-empty-state :title="__('No return reasons')" :message="__('Add reasons such as “Customer changed mind” or “Defective”.')" icon="arrow-path"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th class="num w-16">{{ __('Order') }}</th><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Restocks by default') }}</th><th>{{ __('Status') }}</th><th class="num">{{ __('Used by refunds') }}</th><th class="w-28"></th></tr></thead>
            <tbody>
            @foreach($reasons as $reason)
                <tr>
                    <td class="num text-muted">{{ $reason->sort_order }}</td>
                    <td class="font-mono text-xs">{{ $reason->code }}</td>
                    <td class="font-medium">{{ $reason->name }}</td>
                    <td>@if($reason->restocks_by_default)<x-badge tone="success">{{ __('Yes') }}</x-badge>@else<x-badge tone="slate">{{ __('No') }}</x-badge>@endif</td>
                    <td><x-status-badge :status="$reason->is_active ? 'active' : 'inactive'"/></td>
                    <td class="num">{{ $reason->refunds_count }}</td>
                    <td class="text-right whitespace-nowrap">
                        <button type="button" class="btn btn-sm btn-ghost" @click="$dispatch('open-modal', 'reason-{{ $reason->id }}')"><x-icon name="pencil" class="w-4 h-4"/></button>
                        @if($reason->refunds_count == 0)
                            <x-confirm-button :action="route('return-reasons.destroy', $reason)" method="DELETE" :confirm="__('Delete this return reason?')" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @endif
                        <x-modal name="reason-{{ $reason->id }}" :title="__('Edit “:name”', ['name' => $reason->name])">
                            @include('sales.return-reasons._form', ['reason' => $reason, 'action' => route('return-reasons.update', $reason), 'method' => 'PUT', 'modal' => 'reason-'.$reason->id])
                        </x-modal>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</x-card>
@endsection
