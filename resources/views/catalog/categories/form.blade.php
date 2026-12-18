@extends('layouts.app')
@section('title', $category->exists ? __('Edit category') : __('New category'))

@section('content')
<x-page-header :title="$category->exists ? __('Edit category') : __('New category')" :back="route('categories.index')"/>

<form method="post" action="{{ $category->exists ? route('categories.update', $category) : route('categories.store') }}" class="max-w-xl">
    @csrf
    @if($category->exists) @method('PUT') @endif
    <x-card>
        <div class="space-y-4">
            <x-input name="name" :label="__('Category name')" :value="$category->name" required :help="__('The URL slug is generated from the name.')"/>
            <x-select name="parent_id" :label="__('Parent category')" :options="$parents" :value="$category->parent_id" :placeholder="__('— Top level —')"/>
            <x-select name="tax_rule_id" :label="__('Default tax rule')" :options="$taxRules" :value="$category->tax_rule_id" :placeholder="__('— None —')" :help="__('Inherited by products in this category that have no rule of their own.')"/>
            <x-input name="sort_order" :label="__('Sort order')" type="number" min="0" :value="$category->sort_order ?? 0" :help="__('Lower numbers come first among siblings. You can also reorder with the arrows on the list.')"/>
            @if($category->exists && $category->is_system)
                <p class="text-xs text-muted">{{ __('This is the system category: it can be renamed but not deleted.') }}</p>
            @endif
        </div>
        <div class="mt-6 flex items-center gap-2">
            <button type="submit" class="btn btn-primary">{{ $category->exists ? __('Save changes') : __('Create category') }}</button>
            <a href="{{ route('categories.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        </div>
    </x-card>
</form>
@endsection
