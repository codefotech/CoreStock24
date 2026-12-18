@extends('layouts.app')
@section('title', __($report['title']))

@php
    // Formats one cell for the generic report table. Column types: text | qty | money | int | pct | ratio | date | datetime | badge | link.
    $badgeTones = ['slate' => 'bg-slate-100 text-slate-700', 'primary' => 'bg-primary-50 text-primary-700', 'success' => 'bg-emerald-50 text-emerald-700', 'warning' => 'bg-amber-50 text-amber-700', 'danger' => 'bg-rose-50 text-rose-700', 'info' => 'bg-sky-50 text-sky-700', 'violet' => 'bg-violet-50 text-violet-700'];
    $cell = function (array $col, array $row) use ($badgeTones): string {
        $v = $row[$col['key']] ?? null;
        $type = $col['type'] ?? 'text';
        if ($v === null || $v === '') {
            return '<span class="text-muted">'.e(__('—')).'</span>';
        }
        return match ($type) {
            'qty' => e(qty($v)),
            'money' => e(money($v)),
            'int' => e(number_format((float) $v)),
            'pct' => e(number_format((float) $v, 1)).' %',
            'ratio' => e(number_format((float) $v, 2)).'×',
            'date' => e($v instanceof \Carbon\Carbon ? $v->translatedFormat(\App\Services\Localization::datePattern()) : $v),
            'datetime' => e($v instanceof \Carbon\Carbon ? $v->translatedFormat(\App\Services\Localization::dateTimePattern()) : $v),
            'badge' => '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap '.($badgeTones[$row[$col['key'].'_tone'] ?? 'slate'] ?? $badgeTones['slate']).'">'.e($v).'</span>',
            'link' => ! empty($row[$col['key'].'_url']) ? '<a href="'.e($row[$col['key'].'_url']).'" class="font-medium text-primary hover:underline">'.e($v).'</a>' : '<span class="font-medium">'.e($v).'</span>',
            default => e($v),
        };
    };
    $isNum = fn (array $col) => in_array($col['type'] ?? 'text', ['qty', 'money', 'int', 'pct', 'ratio'], true);
    $exportUrl = request()->fullUrlWithQuery(['export' => 1]);
    $grouped = $groupBy ? $rows->groupBy($groupBy) : null;
@endphp

@section('content')
<x-page-header :title="__($report['title'])" :subtitle="$subtitle ?? __($report['description'])" :back="route('reports.index')">
    @can('reports.export')
        <a href="{{ $exportUrl }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    @endcan
    <button type="button" onclick="window.print()" class="btn btn-ghost no-print"><x-icon name="printer" class="w-4 h-4"/> {{ __('Print') }}</button>
</x-page-header>

@if($filters)
<x-card>
    <x-filter-bar :reset="route('reports.show', $slug)">
        @foreach($filters as $f)
            <div class="{{ $f['width'] ?? 'w-44' }}">
                <label class="block text-xs font-medium text-muted mb-1">{{ $f['label'] }}</label>
                @if($f['type'] === 'select')
                    <select name="{{ $f['name'] }}" class="form-select">
                        @if(($f['placeholder'] ?? null) !== null)<option value="">{{ $f['placeholder'] }}</option>@endif
                        @foreach($f['options'] as $value => $label)
                            <option value="{{ $value }}" @selected((string) ($f['value'] ?? '') === (string) $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="{{ $f['type'] }}" name="{{ $f['name'] }}" value="{{ $f['value'] ?? '' }}" placeholder="{{ $f['placeholder'] ?? '' }}" class="form-input" @if($f['type'] === 'number') min="1" @endif>
                @endif
            </div>
        @endforeach
    </x-filter-bar>
</x-card>
@endif

@if($kpis)
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    @foreach($kpis as $k)
        <x-kpi :label="$k['label']" :value="$k['value']" :hint="$k['hint'] ?? null" :icon="$k['icon'] ?? 'chart-bar'" :tone="$k['tone'] ?? 'primary'"/>
    @endforeach
</div>
@endif

<x-card :padding="false">
    @if($rows->isEmpty())
        <x-empty-state :title="__('Nothing to report')" :message="$empty ?? __('No rows match the current filters.')" :icon="$report['icon']"/>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead>
                <tr>@foreach($columns as $col)<th class="{{ $isNum($col) ? 'num' : '' }}">{{ $col['label'] }}</th>@endforeach</tr>
            </thead>
            <tbody>
            @if($grouped)
                @foreach($grouped as $groupLabel => $groupRows)
                    <tr class="bg-slate-50"><td colspan="{{ count($columns) }}" class="font-semibold text-ink py-2">{{ $groupLabel }} <span class="text-xs text-muted font-normal">· {{ $groupRows->count() }} {{ trans_choice('row|rows', $groupRows->count()) }}</span></td></tr>
                    @foreach($groupRows as $row)
                        <tr>@foreach($columns as $col)<td class="{{ $isNum($col) ? 'num' : '' }}">{!! $cell($col, $row) !!}</td>@endforeach</tr>
                    @endforeach
                    @if($totals)
                        <tr class="bg-slate-50/60">
                            @foreach($columns as $i => $col)
                                <td class="{{ $isNum($col) ? 'num' : '' }} text-xs font-semibold text-muted py-2">
                                    @if($i === 0 && ! in_array($col['key'], $totals, true)) {{ __('Subtotal') }}
                                    @elseif(in_array($col['key'], $totals, true)) {!! $cell($col, [$col['key'] => $groupRows->sum($col['key'])]) !!}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
            @else
                @foreach($rows as $row)
                    <tr>@foreach($columns as $col)<td class="{{ $isNum($col) ? 'num' : '' }}">{!! $cell($col, $row) !!}</td>@endforeach</tr>
                @endforeach
            @endif
            </tbody>
            @if($totals)
            <tfoot>
                <tr class="border-t-2 border-slate-200 bg-white">
                    @foreach($columns as $i => $col)
                        <td class="{{ $isNum($col) ? 'num' : '' }} font-bold py-3">
                            @if($i === 0 && ! in_array($col['key'], $totals, true)) {{ __('Total') }}
                            @elseif(in_array($col['key'], $totals, true)) {!! $cell($col, [$col['key'] => $sums[$col['key']]]) !!}
                            @endif
                        </td>
                    @endforeach
                </tr>
            </tfoot>
            @endif
        </table>
    </div>
    <div class="px-5 py-3 border-t border-slate-100 text-xs text-muted flex flex-wrap justify-between gap-2">
        <span>{{ number_format($rows->count()) }} {{ trans_choice('row|rows', $rows->count()) }} · {{ __('generated :date', ['date' => now()->translatedFormat(\App\Services\Localization::dateTimePattern())]) }}</span>
        @if($note)<span>{{ $note }}</span>@endif
    </div>
    @endif
</x-card>
@endsection
