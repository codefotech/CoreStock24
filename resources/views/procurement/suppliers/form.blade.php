@extends('layouts.app')
@section('title', $supplier->exists ? __('Edit supplier') : __('New supplier'))

@section('content')
<x-page-header :title="$supplier->exists ? __('Edit :name', ['name' => $supplier->name]) : __('New supplier')" :back="$supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index')"/>

<form method="post" action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="max-w-4xl space-y-5">
    @csrf
    @if($supplier->exists) @method('PUT') @endif

    <x-card :title="__('Profile')">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-input name="name" :label="__('Supplier name')" :value="$supplier->name" required class="md:col-span-2"/>
            <div>
                <label class="block text-sm font-medium text-ink mb-1">{{ __('Code') }}</label>
                <input type="text" class="form-input" value="{{ $supplier->code ?? __('Assigned automatically on save') }}" readonly>
                @unless($supplier->exists)<p class="text-xs text-muted mt-1">{{ __('Format: :format', ['format' => setting('numbering_supplier')]) }}</p>@endunless
            </div>
            <x-input name="business_name" :label="__('Business name')" :value="$supplier->business_name"/>
            <x-input name="contact_person" :label="__('Contact person')" :value="$supplier->contact_person"/>
            <x-input name="phone" :label="__('Phone')" :value="$supplier->phone"/>
            <x-input name="email" :label="__('Email')" type="email" :value="$supplier->email"/>
            <div class="flex items-end">
                <x-checkbox name="is_active" :label="__('Active')" :help="__('Inactive suppliers are hidden from new purchases.')" :checked="$supplier->is_active ?? true"/>
            </div>
        </div>
    </x-card>

    <x-card :title="__('Primary address')">
        <p class="text-xs text-muted mb-3">{{ __('Used on purchase orders and statements.') }}</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-input name="address_line1" :label="__('Address line 1')" :value="$supplier->address_line1" class="md:col-span-2"/>
            <x-input name="address_line2" :label="__('Address line 2')" :value="$supplier->address_line2" class="md:col-span-2"/>
            <x-input name="city" :label="__('City')" :value="$supplier->city"/>
            <x-input name="state" :label="__('State / district')" :value="$supplier->state"/>
            <x-input name="postal_code" :label="__('Postal code')" :value="$supplier->postal_code"/>
            <x-input name="country_code" :label="__('Country (ISO code)')" :value="$supplier->country_code ?? 'BD'" required maxlength="2" :help="__('Two-letter code, e.g. BD.')"/>
        </div>
    </x-card>

    <x-card :title="__('Tax')">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-input name="gstin" :label="__('GSTIN / VAT no.')" :value="$supplier->gstin"/>
            <x-input name="pan" :label="__('PAN / TIN')" :value="$supplier->pan"/>
            <x-input name="tax_registration_number" :label="__('Tax registration number')" :value="$supplier->tax_registration_number"/>
        </div>
    </x-card>

    <x-card :title="__('Commercial')">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-input name="default_currency_code" :label="__('Default currency')" :value="$supplier->default_currency_code ?? config('corestock.base_currency')" required maxlength="3"/>
            <x-input name="payment_terms_days" :label="__('Payment terms (net days)')" type="number" min="0" :value="$supplier->payment_terms_days ?? 0" required :help="__('Purchase due date = purchase date + these days (BR-DOC-05).')"/>
            <x-textarea name="notes" :label="__('Notes')" :value="$supplier->notes" class="md:col-span-2"/>
        </div>
    </x-card>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary">{{ $supplier->exists ? __('Save changes') : __('Create supplier') }}</button>
        <a href="{{ $supplier->exists ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection
