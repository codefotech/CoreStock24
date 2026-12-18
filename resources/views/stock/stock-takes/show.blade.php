@extends('layouts.app')
@section('title', $take->number)

@php
    $draft = $take->isDraft();
    $showCost = auth()->user()->can('products.update_cost');
    $jsLines = $take->lines->map(fn ($l) => [
        'id' => $l->id,
        'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : '').($l->batch ? ' ['.$l->batch->batch_number.']' : ''),
        'codes' => array_values(array_unique(array_map('strtolower', array_filter([$l->product->sku, $l->product->barcode, $l->variant?->sku, $l->variant?->barcode, $l->batch?->batch_number])))),
        'expected' => (float) $l->expected_qty,
        'counted' => $l->counted_qty !== null ? (float) $l->counted_qty : '',
        'notes' => $l->notes ?? '',
        'unit_cost' => (float) $l->unit_cost,
    ])->values();
@endphp

@section('content')
<div x-data="countSheet(@js(['lines' => $jsLines, 'blind' => $blind]))" class="space-y-5">
<x-page-header :title="__('Stock take :number', ['number' => $take->number])" :back="route('stock-takes.index')"
               :subtitle="($take->name ? $take->name.' · ' : '').$take->store->name.' · '.$take->take_date->translatedFormat(\App\Services\Localization::datePattern()).' · '.($take->scope_type === 'category' ? __('Category: :name', ['name' => $take->scopeCategory?->name ?? __('—')]) : ($take->scope_type === 'location' ? __('Location: :location', ['location' => $take->scope_location]) : __('Full store')))">
    <a href="{{ route('stock-takes.print', [$take, 'blind' => $blind ? 1 : null]) }}" target="_blank" class="btn btn-secondary"><x-icon name="printer" class="w-4 h-4"/> {{ __('Print sheet') }}</a>
    <a href="{{ route('stock-takes.sheet', [$take, 'blind' => $blind ? 1 : null]) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export sheet') }}</a>
    @if($draft)
        <button type="button" class="btn btn-secondary" @click="$dispatch('open-modal', 'import-counts')"><x-icon name="upload" class="w-4 h-4"/> {{ __('Import counts') }}</button>
        @if($blindAvailable)
            <a href="{{ route('stock-takes.show', [$take, 'blind' => $blind ? null : 1]) }}" class="btn btn-ghost" title="{{ __('Blind counting hides expected quantities') }}">{{ $blind ? __('Show expected') : __('Blind mode') }}</a>
        @endif
        <x-confirm-button :action="route('stock-takes.cancel', $take)" :confirm="__('Cancel this stock take? No stock will change.')" class="btn btn-ghost">{{ __('Cancel take') }}</x-confirm-button>
        <x-confirm-button :action="route('stock-takes.destroy', $take)" method="DELETE" :confirm="__('Delete this draft stock take?')" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/> {{ __('Delete') }}</x-confirm-button>
        <button type="submit" form="count-form" class="btn btn-secondary"><x-icon name="check" class="w-4 h-4"/> {{ __('Save progress') }}</button>
        @can('stock_takes.post')
            <form method="post" action="{{ route('stock-takes.post', $take) }}" class="inline"
                  @submit="if (!confirm(@js(__('Post :number?', ['number' => $take->number])) + ' ' + (uncounted > 0 ? @js(__(':count uncounted line(s) will be :policy.', ['policy' => $take->uncounted_policy === 'zero' ? __('treated as ZERO') : __('left unchanged')])).replace(':count', uncounted) + ' ' : '') + @js(__('A movement is created for every variance and the take becomes read-only.')))) $event.preventDefault()">
                @csrf
                <button type="submit" class="btn btn-primary"><x-icon name="check-circle" class="w-4 h-4"/> {{ __('Post count') }}</button>
            </form>
        @endcan
    @endif
</x-page-header>

@if($draft)
<div class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800 flex items-start gap-2">
    <x-icon name="info" class="w-5 h-5 mt-0.5 text-sky-600"/>
    <div>{!! __('Unsaved counts are lost when you leave the page — use :save often. Posting applies movements that happened after the sheet was frozen, so sales during the count are safe (FR-STK-02).', ['save' => '<strong>'.__('Save progress').'</strong>']) !!}
        {!! __('Uncounted lines: :policy.', ['policy' => '<strong>'.($take->uncounted_policy === 'zero' ? __('treated as zero') : __('left unchanged')).'</strong>']) !!}</div>
</div>
@endif

<div class="grid grid-cols-2 lg:grid-cols-{{ $showCost ? 5 : 4 }} gap-4">
    <x-kpi :label="__('Lines')" :value="number_format($kpis['lines'])" icon="list" tone="primary"/>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-card p-4 flex items-center gap-4">
        <span class="h-12 w-12 shrink-0 rounded-xl flex items-center justify-center bg-emerald-50 text-emerald-600"><x-icon name="check-circle" class="w-6 h-6"/></span>
        <div><div class="text-xs font-medium text-muted">{{ __('Counted') }}</div><div class="text-2xl font-bold tabular-nums" x-text="counted"></div><div class="text-xs text-muted" x-text="@js(__(':count uncounted')).replace(':count', uncounted)"></div></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-card p-4 flex items-center gap-4">
        <span class="h-12 w-12 shrink-0 rounded-xl flex items-center justify-center bg-amber-50 text-amber-600"><x-icon name="exclamation" class="w-6 h-6"/></span>
        <div><div class="text-xs font-medium text-muted">{{ __('Lines with variance') }}</div><div class="text-2xl font-bold tabular-nums" x-text="withVariance"></div></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-card p-4 flex items-center gap-4">
        <span class="h-12 w-12 shrink-0 rounded-xl flex items-center justify-center bg-violet-50 text-violet-600"><x-icon name="adjustments" class="w-6 h-6"/></span>
        <div><div class="text-xs font-medium text-muted">{{ __('Net variance (qty)') }}</div><div class="text-2xl font-bold tabular-nums" :class="netQty < 0 ? 'text-rose-600' : (netQty > 0 ? 'text-emerald-600' : '')" x-text="(netQty > 0 ? '+' : '') + fmt(netQty)"></div></div>
    </div>
    @if($showCost)
    <div class="bg-white rounded-2xl border border-slate-200 shadow-card p-4 flex items-center gap-4">
        <span class="h-12 w-12 shrink-0 rounded-xl flex items-center justify-center bg-primary-50 text-primary"><x-icon name="currency" class="w-6 h-6"/></span>
        <div><div class="text-xs font-medium text-muted">{{ __('Net variance (value)') }}</div><div class="text-2xl font-bold tabular-nums" :class="netValue < 0 ? 'text-rose-600' : (netValue > 0 ? 'text-emerald-600' : '')" x-text="(netValue > 0 ? '+' : '') + money(netValue)"></div><div class="text-xs text-muted">{{ __('at frozen average cost') }}</div></div>
    </div>
    @endif
</div>

@if($draft)
<x-card>
    <div class="flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-64">
            <label class="block text-sm font-medium mb-1">{{ __('Scan or type a SKU / barcode / batch and press Enter') }}</label>
            <label class="relative block">
                <span class="absolute inset-y-0 left-3 flex items-center text-muted"><x-icon name="barcode" class="w-4 h-4"/></span>
                <input type="text" x-model="scan" x-ref="scan" @keydown.enter.prevent="onScan()" class="form-input pl-9" placeholder="{{ __('Scan here… (F8 focuses this box)') }}" autocomplete="off">
            </label>
        </div>
        <div class="flex rounded-lg border border-slate-200 overflow-hidden text-sm">
            <button type="button" @click="mode = 'enter'" :class="mode === 'enter' ? 'bg-primary text-white' : 'bg-white text-ink hover:bg-slate-50'" class="px-3 py-2 font-medium">{{ __('Enter count') }}</button>
            <button type="button" @click="mode = 'add'" :class="mode === 'add' ? 'bg-primary text-white' : 'bg-white text-ink hover:bg-slate-50'" class="px-3 py-2 font-medium border-l border-slate-200">{{ __('Add 1 each') }}</button>
        </div>
        <div class="text-sm min-w-48" :class="messageTone === 'error' ? 'text-rose-600' : 'text-emerald-700'" x-text="message"></div>
    </div>
    <p class="text-xs text-muted mt-2"><strong>{{ __('Enter count') }}</strong>: {{ __('the scan jumps to the line so you type the quantity.') }} <strong>{{ __('Add 1 each') }}</strong>: {{ __('every scan adds one to the counted quantity.') }}</p>
</x-card>
@endif

<x-card :title="__('Count sheet')" :padding="false">
    <x-slot:actions>
        @if($blind)<x-badge tone="warning">{{ __('Blind: expected hidden') }}</x-badge>@endif
        <span class="text-xs text-muted">{{ __('Frozen :time', ['time' => $take->lines->first()?->snapshot_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) ?? $take->created_at->translatedFormat(\App\Services\Localization::dateTimePattern())]) }}</span>
    </x-slot:actions>
    <form id="count-form" method="post" action="{{ route('stock-takes.update', $take) }}">
        @csrf @method('PUT')
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Product') }}</th>
                    <th>{{ __('Batch') }}</th>
                    <th>{{ __('Location') }}</th>
                    @unless($blind)<th class="num">{{ __('Expected') }}</th>@endunless
                    <th class="num w-36">{{ __('Counted') }}</th>
                    @unless($blind)<th class="num">{{ __('Variance') }}</th>@endunless
                    @if($showCost && ! $blind)<th class="num">{{ __('Variance value') }}</th>@endif
                    <th class="w-56">{{ __('Notes') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($take->lines as $i => $line)
                    <tr :class="variance(lines[{{ $i }}]) !== null && variance(lines[{{ $i }}]) !== 0 ? 'bg-amber-50/40' : ''">
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>
                            <div class="font-medium">{{ $line->product->name }}@if($line->variant) <span class="text-muted">· {{ $line->variant->name }}</span>@endif</div>
                            <div class="text-xs text-muted">{{ $line->variant?->sku ?? $line->product->sku }}@if($line->product->barcode) · {{ $line->product->barcode }}@endif · {{ $line->product->unit?->code }}</div>
                        </td>
                        <td class="font-mono text-sm">
                            @if($line->batch)
                                {{ $line->batch->batch_number }}
                                @if($line->batch->expires_at)<div class="text-xs text-muted font-sans">{{ __('exp :date', ['date' => $line->batch->expires_at->translatedFormat(\App\Services\Localization::datePattern())]) }}</div>@endif
                            @else {{ __('—') }}
                            @endif
                        </td>
                        <td class="text-muted whitespace-nowrap">{{ $line->location ?: __('—') }}</td>
                        @unless($blind)<td class="num text-muted">@qty($line->expected_qty)</td>@endunless
                        <td class="num">
                            @if($draft)
                                <input type="number" step="0.0001" min="0" id="count-{{ $i }}" name="lines[{{ $line->id }}][counted_qty]" x-model="lines[{{ $i }}].counted"
                                       @keydown.enter.prevent="$refs.scan && $refs.scan.focus()"
                                       class="form-input form-input-sm text-right" :class="lines[{{ $i }}].counted === '' ? '' : 'border-emerald-300'" placeholder="{{ __('—') }}">
                            @else
                                <span class="font-semibold">{{ $line->counted_qty !== null ? qty($line->counted_qty) : __('—') }}</span>
                            @endif
                        </td>
                        @unless($blind)
                        <td class="num font-semibold" :class="variance(lines[{{ $i }}]) < 0 ? 'text-rose-600' : (variance(lines[{{ $i }}]) > 0 ? 'text-emerald-600' : 'text-muted')"
                            x-text="variance(lines[{{ $i }}]) === null ? @js(__('—')) : (variance(lines[{{ $i }}]) > 0 ? '+' : '') + fmt(variance(lines[{{ $i }}]))"></td>
                        @endunless
                        @if($showCost && ! $blind)
                        <td class="num text-muted" x-text="variance(lines[{{ $i }}]) === null ? @js(__('—')) : money(variance(lines[{{ $i }}]) * lines[{{ $i }}].unit_cost)"></td>
                        @endif
                        <td>
                            @if($draft)
                                <input type="text" name="lines[{{ $line->id }}][notes]" x-model="lines[{{ $i }}].notes" class="form-input form-input-sm" placeholder="{{ __('Optional') }}">
                            @else
                                <span class="text-muted">{{ $line->notes ?: __('—') }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-8">{{ __('The sheet is empty: no stock levels matched the scope.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($draft && $take->lines->isNotEmpty())
            <div class="px-5 py-4 border-t border-slate-100 flex items-center gap-2">
                <button type="submit" class="btn btn-secondary"><x-icon name="check" class="w-4 h-4"/> {{ __('Save progress') }}</button>
                <span class="text-xs text-muted">{{ __('The take stays in draft; post it from the top of the page when the count is complete.') }}</span>
            </div>
        @endif
    </form>
</x-card>

@if(! $draft)
<x-card :title="__('Document')">
    <dl class="grid sm:grid-cols-4 gap-4 text-sm">
        <div><dt class="text-xs text-muted">{{ __('Status') }}</dt><dd class="mt-0.5"><x-status-badge :status="$take->status"/></dd></div>
        <div><dt class="text-xs text-muted">{{ __('Created by') }}</dt><dd class="mt-0.5">{{ $take->creator?->name ?? __('—') }} <span class="text-xs text-muted">{{ $take->created_at->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
        <div><dt class="text-xs text-muted">{{ __('Posted by') }}</dt><dd class="mt-0.5">{{ $take->poster?->name ?? __('—') }} <span class="text-xs text-muted">{{ $take->posted_at?->translatedFormat(\App\Services\Localization::dateTimePattern()) }}</span></dd></div>
        <div><dt class="text-xs text-muted">{{ __('Movements') }}</dt><dd class="mt-0.5">@if($take->status === 'posted')<a href="{{ route('stock-activity.index', ['store_id' => $take->store_id, 'q' => $take->number]) }}" class="text-primary hover:underline">{{ __('Open in stock activity →') }}</a>@else {{ __('—') }}@endif</dd></div>
        @if($take->notes)<div class="sm:col-span-4"><dt class="text-xs text-muted">{{ __('Notes') }}</dt><dd class="mt-0.5 whitespace-pre-line">{{ $take->notes }}</dd></div>@endif
    </dl>
</x-card>
@endif

@if($draft)
<x-modal name="import-counts" :title="__('Import counted quantities')">
    <form method="post" action="{{ route('stock-takes.import', $take) }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <p class="text-sm text-muted">{!! __('CSV with header :header and optionally :batch for batch-tracked lines and :notes. Matching lines get their counted quantity replaced; other lines are untouched (FR-STK-05).', ['header' => '<code>sku_or_barcode,counted_qty</code>', 'batch' => '<code>batch_number</code>', 'notes' => '<code>notes</code>']) !!}</p>
        <input type="file" name="file" accept=".csv,text/csv" required class="block w-full text-sm text-muted file:mr-3 file:btn file:btn-secondary file:btn-sm">
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'import-counts')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('Import') }}</button>
        </div>
    </form>
</x-modal>
@endif
</div>
@endsection

@push('scripts')
<script>
function countSheet(config) {
    return {
        lines: config.lines,
        blind: config.blind,
        mode: 'enter', scan: '', message: '', messageTone: 'ok',
        init() {
            window.addEventListener('keydown', (e) => { if (e.key === 'F8' && this.$refs.scan) { e.preventDefault(); this.$refs.scan.focus(); } });
        },
        isCounted(l) { return l.counted !== '' && l.counted !== null && l.counted !== undefined; },
        variance(l) { return this.isCounted(l) ? Math.round((parseFloat(l.counted) - l.expected) * 10000) / 10000 : null; },
        get counted() { return this.lines.filter(l => this.isCounted(l)).length; },
        get uncounted() { return this.lines.length - this.counted; },
        get withVariance() { return this.lines.filter(l => { const v = this.variance(l); return v !== null && v !== 0; }).length; },
        get netQty() { return Math.round(this.lines.reduce((s, l) => s + (this.variance(l) || 0), 0) * 10000) / 10000; },
        get netValue() { return Math.round(this.lines.reduce((s, l) => s + (this.variance(l) || 0) * l.unit_cost, 0) * 100) / 100; },
        onScan() {
            const code = this.scan.trim().toLowerCase();
            if (!code) return;
            const i = this.lines.findIndex(l => l.codes.includes(code));
            if (i < 0) { this.message = @js(__('No line matches ":code"')).replace(':code', this.scan.trim()); this.messageTone = 'error'; this.scan = ''; return; }
            const l = this.lines[i];
            if (this.mode === 'add') {
                l.counted = Math.round(((parseFloat(l.counted) || 0) + 1) * 10000) / 10000;
                this.message = l.name + ' → ' + l.counted;
            } else {
                this.message = @js(__('Enter the count for :name')).replace(':name', l.name);
                this.$nextTick(() => { const el = document.getElementById('count-' + i); if (el) { el.scrollIntoView({ block: 'center' }); el.focus(); el.select(); } });
            }
            this.messageTone = 'ok';
            this.scan = '';
        },
        fmt(n) { return (Math.round(n * 10000) / 10000).toLocaleString(undefined, { maximumFractionDigits: 4 }); },
        money(n) { return @js(config('corestock.currency_symbol')) + ' ' + (Math.round(n * 100) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    };
}
</script>
@endpush
