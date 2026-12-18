@extends('layouts.app')
@section('title', __('Currencies'))

@section('content')
<x-page-header :title="__('Currencies')" :subtitle="__('Amounts are stored in the base currency (:code). Other currencies are display conversions using the rates below.', ['code' => $base->code])">
    <button type="button" class="btn btn-primary" @click="$dispatch('open-modal', 'currency-new')"><x-icon name="plus" class="w-4 h-4"/> {{ __('Add currency') }}</button>
</x-page-header>

<x-card :padding="false">
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr>
                <th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Symbol') }}</th><th class="num">{{ __('Decimals') }}</th>
                <th class="num">{{ __('Rate per 1 :code', ['code' => $base->code]) }}</th><th>{{ __('Rate updated') }}</th><th>{{ __('Status') }}</th><th class="w-56"></th>
            </tr></thead>
            <tbody>
            @foreach($currencies as $c)
                <tr>
                    <td class="font-semibold">{{ $c->code }} @if($c->is_base)<x-badge tone="primary">{{ __('Base') }}</x-badge>@endif</td>
                    <td>{{ $c->name }}</td>
                    <td>{{ $c->symbol_position === 'after' ? '1.00 '.$c->symbol : $c->symbol.' 1.00' }}</td>
                    <td class="num">{{ $c->decimals }}</td>
                    <td class="num tabular-nums">{{ rtrim(rtrim(number_format((float) $c->exchange_rate, 6, '.', ','), '0'), '.') }}</td>
                    <td class="text-muted text-sm">{{ $c->rate_updated_at ? fmt_date($c->rate_updated_at) : '—' }}</td>
                    <td>@if($c->is_active)<x-badge tone="success">{{ __('Active') }}</x-badge>@else<x-badge tone="slate">{{ __('Inactive') }}</x-badge>@endif</td>
                    <td class="text-right whitespace-nowrap">
                        <button type="button" class="btn btn-ghost btn-sm" @click="$dispatch('open-modal', 'currency-{{ $c->code }}')"><x-icon name="pencil" class="w-4 h-4"/> {{ __('Edit') }}</button>
                        @unless($c->is_base)
                            @if($c->is_active)
                                <x-confirm-button :action="route('currencies.base', $c)" class="btn btn-ghost btn-sm" :confirm="__('Make :code the base currency? Existing amounts are not converted. Only do this on a fresh company.', ['code' => $c->code])">{{ __('Make base') }}</x-confirm-button>
                            @endif
                            <x-confirm-button :action="route('currencies.destroy', $c)" method="DELETE" class="btn btn-ghost btn-sm text-rose-600" :confirm="__('Delete :code?', ['code' => $c->code])"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @endunless
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</x-card>

<p class="text-xs text-muted">{{ __('Rates are entered by hand: how many units of the currency one :code buys. Users pick the currency they see in the top bar; purchases can be recorded in a supplier currency with their own rate.', ['code' => $base->code]) }}</p>

{{-- Add / edit modals share one form partial --}}
<x-modal name="currency-new" :title="__('Add currency')">
    <form method="post" action="{{ route('currencies.store') }}" class="space-y-3">@csrf
        @include('admin.currencies._fields', ['c' => null])
        <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'currency-new')">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Add currency') }}</button></div>
    </form>
</x-modal>
@foreach($currencies as $c)
<x-modal name="currency-{{ $c->code }}" :title="__('Edit :code', ['code' => $c->code])">
    <form method="post" action="{{ route('currencies.update', $c) }}" class="space-y-3">@csrf @method('PUT')
        @include('admin.currencies._fields', ['c' => $c])
        <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'currency-{{ $c->code }}')">{{ __('Cancel') }}</button><button class="btn btn-primary">{{ __('Save changes') }}</button></div>
    </form>
</x-modal>
@endforeach
@endsection
