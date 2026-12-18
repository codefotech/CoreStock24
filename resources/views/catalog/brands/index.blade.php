@extends('layouts.app')
@section('title', __('Brands'))

@section('content')
<x-page-header :title="__('Brands')" :subtitle="__('Manufacturers and house brands used on products.')">
    <a href="{{ route('brands.export') }}" class="btn btn-secondary"><x-icon name="download" class="w-4 h-4"/> {{ __('Export CSV') }}</a>
    <a href="{{ route('brands.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New brand') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-72"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search brands…') }}" class="form-input"></div>
        </x-filter-bar>
    </div>

    @if($brands->isEmpty())
        <x-empty-state :title="__('No brands yet')" :message="__('Create a brand to group products by manufacturer.')" icon="bookmark">
            <a href="{{ route('brands.create') }}" class="btn btn-primary">{{ __('New brand') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Brand') }}</th><th class="num">{{ __('Products') }}</th><th class="w-32"></th></tr></thead>
            <tbody>
            @foreach($brands as $brand)
                <tr>
                    <td class="flex items-center gap-3">
                        @if($brand->logo_path)
                            <img src="{{ asset('storage/'.$brand->logo_path) }}" alt="" class="h-8 w-8 rounded-lg object-contain bg-slate-50 border border-slate-100">
                        @else
                            <span class="h-8 w-8 rounded-lg bg-primary-50 text-primary flex items-center justify-center text-xs font-bold">{{ strtoupper(substr($brand->name, 0, 2)) }}</span>
                        @endif
                        <span class="font-medium">{{ $brand->name }}</span>
                    </td>
                    <td class="num"><a href="{{ route('products.index', ['brand_id' => $brand->id]) }}" class="text-primary hover:underline">{{ $brand->products_count }}</a></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('brands.edit', $brand) }}" class="btn btn-sm btn-ghost"><x-icon name="pencil" class="w-4 h-4"/></a>
                        @if($brand->products_count === 0)
                            <x-confirm-button :action="route('brands.destroy', $brand)" method="DELETE" :confirm="__('Delete this brand?')" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @else
                            <button type="button" class="btn btn-sm btn-ghost text-rose-600" @click="$dispatch('open-modal', 'delete-brand-{{ $brand->id }}')"><x-icon name="trash" class="w-4 h-4"/></button>
                            <x-modal name="delete-brand-{{ $brand->id }}" :title="__('Delete “:name”', ['name' => $brand->name])">
                                <form method="post" action="{{ route('brands.destroy', $brand) }}" class="space-y-4">
                                    @csrf @method('DELETE')
                                    <p class="text-sm text-muted">{{ __('This brand has :count products. Choose where to move them first.', ['count' => $brand->products_count]) }}</p>
                                    <x-select name="move_to" :label="__('Move products to')" :options="\App\Models\Brand::where('id', '!=', $brand->id)->orderBy('name')->pluck('name', 'id')->all()" :placeholder="__('— No brand —')"/>
                                    <div class="flex justify-end gap-2">
                                        <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'delete-brand-{{ $brand->id }}')">{{ __('Cancel') }}</button>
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
    {{ $brands->links() }}
    @endif
</x-card>
@endsection
