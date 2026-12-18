@extends('layouts.app')
@section('title', __('Stock transfers'))

@section('content')
<x-page-header :title="__('Stock transfers')" :subtitle="__('Move stock between stores: Requested → Draft → In transit → Received.')">
    <a href="{{ route('transfers.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('transfers.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New transfer') }}</a>
</x-page-header>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <x-kpi :label="__('Requested')" :value="number_format($kpis['requested'] ?? 0)" icon="paper-airplane" tone="violet" :href="route('transfers.index', ['status' => 'requested'])"/>
    <x-kpi :label="__('Draft')" :value="number_format($kpis['draft'] ?? 0)" icon="document-text" tone="slate" :href="route('transfers.index', ['status' => 'draft'])"/>
    <x-kpi :label="__('In transit')" :value="number_format($kpis['in_transit'] ?? 0)" icon="truck" tone="warning" :href="route('transfers.index', ['status' => 'in_transit'])"/>
    <x-kpi :label="__('Received')" :value="number_format($kpis['received'] ?? 0)" icon="check-circle" tone="success" :href="route('transfers.index', ['status' => 'received'])"/>
    <x-kpi :label="__('Cancelled')" :value="number_format($kpis['cancelled'] ?? 0)" icon="x" tone="danger" :href="route('transfers.index', ['status' => 'cancelled'])"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-48">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('From store') }}</label>
                <select name="from_store_id" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    @foreach(\App\Models\Store::orderBy('name')->get() as $s)
                        <option value="{{ $s->id }}" @selected(request('from_store_id') == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-48">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('To store') }}</label>
                <select name="to_store_id" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    @foreach(\App\Models\Store::orderBy('name')->get() as $s)
                        <option value="{{ $s->id }}" @selected(request('to_store_id') == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="w-36">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Status') }}</label>
                <select name="status" class="form-select">
                    <option value="">{{ __('Any') }}</option>
                    @foreach($statuses as $k => $label)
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
            <div class="w-44">
                <label class="block text-xs font-medium text-muted mb-1">{{ __('Number') }}</label>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('TRF-…') }}" class="form-input">
            </div>
        </x-filter-bar>
    </div>

    @if($transfers->isEmpty())
        <x-empty-state :title="__('No transfers')" :message="__('Create a transfer to move stock from one store to another.')" icon="truck">
            <a href="{{ route('transfers.create') }}" class="btn btn-primary">{{ __('New transfer') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
            <tr>
                <th>{{ __('Number') }}</th>
                <th>{{ __('Date') }}</th>
                <th>{{ __('From') }}</th>
                <th>{{ __('To') }}</th>
                <th class="num">{{ __('Items') }}</th>
                <th>{{ __('Status') }}</th>
                <th>{{ __('By') }}</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach($transfers as $t)
                <tr>
                    <td><a href="{{ route('transfers.show', $t) }}" class="font-semibold text-primary hover:underline">{{ $t->number }}</a></td>
                    <td class="whitespace-nowrap">
                        {{ $t->transfer_date->translatedFormat(\App\Services\Localization::datePattern()) }}
                        @if($t->expected_arrival_date)<div class="text-xs text-muted">{{ __('ETA :date', ['date' => $t->expected_arrival_date->translatedFormat('d M')]) }}</div>@endif
                    </td>
                    <td class="whitespace-nowrap">{{ $t->fromStore->name }}</td>
                    <td class="whitespace-nowrap">{{ $t->toStore->name }}</td>
                    <td class="num">{{ $t->lines_count }}</td>
                    <td><x-status-badge :status="$t->status"/></td>
                    <td class="text-muted whitespace-nowrap text-xs">
                        @if($t->status === 'received')
                            {{ __('Received by :name', ['name' => $t->receiver?->name ?? __('—')]) }}<div>{{ $t->received_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</div>
                        @elseif($t->status === 'in_transit')
                            {{ __('Dispatched by :name', ['name' => $t->dispatcher?->name ?? __('—')]) }}<div>{{ $t->dispatched_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</div>
                        @else
                            {{ __('Created by :name', ['name' => $t->creator?->name ?? __('—')]) }}
                        @endif
                    </td>
                    <td class="text-right whitespace-nowrap">
                        @if($t->status === 'in_transit')
                            @can('transfers.receive')<a href="{{ route('transfers.receive', $t) }}" class="btn btn-sm btn-primary">{{ __('Receive') }}</a>@endcan
                        @elseif($t->isEditableBy(auth()->user()))
                            <a href="{{ route('transfers.edit', $t) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>
                        @else
                            <a href="{{ route('transfers.show', $t) }}" class="btn btn-sm btn-ghost"><x-icon name="eye" class="w-4 h-4"/></a>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $transfers->links() }}
    @endif
</x-card>
@endsection
