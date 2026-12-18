@extends('layouts.app')
@section('title', __('Dashboard'))

@section('content')
@can('settings.manage')
    @if($update = \App\Services\UpdateCheck::available())
        <div class="rounded-xl border px-4 py-3 text-sm flex flex-wrap items-center gap-x-3 gap-y-1 {{ $update['security'] ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-primary-50 border-primary-100 text-ink' }}">
            <x-icon :name="$update['security'] ? 'exclamation' : 'arrow-path'" class="w-5 h-5 shrink-0"/>
            <span class="font-medium">{{ $update['security'] ? __('Security update: CoreStock24 :version is available.', ['version' => $update['version']]) : __('CoreStock24 :version is available.', ['version' => $update['version']]) }}</span>
            @if($update['message'])<span class="text-muted">{{ $update['message'] }}</span>@endif
            <a href="{{ $update['url'] }}" target="_blank" rel="noopener" class="ms-auto btn btn-sm btn-secondary">{{ __('Release notes') }}</a>
        </div>
    @endif
@endcan
<div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
    <div>
        <h1 class="text-2xl font-bold tracking-tight">{{ now()->hour < 12 ? __('Good morning') : (now()->hour < 17 ? __('Good afternoon') : __('Good evening')) }}, {{ Str::before(auth()->user()->name, ' ') }}!</h1>
        <p class="text-sm text-muted mt-0.5">{{ __('Here is what is happening across your stock today, :date.', ['date' => now()->translatedFormat('D, '.\App\Services\Localization::datePattern())]) }}</p>
    </div>
    <form method="get" class="flex items-center gap-2">
        <select name="store_id" class="form-select w-56" onchange="this.form.submit()">
            <option value="">{{ __('All my stores') }}</option>
            @foreach(accessible_stores() as $s)
                <option value="{{ $s->id }}" @selected($storeId == $s->id)>{{ $s->name }}</option>
            @endforeach
        </select>
    </form>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <x-kpi :label="__('Active products')" :value="number_format($kpis['products'])" icon="cube" tone="primary" :href="route('products.index')"/>
    @can('products.update_cost')
        <x-kpi :label="__('Stock value (at cost)')" :value="money($kpis['stock_value'])" :hint="__(':count units on hand', ['count' => number_format($kpis['units_in_stock'])])" icon="currency" tone="success" :href="route('available-stock.index')"/>
    @else
        <x-kpi :label="__('Units in stock')" :value="number_format($kpis['units_in_stock'])" icon="archive-box" tone="success" :href="route('available-stock.index')"/>
    @endcan
    <x-kpi :label="__('Low stock items')" :value="number_format($kpis['low_stock'])" :hint="__('At or below reorder level')" icon="bell-alert" tone="warning" :href="route('alerts.low-stock')" id="kpi-low"/>
    <x-kpi :label="__('Oversold items')" :value="number_format($kpis['oversold'])" :hint="__('Below zero')" icon="exclamation" tone="danger" :href="route('alerts.oversold')" id="kpi-oversold"/>
    <x-kpi :label="__('Transfers in transit')" :value="number_format($kpis['in_transit'])" icon="truck" tone="info" :href="route('transfers.index', ['status' => 'in_transit'])" id="kpi-transit"/>
    <x-kpi :label="__('Open purchases')" :value="number_format($kpis['open_purchases'])" :hint="__('Draft, submitted, partly received')" icon="shopping-cart" tone="violet" :href="route('purchases.index')"/>
    <x-kpi :label="__('Expiring soon')" :value="number_format($kpis['expiring'])" :hint="__(':count already expired', ['count' => $kpis['expired']])" icon="beaker" tone="warning" :href="route('batches.index', ['tab' => 'expiring_soon'])" id="kpi-expiring"/>
    <x-kpi :label="__('Sales today')" :value="money($kpis['sales_today'])" :hint="__(':count receipts', ['count' => $kpis['sales_count_today']])" icon="receipt" tone="primary" :href="route('sales.index')"/>
</div>

<div class="grid lg:grid-cols-3 gap-5">
    <x-card :title="__('Stock movement, last 14 days')" class="lg:col-span-2">
        <x-slot:actions><span class="text-xs text-muted">{{ __('Units in vs units out') }}</span></x-slot:actions>
        <canvas id="movementChart" height="110"></canvas>
    </x-card>
    <x-card :title="__('Sales, last 14 days')">
        <canvas id="salesChart" height="230"></canvas>
    </x-card>
</div>

<div class="grid lg:grid-cols-3 gap-5">
    <x-card :title="__('Low stock')" :padding="false" class="lg:col-span-2">
        <x-slot:actions>
            <a href="{{ route('alerts.low-stock') }}" class="text-sm text-primary font-medium hover:underline">{{ __('View all') }} →</a>
        </x-slot:actions>
        @if($lowStock->isEmpty())
            <x-empty-state :title="__('No low-stock items')" :message="__('Every product is above its reorder level.')" icon="check-circle"/>
        @else
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr><th>{{ __('Product') }}</th><th>{{ __('Store') }}</th><th class="num">{{ __('On hand') }}</th><th class="num">{{ __('Reorder at') }}</th><th class="num">{{ __('Deficit') }}</th></tr></thead>
                <tbody>
                @foreach($lowStock as $level)
                    <tr>
                        <td>
                            <a href="{{ route('products.show', $level->product_id) }}" class="font-medium hover:text-primary">{{ $level->product->name }}@if($level->variant) <span class="text-muted">· {{ $level->variant->name }}</span>@endif</a>
                            <div class="text-xs text-muted">{{ $level->variant?->sku ?? $level->product->sku }}</div>
                        </td>
                        <td class="text-muted">{{ $level->store->name }}</td>
                        <td class="num font-medium {{ $level->on_hand <= 0 ? 'text-rose-600' : '' }}">@qty($level->on_hand)</td>
                        <td class="num text-muted">@qty($level->effectiveReorderLevel())</td>
                        <td class="num"><x-badge :tone="$level->on_hand <= 0 ? 'danger' : 'warning'">{{ qty($level->on_hand - $level->effectiveReorderLevel()) }}</x-badge></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </x-card>

    <x-card :title="__('Expiring batches')" :padding="false">
        <x-slot:actions><a href="{{ route('batches.index', ['tab' => 'expiring_soon']) }}" class="text-sm text-primary font-medium hover:underline">{{ __('View all') }} →</a></x-slot:actions>
        @if($expiring->isEmpty())
            <x-empty-state :title="__('Nothing expiring')" :message="__('No batches expire within the warning window.')" icon="check-circle"/>
        @else
        <ul class="divide-y divide-slate-100">
            @foreach($expiring as $batch)
                <li class="px-5 py-3 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium truncate">{{ $batch->product->name }}</div>
                        <div class="text-xs text-muted">{{ __('Batch :number', ['number' => $batch->batch_number]) }} · {{ $batch->store->code }} · {{ __(':qty on hand', ['qty' => qty($batch->on_hand)]) }}</div>
                    </div>
                    <x-status-badge :status="$batch->status()"/>
                </li>
            @endforeach
        </ul>
        @endif
    </x-card>
</div>

<div class="grid lg:grid-cols-3 gap-5">
    <x-card :title="__('Recent stock activity')" :padding="false" class="lg:col-span-2">
        <x-slot:actions><a href="{{ route('stock-activity.index') }}" class="text-sm text-primary font-medium hover:underline">{{ __('Stock activity') }} →</a></x-slot:actions>
        <ul class="divide-y divide-slate-100">
            @forelse($recent as $m)
                <li class="px-5 py-3 flex items-center gap-3">
                    <span class="h-9 w-9 shrink-0 rounded-full flex items-center justify-center {{ $m->qty > 0 ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600' }}">
                        <x-icon :name="$m->qty > 0 ? 'arrow-down' : 'arrow-up'" class="w-4 h-4"/>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm"><span class="font-medium">{{ $m->user?->name ?? __('System') }}</span> <span class="text-muted">{{ strtolower($m->typeLabel()) }}</span> <span class="font-medium">@qty(abs($m->qty))</span> × {{ $m->product->name }}@if($m->variant) ({{ $m->variant->name }})@endif</div>
                        <div class="text-xs text-muted">{{ $m->store->name }} ·
                            @if($m->referenceUrl())<a href="{{ $m->referenceUrl() }}" class="text-primary hover:underline">{{ $m->reference_number }}</a>@else{{ $m->reference_number }}@endif
                            · {{ __('balance :qty', ['qty' => qty($m->balance_after)]) }}</div>
                    </div>
                    <div class="text-xs text-muted whitespace-nowrap">{{ __(':time ago', ['time' => $m->occurred_at->diffForHumans(null, true)]) }}</div>
                </li>
            @empty
                <li><x-empty-state :title="__('No movements yet')" :message="__('Levels appear after the first adjustment, purchase or sale.')" icon="list"/></li>
            @endforelse
        </ul>
    </x-card>

    <div class="space-y-5">
        <x-card :title="__('In transit')" :padding="false">
            <x-slot:actions><a href="{{ route('transfers.index') }}" class="text-sm text-primary font-medium hover:underline">{{ __('Transfers') }} →</a></x-slot:actions>
            @if($inTransit->isEmpty())
                <div class="px-5 py-6 text-sm text-muted text-center">{{ __('No transfers on the road.') }}</div>
            @else
            <ul class="divide-y divide-slate-100">
                @foreach($inTransit as $t)
                    <li class="px-5 py-3">
                        <a href="{{ route('transfers.show', $t) }}" class="font-medium text-primary hover:underline">{{ $t->number }}</a>
                        <div class="text-xs text-muted">{{ $t->fromStore->code }} → {{ $t->toStore->code }} · {{ __('dispatched :time', ['time' => $t->dispatched_at?->diffForHumans()]) }}</div>
                    </li>
                @endforeach
            </ul>
            @endif
        </x-card>
        @can('purchases.view')
        <x-card :title="__('Payables by supplier')" :padding="false">
            <ul class="divide-y divide-slate-100">
                @forelse($topSuppliers->where('outstanding', '>', 0) as $s)
                    <li class="px-5 py-3 flex items-center justify-between">
                        <a href="{{ route('suppliers.show', $s) }}" class="font-medium hover:text-primary truncate">{{ $s->name }}</a>
                        <span class="text-sm font-semibold tabular-nums">{{ money($s->outstanding) }}</span>
                    </li>
                @empty
                    <li class="px-5 py-6 text-sm text-muted text-center">{{ __('Nothing outstanding.') }}</li>
                @endforelse
            </ul>
        </x-card>
        @endcan
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script>
    const chart = @json($chart);
    new Chart(document.getElementById('movementChart'), {
        type: 'bar',
        data: { labels: chart.labels, datasets: [
            { label: @js(__('Units in')), data: chart.in, backgroundColor: '#0066E0', borderRadius: 4 },
            { label: @js(__('Units out')), data: chart.out, backgroundColor: '#55AFF9', borderRadius: 4 },
        ]},
        options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#F1F5F9' } } } }
    });
    new Chart(document.getElementById('salesChart'), {
        type: 'line',
        data: { labels: chart.labels, datasets: [{ label: @js(__('Sales')), data: chart.sales, borderColor: '#0066E0', backgroundColor: 'rgba(0,102,224,0.08)', fill: true, tension: 0.35, pointRadius: 2 }] },
        options: { responsive: true, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 7 } }, y: { beginAtZero: true, grid: { color: '#F1F5F9' } } } }
    });
    // Live counts every 30 seconds (FR-ALR-05)
    setInterval(async () => {
        try {
            const r = await fetch('{{ route('dashboard.counts') }}', { headers: { 'Accept': 'application/json' } });
            const c = await r.json();
            const set = (id, v) => { const el = document.querySelector('#' + id + ' .text-2xl'); if (el) el.textContent = v.toLocaleString(); };
            set('kpi-low', c.low_stock); set('kpi-oversold', c.oversold); set('kpi-transit', c.in_transit); set('kpi-expiring', c.expiring);
        } catch (e) {}
    }, 30000);
</script>
@endpush
