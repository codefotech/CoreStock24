@extends('layouts.app')
@section('title', __('Import products'))

@section('content')
<x-page-header :title="__('Import products')" :subtitle="__('Upload a CSV, review every row, then confirm. Nothing is written until you confirm (FR-PRD-10).')" :back="route('products.index')"/>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
    <x-card :title="__('1. Upload CSV')">
        <form method="post" action="{{ route('products.import') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium mb-1">{{ __('CSV file') }} <span class="text-muted font-normal">{{ __('(≤ 5 MB, UTF-8)') }}</span></label>
                <input type="file" name="file" accept=".csv,text/csv" required class="block text-sm text-muted file:mr-3 file:btn file:btn-secondary file:btn-sm">
                @error('file')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary"><x-icon name="upload" class="w-4 h-4"/> {{ __('Upload and check') }}</button>
        </form>
        <div class="mt-5 pt-5 border-t border-slate-100 text-sm text-muted space-y-2">
            <p class="font-medium text-ink">{{ __('Header row (column order does not matter):') }}</p>
            <code class="block text-xs bg-surface rounded-lg p-2 break-all">{{ implode(',', $columns) }}</code>
            <ul class="list-disc pl-5 space-y-1 text-xs">
                <li>{!! __('<b>name</b> is required; blank <b>sku</b> is generated from the SKU format.') !!}</li>
                <li>{!! __('<b>category</b> and <b>brand</b> must match existing names exactly; <b>unit</b> is a unit code (pc, kg …) or name, default pc.') !!}</li>
                <li>{!! __('Prices and reorder values are numbers; <b>track_stock</b> is yes/no (default yes).') !!}</li>
                <li>{{ __('Imported products are created as Simple products; add variants or kits afterwards.') }}</li>
            </ul>
        </div>
    </x-card>

    <div class="xl:col-span-2 space-y-5">
        @if($preview)
            @if(! empty($preview['errors']))
                <x-card :title="__('Problems found - nothing was imported')">
                    <ul class="list-disc pl-5 text-sm text-rose-700 space-y-1 max-h-72 overflow-auto">
                        @foreach($preview['errors'] as $e)<li>{{ $e }}</li>@endforeach
                    </ul>
                    <p class="text-sm text-muted mt-3">{{ __('Fix the file and upload it again.') }}</p>
                </x-card>
            @else
                <x-card :title="__('2. Confirm import')">
                    <form method="post" action="{{ route('products.import') }}" class="flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="hidden" name="step" value="confirm">
                        <input type="hidden" name="token" value="{{ $preview['token'] }}">
                        <p class="text-sm text-muted flex-1">{{ __('All :count rows passed validation.', ['count' => $preview['count']]) }}</p>
                        <button type="submit" class="btn btn-primary"><x-icon name="check" class="w-4 h-4"/> {{ __('Import :count products', ['count' => $preview['count']]) }}</button>
                    </form>
                </x-card>
            @endif

            @if(! empty($preview['rows']))
            <x-card :title="$preview['count'] > count($preview['rows']) ? __('Preview (first :shown of :count rows)', ['shown' => count($preview['rows']), 'count' => $preview['count']]) : __('Preview (:count rows)', ['count' => $preview['count']])" :padding="false">
                <div class="overflow-x-auto">
                    <table class="table-list">
                        <thead><tr><th>{{ __('Row') }}</th><th>{{ __('Name') }}</th><th>{{ __('SKU') }}</th><th>{{ __('Barcode') }}</th><th>{{ __('Category') }}</th><th>{{ __('Brand') }}</th><th>{{ __('Unit') }}</th><th class="num">{{ __('Selling') }}</th>@can('products.update_cost')<th class="num">{{ __('Cost') }}</th>@endcan<th class="num">{{ __('Reorder') }}</th><th>{{ __('Track') }}</th><th>{{ __('Issues') }}</th></tr></thead>
                        <tbody>
                        @foreach($preview['rows'] as $r)
                            <tr class="{{ $r['errors'] ? 'bg-rose-50' : '' }}">
                                <td class="text-muted">{{ $r['line'] }}</td>
                                <td class="font-medium">{{ $r['name'] }}</td>
                                <td class="font-mono text-xs">{{ $r['sku'] }}</td>
                                <td class="font-mono text-xs">{{ $r['barcode'] }}</td>
                                <td>{{ $r['category'] }}</td>
                                <td>{{ $r['brand'] }}</td>
                                <td>{{ $r['unit'] }}</td>
                                <td class="num">{{ $r['selling_price'] }}</td>
                                @can('products.update_cost')<td class="num">{{ $r['cost_price'] }}</td>@endcan
                                <td class="num">{{ $r['reorder_level'] }}</td>
                                <td>{{ $r['track_stock'] }}</td>
                                <td class="text-xs text-rose-700">{{ $r['errors'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
            @endif
        @else
            <x-card>
                <x-empty-state :title="__('No file checked yet')" :message="__('Upload a CSV on the left. You will see every row and any problems before anything is saved.')" icon="document-text"/>
            </x-card>
        @endif
    </div>
</div>
@endsection
