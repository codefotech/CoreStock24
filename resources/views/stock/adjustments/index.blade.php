@extends('layouts.app')
@section('title', __('Stock adjustments'))

@section('content')
<x-page-header :title="__('Stock adjustments')" :subtitle="__('Manual stock in / out at one store. Drafts have no stock effect until posted (FR-ADJ-01).')">
    <a href="{{ route('adjustment-reasons.index') }}" class="btn btn-ghost"><x-icon name="list" class="w-4 h-4"/> {{ __('Reasons') }}</a>
    <a href="{{ route('adjustments.import') }}" class="btn btn-secondary"><x-icon name="upload" class="w-4 h-4"/> {{ __('Import CSV') }}</a>
    <a href="{{ route('adjustments.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('adjustments.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New adjustment') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-52">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Store') }}</label>
                <select name="store_id" class="form-select">
                    <option value="">{{ __('All my stores') }}</option>
                    @foreach(accessible_stores() as $s)
                        <option value="{{ $s->id }}" @selected($storeId == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-36">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Status') }}</label>
                <select name="status" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    <option value="draft" @selected(request('status') === 'draft')>{{ __('Draft') }}</option>
                    <option value="posted" @selected(request('status') === 'posted')>{{ __('Posted') }}</option>
                </select>
            </div>
            <div class="w-40">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('From') }}</label>
                <input type="date" name="from" value="{{ request('from') }}" class="form-input">
            </div>
            <div class="w-40">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('To') }}</label>
                <input type="date" name="to" value="{{ request('to') }}" class="form-input">
            </div>
            <div class="w-64">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Search') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number, reason, product…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($adjustments->isEmpty())
        <x-empty-state :title="__('No adjustments')" :message="__('Record opening stock, damage, expiry or recount corrections with an adjustment.')" icon="adjustments">
            <a href="{{ route('adjustments.create') }}" class="btn btn-primary">{{ __('New adjustment') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Number') }}</th>
                <th>{{ __('Date') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Reason') }}</th>
                <th>{{ __('Items') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('Posted by') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach($adjustments as $a)
                <tr>
                    <td><a href="{{ route('adjustments.show', $a) }}" class="font-semibold text-primary hover:underline">{{ $a->number }}</a></td>
                    <td class="whitespace-nowrap">{{ $a->adjustment_date->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                    <td class="text-muted whitespace-nowrap">{{ $a->store->name }}</td>
                    <td>
                        {{ $a->reason?->name ?? ($a->reason_text ?: __('—')) }}
                        @if($a->reason && $a->reason_text)<div class="text-xs text-muted truncate max-w-xs">{{ $a->reason_text }}</div>@endif
                    </td>
                    <td class="whitespace-nowrap">
                        {{ $a->lines_count === 1 ? __(':count line', ['count' => $a->lines_count]) : __(':count lines', ['count' => $a->lines_count]) }}
                        <span class="text-muted">·</span>
                        <span class="text-emerald-600">+@qty($a->total_in ?? 0)</span> / <span class="text-rose-600">−@qty($a->total_out ?? 0)</span>
                    </td>
                    <td><x-status-badge :status="$a->status"/></td>
                    <td class="text-muted whitespace-nowrap">
                        @if($a->status === 'posted')
                            {{ $a->poster?->name ?? __('—') }}<div class="text-xs">{{ $a->posted_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</div>
                        @else
                            <span class="text-xs">{{ __('Created by :name', ['name' => $a->creator?->name ?? __('—')]) }}</span>
                        @endif
                    </td>
                    <td class="text-right whitespace-nowrap">
                        @if($a->isDraft())
                            <a href="{{ route('adjustments.edit', $a) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit draft') }}"><x-icon name="pencil" class="w-4 h-4"/></a>
                            <x-confirm-button :action="route('adjustments.destroy', $a)" method="DELETE" :confirm="__('Delete this draft adjustment?')" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @else
                            <a href="{{ route('adjustments.show', $a) }}" class="btn btn-sm btn-ghost"><x-icon name="eye" class="w-4 h-4"/></a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $adjustments->links() }}
    @endif
</x-card>
@endsection
