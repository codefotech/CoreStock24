@extends('layouts.app')
@section('title', __('Start a stock take'))

@section('content')
<x-page-header :title="__('Start a stock take')" :subtitle="__('Every product with a stock level at the store is added to the count sheet and its expected quantity is frozen now (FR-STK-02).')" :back="route('stock-takes.index')"/>

<form method="post" action="{{ route('stock-takes.store') }}" class="max-w-3xl" x-data="{ scope: @js(old('scope_type', $take->scope_type)) }">
    @csrf
    <x-card>
        <div class="grid md:grid-cols-2 gap-4">
            <x-select name="store_id" :label="__('Store')" :options="$stores" :value="$take->store_id" required :placeholder="__('— Choose store —')" :help="__('One store per take.')"/>
            <x-input name="take_date" type="date" :label="__('Count date')" :value="$take->take_date?->toDateString()" required/>
            <x-input name="name" :label="__('Name')" :value="$take->name" :placeholder="__('e.g. November full count, Beverages aisle')" class="md:col-span-2"/>
            <div>
                <label for="scope_type" class="block text-sm font-medium text-ink mb-1">{{ __('Scope') }}</label>
                <select id="scope_type" name="scope_type" x-model="scope" class="form-select">
                    @foreach($scopes as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                </select>
                <p class="text-xs text-muted mt-1">{{ __('Partial (cycle) counts by category or shelf location (FR-STK-08).') }}</p>
                @error('scope_type')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div x-show="scope === 'category'" x-cloak>
                <x-select name="scope_category_id" :label="__('Category')" :options="$categories" :value="$take->scope_category_id" :placeholder="__('— Choose category —')"/>
            </div>
            <div x-show="scope === 'location'" x-cloak>
                <x-input name="scope_location" :label="__('Shelf location contains')" :value="$take->scope_location" :placeholder="__('e.g. A3 or A3 / R2')" :help="__('Matches the main shelf location label at this store.')"/>
            </div>
            <x-select name="uncounted_policy" :label="__('Uncounted lines on post')" :options="$policies" :value="$take->uncounted_policy" required :help="__('FR-STK-03. Default comes from Settings.')"/>
            <x-textarea name="notes" :label="__('Notes')" :value="$take->notes" rows="2" class="md:col-span-2"/>
        </div>
        <div class="mt-6 flex items-center gap-2">
            <button type="submit" class="btn btn-primary"><x-icon name="clipboard-check" class="w-4 h-4"/> {{ __('Start count') }}</button>
            <a href="{{ route('stock-takes.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
            <span class="text-xs text-muted ml-auto">{{ __('Only one open draft per store and scope is allowed (FR-STK-01).') }}</span>
        </div>
    </x-card>
</form>
@endsection
