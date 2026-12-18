@extends('layouts.app')
@section('title', __('Purchase returns'))

@section('content')
<x-page-header :title="__('Purchase returns')" :subtitle="__('Goods sent back to suppliers against received purchases.')">
    <a href="{{ route('purchase-returns.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('purchases.index', ['status' => 'received']) }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New return') }}</a>
</x-page-header>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <x-kpi :label="__('Returns')" :value="number_format($kpi['count'])" :hint="__('Matching the current filter')" icon="arrow-uturn-left"/>
    <x-kpi :label="__('Posted value')" :value="money($kpi['posted_total'])" :hint="__('Credit taken from supplier balances')" icon="banknotes" tone="violet"/>
    <x-kpi :label="__('Drafts')" :value="number_format($kpi['drafts'])" :hint="__('Not yet posted')" icon="document-text" :tone="$kpi['drafts'] > 0 ? 'warning' : 'slate'"/>
</div>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-48"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Return number…') }}" class="form-input"></div>
            <div class="w-40">
                <select name="status" class="form-select">
                    <option value="">{{ __('All statuses') }}</option>
                    <option value="draft" @selected(request('status') === 'draft')>{{ __('Draft') }}</option>
                    <option value="posted" @selected(request('status') === 'posted')>{{ __('Posted') }}</option>
                </select>
            </div>
            <div class="w-52">
                <select name="supplier_id" class="form-select">
                    <option value="">{{ __('All suppliers') }}</option>
                    @foreach($suppliers as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('supplier_id') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div><label class="block text-xs text-muted mb-1">{{ __('From') }}</label><input type="date" name="from" value="{{ request('from') }}" class="form-input"></div>
            <div><label class="block text-xs text-muted mb-1">{{ __('To') }}</label><input type="date" name="to" value="{{ request('to') }}" class="form-input"></div>
        </x-filter-bar>
    </div>

    @if($returns->isEmpty())
        <x-empty-state :title="__('No purchase returns')" :message="__('Open a received purchase and choose “Create return” to send goods back.')" icon="arrow-uturn-left">
            <a href="{{ route('purchases.index', ['status' => 'received']) }}" class="btn btn-primary">{{ __('Received purchases') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Number') }}</th><th>{{ __('Purchase') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Store') }}</th><th>{{ __('Date') }}</th><th class="num">{{ __('Total') }}</th><th>{{ __('Status') }}</th><th class="w-20"></th></tr></thead>
            <tbody>
            @foreach($returns as $return)
                <tr>
                    <td><a href="{{ route('purchase-returns.show', $return) }}" class="font-mono text-xs text-primary hover:underline">{{ $return->number }}</a></td>
                    <td><a href="{{ route('purchases.show', $return->purchase_id) }}" class="font-mono text-xs text-primary hover:underline">{{ $return->purchase?->number }}</a></td>
                    <td><a href="{{ route('suppliers.show', $return->supplier_id) }}" class="font-medium hover:text-primary">{{ $return->supplier?->name }}</a></td>
                    <td>{{ $return->store?->name }}</td>
                    <td class="whitespace-nowrap">{{ $return->return_date?->translatedFormat(\App\Services\Localization::datePattern()) }}</td>
                    <td class="num font-medium">@money($return->total)</td>
                    <td><x-status-badge :status="$return->status"/></td>
                    <td class="text-right"><a href="{{ route('purchase-returns.show', $return) }}" class="btn btn-sm btn-ghost"><x-icon name="eye" class="w-4 h-4"/></a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $returns->links() }}
    @endif
</x-card>
@endsection
