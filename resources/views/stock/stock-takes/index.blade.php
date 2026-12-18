@extends('layouts.app')
@section('title', __('Stock takes'))

@section('content')
<x-page-header :title="__('Stock takes')" :subtitle="__('Compare a physical count with recorded stock and correct every variance in one document.')">
    <a href="{{ route('stock-takes.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('stock-takes.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('Start a count') }}</a>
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
                    @foreach(['draft' => __('Draft'), 'posted' => __('Posted'), 'cancelled' => __('Cancelled')] as $k => $label)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>
                    @endforeach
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
            <div class="w-56">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Search') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Number or name…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($takes->isEmpty())
        <x-empty-state :title="__('No stock takes')" :message="__('Start a count to reconcile a store\'s physical stock with the system.')" icon="clipboard-check">
            <a href="{{ route('stock-takes.create') }}" class="btn btn-primary">{{ __('Start a count') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Number') }}</th>
                <th>{{ __('Name') }}</th>
                <th>{{ __('Date') }}</th>
                <th>{{ __('Store') }}</th>
                <th>{{ __('Scope') }}</th>
                <th class="num">{{ __('Items') }}</th>
                <th class="num">{{ __('Counted') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('By') }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach($takes as $t)
                <tr>
                    <td><a href="{{ route('stock-takes.show', $t) }}" class="font-semibold text-primary hover:underline">{{ $t->number }}</a></td>
                    <td>{{ $t->name ?: __('—') }}</td>
                    <td class="whitespace-nowrap">{{ $t->take_date->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                    <td class="text-muted whitespace-nowrap">{{ $t->store->name }}</td>
                    <td class="text-muted">
                        @if($t->scope_type === 'category') {{ __('Category: :name', ['name' => $t->scopeCategory?->name ?? __('—')]) }}
                        @elseif($t->scope_type === 'location') {{ __('Location: :location', ['location' => $t->scope_location]) }}
                        @else {{ __('Full store') }}
                        @endif
                    </td>
                    <td class="num">{{ number_format($t->lines_count) }}</td>
                    <td class="num">
                        {{ number_format($t->counted_count) }}
                        @if($t->lines_count > 0)<span class="text-xs text-muted">({{ round($t->counted_count / $t->lines_count * 100) }}%)</span>@endif
                    </td>
                    <td><x-status-badge :status="$t->status"/></td>
                    <td class="text-muted whitespace-nowrap">
                        @if($t->status === 'posted')
                            {{ $t->poster?->name ?? __('—') }}<div class="text-xs">{{ $t->posted_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</div>
                        @else
                            {{ $t->creator?->name ?? __('—') }}
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $takes->links() }}
    @endif
</x-card>
@endsection
