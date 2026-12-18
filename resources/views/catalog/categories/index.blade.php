@extends('layouts.app')
@section('title', __('Categories'))

@section('content')
<x-page-header :title="__('Categories')" :subtitle="__('Tree of product groups. Each can carry a default tax rule inherited by its products (FR-CAT-01).')">
    <a href="{{ route('categories.export') }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('categories.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New category') }}</a>
</x-page-header>

<x-card :padding="false">
    @if(empty($tree))
        <x-empty-state :title="__('No categories yet')" :message="__('Create a category to group products.')" icon="tag">
            <a href="{{ route('categories.create') }}" class="btn btn-primary">{{ __('New category') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th class="w-20">{{ __('Order') }}</th><th>{{ __('Category') }}</th><th>{{ __('Slug') }}</th><th>{{ __('Tax rule') }}</th><th class="num">{{ __('Products') }}</th><th class="w-32"></th></tr></thead>
            <tbody>
            @foreach($tree as $node)
                @php
                    $group = $siblings[$node->parent_id ?? 0] ?? [];
                    $pos = array_search($node->id, $group, true);
                    $up = $pos > 0 ? array_merge(array_slice($group, 0, $pos - 1), [$group[$pos], $group[$pos - 1]], array_slice($group, $pos + 1)) : null;
                    $down = $pos !== false && $pos < count($group) - 1 ? array_merge(array_slice($group, 0, $pos), [$group[$pos + 1], $group[$pos]], array_slice($group, $pos + 2)) : null;
                    $count = (int) ($counts[$node->id] ?? 0);
                @endphp
                <tr>
                    <td class="whitespace-nowrap">
                        <form method="post" action="{{ route('categories.reorder') }}" class="inline">@csrf
                            @foreach($up ?? [] as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                            <button type="submit" class="btn btn-sm btn-ghost" title="{{ __('Move up') }}" @if(! $up) disabled @endif><x-icon name="arrow-up" class="w-4 h-4"/></button>
                        </form>
                        <form method="post" action="{{ route('categories.reorder') }}" class="inline">@csrf
                            @foreach($down ?? [] as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                            <button type="submit" class="btn btn-sm btn-ghost" title="{{ __('Move down') }}" @if(! $down) disabled @endif><x-icon name="arrow-down" class="w-4 h-4"/></button>
                        </form>
                    </td>
                    <td>
                        <div class="flex items-center gap-2" style="padding-left: {{ $node->depth * 1.5 }}rem">
                            @if($node->depth > 0)<span class="text-slate-300">└</span>@endif
                            <span class="font-medium">{{ $node->name }}</span>
                            @if($node->is_system)<x-badge tone="slate">{{ __('System') }}</x-badge>@endif
                        </div>
                    </td>
                    <td class="text-muted font-mono text-xs">{{ $node->slug }}</td>
                    <td class="text-muted">{{ $node->tax_rule_id ? ($taxRules[$node->tax_rule_id] ?? __('—')) : __('—') }}</td>
                    <td class="num"><a href="{{ route('products.index', ['category_id' => $node->id]) }}" class="text-primary hover:underline">{{ $count }}</a></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('categories.edit', $node) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>
                        @if($node->is_system)
                            <button type="button" class="btn btn-sm btn-ghost opacity-40 cursor-not-allowed" disabled title="{{ __('System category cannot be deleted') }}"><x-icon name="trash" class="w-4 h-4"/></button>
                        @elseif($count === 0)
                            <x-confirm-button :action="route('categories.destroy', $node)" method="DELETE" :confirm="__('Delete this category? Sub-categories move up one level.')" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @else
                            <button type="button" class="btn btn-sm btn-ghost text-rose-600" @click="$dispatch('open-modal', 'delete-category-{{ $node->id }}')"><x-icon name="trash" class="w-4 h-4"/></button>
                            <x-modal name="delete-category-{{ $node->id }}" :title="__('Delete “:name”', ['name' => $node->name])">
                                <form method="post" action="{{ route('categories.destroy', $node) }}" class="space-y-4">
                                    @csrf @method('DELETE')
                                    <p class="text-sm text-muted">{{ __('This category has :count products. Choose where to move them first (FR-CAT-02). Sub-categories move up one level.', ['count' => $count]) }}</p>
                                    <div>
                                        <label class="block text-sm font-medium mb-1">{{ __('Move products to') }}</label>
                                        <select name="move_to" class="form-select">
                                            <option value="">{{ __('— No category —') }}</option>
                                            @foreach($tree as $other)
                                                @if($other->id !== $node->id)<option value="{{ $other->id }}">{{ str_repeat('— ', $other->depth) }}{{ $other->name }}</option>@endif
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'delete-category-{{ $node->id }}')">{{ __('Cancel') }}</button>
                                        <button type="submit" class="btn btn-danger">{{ __('Move products and delete') }}</button>
                                    </div>
                                </form>
                            </x-modal>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</x-card>
@endsection
