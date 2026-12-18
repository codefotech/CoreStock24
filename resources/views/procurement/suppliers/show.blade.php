@extends('layouts.app')
@section('title', $supplier->name)

@section('content')
<x-page-header :title="$supplier->name" :subtitle="$supplier->code.($supplier->business_name ? ' · '.$supplier->business_name : '')" :back="route('suppliers.index')">
    <x-status-badge :status="$supplier->is_active ? 'active' : 'inactive'"/>
    <a href="{{ route('suppliers.statement', $supplier) }}" class="btn btn-secondary"><x-icon name="document-text" class="w-4 h-4"/> {{ __('Statement') }}</a>
    @can('purchases.create')
        @if($supplier->is_active)<a href="{{ route('purchases.create', ['supplier_id' => $supplier->id]) }}" class="btn btn-secondary"><x-icon name="shopping-cart" class="w-4 h-4"/> {{ __('New purchase') }}</a>@endif
    @endcan
    @can('supplier_payments.create')
        <a href="{{ route('supplier-payments.create', ['supplier_id' => $supplier->id]) }}" class="btn btn-secondary"><x-icon name="banknotes" class="w-4 h-4"/> {{ __('Record payment') }}</a>
    @endcan
    @can('suppliers.update')<a href="{{ route('suppliers.edit', $supplier) }}" class="btn btn-primary"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Edit') }}</a>@endcan
    @can('suppliers.delete')
        <x-confirm-button :action="route('suppliers.destroy', $supplier)" method="DELETE" :confirm="__('Delete this supplier? If it has purchases it will be deactivated instead.')" class="btn btn-danger"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
    @endcan
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-kpi :label="__('Outstanding')" :value="money($overview['outstanding'])" :hint="$overview['outstanding'] < 0 ? __('Supplier credit in your favour') : trans_choice(':count open purchase|:count open purchases', $overview['open_purchases'], ['count' => $overview['open_purchases']])" icon="banknotes" :tone="$overview['outstanding'] > 0 ? 'warning' : 'success'"/>
    <x-kpi :label="__('Lifetime spend')" :value="money($overview['lifetime_spend'])" :hint="__('Received purchases net of returns')" icon="shopping-cart"/>
    <x-kpi :label="__('Last order')" :value="$overview['last_order'] ? \Carbon\Carbon::parse($overview['last_order'])->translatedFormat(\App\Services\Localization::datePattern()) : '—'" :hint="__('Most recent purchase date')" icon="calendar" tone="info"/>
    <x-kpi :label="__('Overdue')" :value="money($overview['overdue'])" :hint="__('Balance past its due date')" icon="clock" :tone="$overview['overdue'] > 0 ? 'danger' : 'slate'"/>
</div>

<div x-data="{ tab: '{{ in_array(request('tab'), ['overview', 'purchases', 'returns', 'statement', 'payments']) ? request('tab') : 'overview' }}' }">
    <div class="flex gap-1 border-b border-slate-200 overflow-x-auto">
        @foreach(['overview' => __('Overview'), 'purchases' => __('Purchases (:count)', ['count' => $purchases->count()]), 'returns' => __('Returns (:count)', ['count' => $returns->count()]), 'statement' => __('Statement'), 'payments' => __('Payments (:count)', ['count' => $payments->count()])] as $key => $label)
            <button type="button" @click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink'"
                    class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px whitespace-nowrap">{{ $label }}</button>
        @endforeach
    </div>

    {{-- Overview --}}
    <div x-show="tab === 'overview'" class="mt-5 grid grid-cols-1 lg:grid-cols-3 gap-5">
        <x-card :title="__('Contact')" class="lg:col-span-1">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Contact person') }}</dt><dd class="font-medium text-right">{{ $supplier->contact_person ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Phone') }}</dt><dd class="font-medium text-right">{{ $supplier->phone ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Email') }}</dt><dd class="font-medium text-right">@if($supplier->email)<a href="mailto:{{ $supplier->email }}" class="text-primary hover:underline">{{ $supplier->email }}</a>@else — @endif</dd></div>
                <div class="pt-2 border-t border-slate-100">
                    <dt class="text-muted mb-1">{{ __('Address') }}</dt>
                    <dd class="font-medium">
                        @php($addr = array_filter([$supplier->address_line1, $supplier->address_line2, trim(($supplier->city ?? '').' '.($supplier->postal_code ?? '')), $supplier->state, $supplier->country_code]))
                        {{ $addr ? implode(', ', $addr) : '—' }}
                    </dd>
                </div>
            </dl>
        </x-card>
        <x-card :title="__('Commercial')" class="lg:col-span-1">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Payment terms') }}</dt><dd class="font-medium">{{ $supplier->payment_terms_days > 0 ? __('Net :days days', ['days' => $supplier->payment_terms_days]) : __('Due on receipt') }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Default currency') }}</dt><dd class="font-medium">{{ $supplier->default_currency_code }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Supplier since') }}</dt><dd class="font-medium">{{ $supplier->created_at?->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Lifetime spend') }}</dt><dd class="font-medium">@money($overview['lifetime_spend'])</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Outstanding') }}</dt><dd class="font-semibold {{ $overview['outstanding'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">@money($overview['outstanding'])</dd></div>
            </dl>
        </x-card>
        <x-card :title="__('Tax')" class="lg:col-span-1">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('GSTIN / VAT') }}</dt><dd class="font-medium">{{ $supplier->gstin ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('PAN / TIN') }}</dt><dd class="font-medium">{{ $supplier->pan ?: '—' }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-muted">{{ __('Tax registration') }}</dt><dd class="font-medium">{{ $supplier->tax_registration_number ?: '—' }}</dd></div>
            </dl>
            @if($supplier->notes)
                <div class="mt-4 pt-3 border-t border-slate-100 text-sm"><div class="text-muted mb-1">{{ __('Notes') }}</div><p class="whitespace-pre-line">{{ $supplier->notes }}</p></div>
            @endif
        </x-card>
    </div>

    {{-- Purchases --}}
    <div x-show="tab === 'purchases'" x-cloak class="mt-5">
        <x-card :padding="false">
            @if($purchases->isEmpty())
                <x-empty-state :title="__('No purchases yet')" icon="shopping-cart"/>
            @else
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Store') }}</th><th>{{ __('Date') }}</th><th>{{ __('Due') }}</th><th class="num">{{ __('Total') }}</th><th class="num">{{ __('Paid') }}</th><th class="num">{{ __('Balance') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                    @foreach($purchases as $p)
                        <tr>
                            <td><a href="{{ route('purchases.show', $p) }}" class="font-mono text-xs text-primary hover:underline">{{ $p->number }}</a></td>
                            <td>{{ $p->store?->name }}</td>
                            <td class="whitespace-nowrap">{{ $p->purchase_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                            <td class="whitespace-nowrap">{{ $p->due_date?->translatedFormat(\App\Services\Localization::datePattern()) ?? '—' }} @if($p->isOverdue())<x-status-badge status="overdue" class="ml-1"/>@endif</td>
                            <td class="num">@money($p->total)</td>
                            <td class="num">@money($p->paid)</td>
                            <td class="num font-medium">@money($p->balance)</td>
                            <td><x-status-badge :status="$p->status"/></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </x-card>
    </div>

    {{-- Returns --}}
    <div x-show="tab === 'returns'" x-cloak class="mt-5">
        <x-card :padding="false">
            @if($returns->isEmpty())
                <x-empty-state :title="__('No returns')" icon="arrow-uturn-left"/>
            @else
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Purchase') }}</th><th>{{ __('Store') }}</th><th>{{ __('Date') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                    @foreach($returns as $r)
                        <tr>
                            <td><a href="{{ route('purchase-returns.show', $r) }}" class="font-mono text-xs text-primary hover:underline">{{ $r->number }}</a></td>
                            <td><a href="{{ route('purchases.show', $r->purchase_id) }}" class="font-mono text-xs text-primary hover:underline">{{ $r->purchase?->number }}</a></td>
                            <td>{{ $r->store?->name }}</td>
                            <td class="whitespace-nowrap">{{ $r->return_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                            <td class="num">@money($r->total)</td>
                            <td><x-status-badge :status="$r->status"/></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </x-card>
    </div>

    {{-- Statement --}}
    <div x-show="tab === 'statement'" x-cloak class="mt-5">
        <x-card :padding="false">
            <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-end gap-3">
                <form method="get" action="{{ route('suppliers.show', $supplier) }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="tab" value="statement">
                    <div><label class="block text-xs font-medium text-muted mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-input"></div>
                    <div><label class="block text-xs font-medium text-muted mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-input"></div>
                    <button type="submit" class="btn btn-secondary"><x-icon name="filter" class="w-4 h-4"/> {{ __('Show') }}</button>
                </form>
                <div class="ml-auto flex items-center gap-2">
                    <a href="{{ route('suppliers.statement', [$supplier, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn btn-secondary"><x-icon name="printer" class="w-4 h-4"/> {{ __('Printable') }}</a>
                    <a href="{{ route('suppliers.statement', [$supplier, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'export' => 1]) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('CSV') }}</a>
                </div>
            </div>
            @include('procurement.suppliers._statement-table')
        </x-card>
    </div>

    {{-- Payments --}}
    <div x-show="tab === 'payments'" x-cloak class="mt-5">
        <x-card :padding="false">
            @if($payments->isEmpty())
                <x-empty-state :title="__('No payments recorded')" icon="banknotes"/>
            @else
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Date') }}</th><th>{{ __('Store') }}</th><th>{{ __('Method') }}</th><th>{{ __('Reference') }}</th><th class="num">{{ __('Amount') }}</th><th class="num">{{ __('Unallocated') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                    @foreach($payments as $pay)
                        <tr class="{{ $pay->isVoided() ? 'opacity-60' : '' }}">
                            <td><a href="{{ route('supplier-payments.show', $pay) }}" class="font-mono text-xs text-primary hover:underline">{{ $pay->number }}</a></td>
                            <td class="whitespace-nowrap">{{ $pay->payment_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                            <td>{{ $pay->store?->name }}</td>
                            <td>{{ __(\App\Models\SupplierPayment::METHODS[$pay->method] ?? $pay->method) }}</td>
                            <td class="text-muted">{{ $pay->reference ?: '—' }}</td>
                            <td class="num">@money($pay->amount)</td>
                            <td class="num">{{ (float) $pay->unallocated > 0 ? money($pay->unallocated) : '—' }}</td>
                            <td>@if($pay->isVoided())<x-status-badge status="voided"/>@else<x-badge tone="success" dot>{{ __('Recorded') }}</x-badge>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </x-card>
    </div>
</div>
@endsection
