@extends('layouts.app')
@section('title', __('Audit log'))

@php
    $actionTones = ['created' => 'success', 'updated' => 'info', 'posted' => 'primary', 'completed' => 'primary', 'received' => 'primary', 'dispatched' => 'violet', 'voided' => 'danger', 'cancelled' => 'danger', 'deleted' => 'danger', 'settings' => 'warning', 'login' => 'slate'];
    $controller = \App\Http\Controllers\Admin\AuditLogController::class;
@endphp

@section('content')
<x-page-header :title="__('Audit log')" :subtitle="__('Who changed what, when and from where. Settings changes keep old and new values (FR-SET-01, NFR-05).')">
    <a href="{{ route('audit-log.index', array_merge(request()->query(), ['export' => 'csv'])) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-52"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Subject (number, name, key)…') }}" class="form-input"></div>
            <div class="w-44"><select name="user_id" class="form-select">
                <option value="">{{ __('All users') }}</option>
                @foreach($users as $id => $name)<option value="{{ $id }}" @selected((string) request('user_id') === (string) $id)>{{ $name }}</option>@endforeach
            </select></div>
            <div class="w-36"><select name="action" class="form-select">
                <option value="">{{ __('All actions') }}</option>
                @foreach($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ ucfirst($a) }}</option>@endforeach
            </select></div>
            <div class="w-44"><select name="subject_type" class="form-select">
                <option value="">{{ __('All subjects') }}</option>
                @foreach($subjectTypes as $t)<option value="{{ $t }}" @selected(request('subject_type') === $t)>{{ \Illuminate\Support\Str::headline($t) }}</option>@endforeach
            </select></div>
            <div class="w-40"><select name="store_id" class="form-select">
                <option value="">{{ __('All stores') }}</option>
                @foreach($stores as $id => $name)<option value="{{ $id }}" @selected((string) request('store_id') === (string) $id)>{{ $name }}</option>@endforeach
            </select></div>
            <div><label class="block text-xs text-muted mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-input"></div>
            <div><label class="block text-xs text-muted mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-input"></div>
        </x-filter-bar>
    </div>

    @if($logs->isEmpty())
        <x-empty-state :title="__('No audit entries')" :message="__('Nothing matches these filters.')" icon="document-text"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th class="w-8"></th><th>{{ __('Time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Store') }}</th><th>{{ __('IP') }}</th></tr></thead>
            @foreach($logs as $log)
                @php($diff = $controller::diff($log->before, $log->after))
                @php($link = $controller::link($log))
                @php($hasDetail = $diff || $log->before || $log->after)
                <tbody x-data="{ open: false }">
                <tr class="{{ $hasDetail ? 'cursor-pointer' : '' }}" @if($hasDetail) @click="open = !open" @endif>
                    <td class="text-muted">
                        @if($hasDetail)<x-icon name="chevron-right" class="w-4 h-4 transition-transform" x-bind:class="open ? 'rotate-90' : ''"/>@endif
                    </td>
                    <td class="whitespace-nowrap text-sm tabular-nums" title="{{ $log->created_at?->diffForHumans() }}">{{ $log->created_at?->translatedFormat(\App\Services\Localization::dateTimePattern().':s') }}</td>
                    <td class="text-sm">{{ $log->user?->name ?? __('System') }}</td>
                    <td><x-badge :tone="$actionTones[$log->action] ?? 'slate'">{{ ucfirst($log->action) }}</x-badge></td>
                    <td class="text-sm">
                        @if($log->subject_type)<span class="text-xs text-muted">{{ \Illuminate\Support\Str::headline($log->subject_type) }}</span>@endif
                        @if($link)
                            <a href="{{ $link }}" class="ml-1 font-medium text-primary hover:underline" @click.stop>{{ $log->subject_label ?? '#'.$log->subject_id }}</a>
                        @else
                            <span class="ml-1 font-medium">{{ $log->subject_label ?? ($log->subject_id ? '#'.$log->subject_id : __('—')) }}</span>
                        @endif
                    </td>
                    <td class="text-sm">{{ $log->store?->code ?? __('—') }}</td>
                    <td class="text-xs font-mono text-muted">{{ $log->ip ?? __('—') }}</td>
                </tr>
                @if($hasDetail)
                <tr x-show="open" x-cloak class="bg-slate-50/70">
                    <td></td>
                    <td colspan="6" class="!py-3">
                        @if($diff)
                            <div class="text-xs font-semibold text-muted uppercase tracking-wider mb-2">{{ count($diff) === 1 ? __(':count field changed', ['count' => count($diff)]) : __(':count fields changed', ['count' => count($diff)]) }}</div>
                            <div class="grid grid-cols-[minmax(8rem,auto)_1fr_1fr] gap-x-4 gap-y-1 text-sm max-w-4xl">
                                <div class="text-xs text-muted">{{ __('Field') }}</div><div class="text-xs text-muted">{{ __('Before') }}</div><div class="text-xs text-muted">{{ __('After') }}</div>
                                @foreach($diff as $field => [$before, $after])
                                    <div class="font-mono text-xs pt-0.5">{{ $field }}</div>
                                    <div class="font-mono text-xs break-all rounded bg-rose-50 text-rose-800 px-2 py-0.5">{{ $controller::scalar($before) }}</div>
                                    <div class="font-mono text-xs break-all rounded bg-emerald-50 text-emerald-800 px-2 py-0.5">{{ $controller::scalar($after) }}</div>
                                @endforeach
                            </div>
                        @else
                            @php($snapshot = $log->after ?: $log->before)
                            <div class="text-xs font-semibold text-muted uppercase tracking-wider mb-2">{{ $log->after ? __('Snapshot') : __('Deleted record') }}</div>
                            <div class="grid grid-cols-[minmax(8rem,auto)_1fr] gap-x-4 gap-y-1 text-sm max-w-4xl">
                                @foreach($snapshot as $field => $value)
                                    <div class="font-mono text-xs pt-0.5">{{ $field }}</div>
                                    <div class="font-mono text-xs break-all">{{ $controller::scalar($value) }}</div>
                                @endforeach
                            </div>
                        @endif
                    </td>
                </tr>
                @endif
                </tbody>
            @endforeach
        </table>
    </div>
    {{ $logs->links() }}
    @endif
</x-card>
@endsection
