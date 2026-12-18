@extends('layouts.app')
@section('title', $store->exists ? __('Edit store') : __('New store'))

@section('content')
<x-page-header :title="$store->exists ? __('Edit store: :name', ['name' => $store->name]) : __('New store')" :back="route('stores.index')"
               :subtitle="$store->exists ? __('The store type is fixed at creation (M1).') : __('Code and type cannot be changed later, choose them carefully.')"/>

<form method="post" action="{{ $store->exists ? route('stores.update', $store) : route('stores.store') }}" class="max-w-3xl space-y-5">
    @csrf
    @if($store->exists) @method('PUT') @endif

    <x-card :title="__('Identity')">
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label for="store_type" class="block text-sm font-medium text-ink mb-1">{{ __('Store type') }} <span class="text-rose-500">*</span></label>
                @if($store->exists)
                    <input type="text" class="form-input" value="{{ __(\App\Models\Store::TYPES[$store->store_type] ?? $store->store_type) }}" readonly>
                    <p class="text-xs text-muted mt-1">{{ __('Fixed at creation.') }}</p>
                @else
                    <select id="store_type" name="store_type" class="form-select {{ $errors->has('store_type') ? 'is-invalid' : '' }}" required>
                        @foreach(\App\Models\Store::TYPES as $k => $v)<option value="{{ $k }}" @selected(old('store_type', 'retail') === $k)>{{ __($v) }}</option>@endforeach
                    </select>
                    @error('store_type')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                @endif
            </div>
            <x-input name="code" :label="__('Code')" :value="$store->code" required :placeholder="__('MAIN')" :help="__('Unique, max 20 characters, upper-case. Used in document numbers as {store}.')" style="text-transform: uppercase" maxlength="20"/>
            <x-input name="name" :label="__('Name')" :value="$store->name" required :placeholder="__('Main Store')"/>
        </div>
    </x-card>

    <x-card :title="__('Contact and address')">
        <div class="grid gap-4 md:grid-cols-2">
            <x-input name="phone" :label="__('Phone')" :value="$store->phone"/>
            <x-input name="email" :label="__('Email')" type="email" :value="$store->email"/>
            <x-textarea name="address" :label="__('Address')" :value="$store->address" rows="2" class="md:col-span-2" :help="__('Printed on documents and used in reports.')"/>
            <x-input name="city" :label="__('City')" :value="$store->city"/>
            <x-input name="country_code" :label="__('Country code')" :value="$store->country_code ?? 'BD'" required :help="__('Two letters (ISO 3166-1), e.g. BD.')" style="text-transform: uppercase" maxlength="2"/>
        </div>
    </x-card>

    <x-card :title="__('Policies')">
        <div class="grid gap-4 md:grid-cols-2">
            <x-input name="discount_threshold_percent" :label="__('Discount approval threshold (%)')" type="number" step="0.01" min="0" :value="$store->discount_threshold_percent ?? 0" :help="__('Discounts above this percentage need a separate permission.')"/>
            <div class="space-y-3 md:pt-6">
                <x-checkbox name="enforce_shifts" :label="__('Enforce shifts')" :checked="$store->enforce_shifts" :help="__('Cashiers must open a shift before selling at this store.')"/>
                <x-checkbox name="tax_inclusive_pricing" :label="__('Tax-inclusive pricing')" :checked="$store->tax_inclusive_pricing" :help="__('Prices entered for this store include tax.')"/>
            </div>
        </div>
    </x-card>

    <x-card :title="__('Status')">
        <div class="space-y-3">
            <x-checkbox name="is_active" :label="__('Active')" :checked="$store->exists ? $store->is_active : true" :help="__('Inactive stores keep their data but accept no new transactions.')"/>
            @if($store->is_default)
                <input type="hidden" name="is_default" value="1">
                <div class="flex items-center gap-2 text-sm"><x-badge tone="success">{{ __('Default store') }}</x-badge><span class="text-muted">{{ __('To change the default, open another store and tick “Default store”, or use “Set default” in the list.') }}</span></div>
            @else
                <x-checkbox name="is_default" :label="__('Default store')" :checked="false" :help="__('Only one store is the default: pricing fallback and new users’ starting store. Ticking this clears the flag on the current default (FR-STR-04).')"/>
            @endif
        </div>
    </x-card>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary">{{ $store->exists ? __('Save changes') : __('Create store') }}</button>
        <a href="{{ route('stores.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection
