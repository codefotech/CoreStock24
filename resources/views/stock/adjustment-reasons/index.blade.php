@extends('layouts.app')
@section('title', __('Adjustment reasons'))

@section('content')
<x-page-header :title="__('Adjustment reasons')" :subtitle="__('Picklist for stock adjustments. Inactive reasons are hidden from new documents but kept on old ones (FR-RSN-01).')" :back="route('adjustments.index')">
    <button type="button" class="btn btn-primary" @click="$dispatch('open-modal', 'reason-new')"><x-icon name="plus" class="w-4 h-4"/> {{ __('New reason') }}</button>
</x-page-header>

@php($directions = ['in' => __('In'), 'out' => __('Out'), 'both' => __('In or Out')])

<x-card :padding="false">
    @if($reasons->isEmpty())
        <x-empty-state :title="__('No reasons yet')" :message="__('Add reasons such as Damaged goods, Expired goods or Opening stock entry.')" icon="list"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th class="w-16">{{ __('Order') }}</th><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Typical direction') }}</th><th class="num">{{ __('Used on') }}</th><th>{{ __('Status') }}</th><th class="w-28"></th></tr></thead>
            <tbody>
            @foreach($reasons as $reason)
                @php($u = $usage[$reason->id] ?? null)
                <tr class="{{ $reason->is_active ? '' : 'opacity-60' }}">
                    <td class="text-muted">{{ $reason->sort_order }}</td>
                    <td><code class="text-xs bg-slate-100 rounded px-1.5 py-0.5">{{ $reason->code }}</code></td>
                    <td class="font-medium">{{ $reason->name }}</td>
                    <td><x-badge :tone="$reason->direction === 'in' ? 'success' : ($reason->direction === 'out' ? 'danger' : 'slate')">{{ $directions[$reason->direction] ?? $reason->direction }}</x-badge></td>
                    <td class="num text-muted">{{ $u ? __(':total (:posted posted)', ['total' => $u->total, 'posted' => $u->posted]) : __('—') }}</td>
                    <td><x-status-badge :status="$reason->is_active ? 'active' : 'inactive'"/></td>
                    <td class="text-right whitespace-nowrap">
                        <button type="button" class="btn btn-sm btn-ghost" @click="$dispatch('open-modal', 'reason-{{ $reason->id }}')" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></button>
                        @if($u && $u->posted > 0)
                            <span class="btn btn-sm btn-ghost opacity-40 cursor-not-allowed" title="{{ __('Used on posted adjustments: deactivate instead (FR-RSN-02)') }}"><x-icon name="lock" class="w-4 h-4"/></span>
                        @else
                            <x-confirm-button :action="route('adjustment-reasons.destroy', $reason)" method="DELETE" :confirm="__('Delete reason “:name”?', ['name' => $reason->name])" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</x-card>

{{-- Edit modals --}}
@foreach($reasons as $reason)
    <x-modal name="reason-{{ $reason->id }}" :title="__('Edit reason “:name”', ['name' => $reason->name])">
        <form method="post" action="{{ route('adjustment-reasons.update', $reason) }}" class="space-y-4">
            @csrf @method('PUT')
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium mb-1">{{ __('Code') }} <span class="text-rose-500">*</span></label>
                    <input type="text" name="code" value="{{ $reason->code }}" required maxlength="40" class="form-input font-mono" pattern="[A-Za-z0-9_\-]+">
                </div>
                <div>
                    <label class="block text-sm font-medium mb-1">{{ __('Sort order') }}</label>
                    <input type="number" name="sort_order" value="{{ $reason->sort_order }}" min="0" class="form-input">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">{{ __('Name') }} <span class="text-rose-500">*</span></label>
                <input type="text" name="name" value="{{ $reason->name }}" required maxlength="120" class="form-input">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">{{ __('Typical direction') }}</label>
                <select name="direction" class="form-select">
                    @foreach($directions as $k => $label)<option value="{{ $k }}" @selected($reason->direction === $k)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked($reason->is_active) class="h-4 w-4 rounded border-slate-300 text-primary"> {{ __('Active') }}
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'reason-{{ $reason->id }}')">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('Save') }}</button>
            </div>
        </form>
    </x-modal>
@endforeach

{{-- Create modal --}}
<x-modal name="reason-new" :title="__('New adjustment reason')">
    <form method="post" action="{{ route('adjustment-reasons.store') }}" class="space-y-4">
        @csrf
        <div class="grid grid-cols-2 gap-4">
            <x-input name="code" :label="__('Code')" required :placeholder="__('e.g. water_damage')" :help="__('Letters, numbers, dashes, underscores')" class="font-mono"/>
            <x-input name="sort_order" type="number" :label="__('Sort order')" :value="($reasons->max('sort_order') ?? 0) + 10" min="0"/>
        </div>
        <x-input name="name" :label="__('Name')" required :placeholder="__('e.g. Water damage')"/>
        <x-select name="direction" :label="__('Typical direction')" :options="$directions" value="both"/>
        <x-checkbox name="is_active" :label="__('Active')" :checked="true"/>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'reason-new')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('Create reason') }}</button>
        </div>
    </form>
</x-modal>

@if($errors->any())
    @push('scripts')
    <script>document.addEventListener('alpine:init', () => { window.addEventListener('load', () => window.dispatchEvent(new CustomEvent('open-modal', { detail: 'reason-new' }))); });</script>
    @endpush
@endif
@endsection
