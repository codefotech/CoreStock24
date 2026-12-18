@extends('layouts.app')
@section('title', __('Stores'))

@section('content')
<x-page-header :title="__('Stores')" :subtitle="__('Locations that hold stock: shops, restaurants and warehouses (M1).')">
    <a href="{{ route('stores.export', request()->query()) }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('stores.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New store') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-64"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search code, name or city…') }}" class="form-input"></div>
            <div class="w-44"><select name="store_type" class="form-select">
                <option value="">{{ __('All types') }}</option>
                @foreach(\App\Models\Store::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('store_type') === $k)>{{ __($v) }}</option>@endforeach
            </select></div>
            <div class="w-40"><select name="status" class="form-select">
                <option value="">{{ __('All statuses') }}</option>
                <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                <option value="inactive" @selected(request('status') === 'inactive')>{{ __('Inactive') }}</option>
            </select></div>
        </x-filter-bar>
    </div>

    @if($stores->isEmpty())
        <x-empty-state :title="__('No stores')" :message="__('Create the first store; it becomes the default store automatically.')" icon="building-office">
            <a href="{{ route('stores.create') }}" class="btn btn-primary">{{ __('New store') }}</a>
        </x-empty-state>
    @else
    @php($currentStoreId = current_store()?->id)
    @php($typeTones = ['retail' => 'primary', 'restaurant' => 'warning', 'warehouse' => 'violet'])
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr>
                <th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th>{{ __('Type') }}</th><th>{{ __('Location') }}</th><th class="num">{{ __('Users') }}</th><th>{{ __('Status') }}</th><th class="w-72"></th>
            </tr></thead>
            <tbody>
            @foreach($stores as $store)
                <tr class="{{ $store->is_active ? '' : 'opacity-60' }}">
                    <td class="font-mono text-xs font-semibold">{{ $store->code }}</td>
                    <td>
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ $store->name }}</span>
                            @if($store->is_default)<x-badge tone="success">{{ __('Default') }}</x-badge>@endif
                            @if($store->id === $currentStoreId)<x-badge tone="info">{{ __('Working here') }}</x-badge>@endif
                        </div>
                        @if($store->phone || $store->email)<div class="text-xs text-muted">{{ implode(' · ', array_filter([$store->phone, $store->email])) }}</div>@endif
                    </td>
                    <td><x-badge :tone="$typeTones[$store->store_type] ?? 'slate'">{{ __(\App\Models\Store::TYPES[$store->store_type] ?? ucfirst($store->store_type)) }}</x-badge></td>
                    <td class="text-sm">
                        {{ $store->city ?: __('—') }}@if($store->country_code && $store->country_code !== 'BD'), {{ $store->country_code }}@endif
                        @if($store->address)<div class="text-xs text-muted truncate max-w-xs">{{ $store->address }}</div>@endif
                    </td>
                    <td class="num"><a href="{{ route('users.index') }}" class="text-primary hover:underline">{{ $store->users_count }}</a></td>
                    <td><x-status-badge :status="$store->is_active ? 'active' : 'inactive'"/></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('stores.edit', $store) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>
                        @if($store->is_active && ! $store->is_default)
                            <x-confirm-button :action="route('stores.default', $store)" :confirm="__('Make “:name” the default store? The current default loses the flag.', ['name' => $store->name])" class="btn btn-sm btn-ghost" :title="__('Set as default')">{{ __('Set default') }}</x-confirm-button>
                        @endif
                        @if(auth()->user()->canAccessStore($store) && $store->is_active && $store->id !== $currentStoreId)
                            <form method="post" action="{{ route('switch-store', $store) }}" class="inline">@csrf
                                <button class="btn btn-sm btn-ghost" title="{{ __('Switch to this store') }}">{{ __('Switch to') }}</button>
                            </form>
                        @endif
                        @if($store->is_active)
                            @unless($store->is_default)
                                <x-confirm-button :action="route('stores.toggle', $store)" :confirm="__('Deactivate “:name”? It keeps its data but accepts no new transactions.', ['name' => $store->name])" class="btn btn-sm btn-ghost text-amber-600">{{ __('Deactivate') }}</x-confirm-button>
                            @endunless
                        @else
                            <x-confirm-button :action="route('stores.toggle', $store)" :confirm="__('Activate “:name”?', ['name' => $store->name])" class="btn btn-sm btn-ghost text-emerald-600">{{ __('Activate') }}</x-confirm-button>
                        @endif
                        @unless($store->is_default)
                            <x-confirm-button :action="route('stores.destroy', $store)" method="DELETE" :confirm="__('Delete “:name”? Stores with stock or document history cannot be deleted.', ['name' => $store->name])" class="btn btn-sm btn-ghost text-rose-600" :title="__('Delete')"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @endunless
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $stores->links() }}
    @endif
</x-card>
@endsection
