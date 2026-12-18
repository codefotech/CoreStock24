@extends('layouts.app')
@section('title', __('Import adjustments'))

@section('content')
<x-page-header :title="__('Import adjustments')" :subtitle="__('Upload a CSV; every row is validated first, then one draft adjustment is created per store, date and reason for review (FR-ADJ-09).')" :back="route('adjustments.index')"/>

<div class="grid lg:grid-cols-3 gap-5">
    <x-card :title="__('Upload')" class="lg:col-span-1">
        <form method="post" action="{{ route('adjustments.import') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium mb-1">{{ __('CSV file') }} <span class="text-rose-500">*</span></label>
                <input type="file" name="file" accept=".csv,text/csv" required class="block w-full text-sm text-muted file:mr-3 file:btn file:btn-secondary file:btn-sm">
                @error('file')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <p class="text-xs text-muted">{{ __('Only stores you can access are accepted. Nothing is imported if any row has a problem.') }}</p>
            <button type="submit" class="btn btn-primary"><x-icon name="upload" class="w-4 h-4"/> {{ __('Validate and import') }}</button>
        </form>
    </x-card>

    <x-card :title="__('File format')" class="lg:col-span-2">
        <p class="text-sm text-muted mb-3">{!! __('The first line must be a header with these column names (any order; extra columns such as :notes are optional):', ['notes' => '<code>notes</code>']) !!}</p>
        <div class="overflow-x-auto">
            <table class="table-list">
                <thead><tr><th>{{ __('Column') }}</th><th>{{ __('Required') }}</th><th>{{ __('Meaning') }}</th></tr></thead>
                <tbody>
                <tr><td><code>store_code</code></td><td>{{ __('Yes') }}</td><td>{!! __('Store code, e.g. :code', ['code' => '<code>'.e(current_store()?->code ?? 'MAIN').'</code>']) !!}</td></tr>
                <tr><td><code>date</code></td><td>{{ __('Yes') }}</td><td>{!! __('Adjustment date, :format', ['format' => '<code>YYYY-MM-DD</code>']) !!}</td></tr>
                <tr><td><code>reason_code</code></td><td>{{ __('No') }}</td><td>{{ __('One of: :codes', ['codes' => \App\Models\AdjustmentReason::active()->pluck('code')->implode(', ')]) }}</td></tr>
                <tr><td><code>sku</code></td><td>{{ __('Yes') }}</td><td>{{ __('Product or variant SKU (a barcode also works)') }}</td></tr>
                <tr><td><code>direction</code></td><td>{{ __('Yes') }}</td><td>{!! __(':in or :out', ['in' => '<code>in</code>', 'out' => '<code>out</code>']) !!}</td></tr>
                <tr><td><code>qty</code></td><td>{{ __('Yes') }}</td><td>{{ __('Positive quantity in the stock unit') }}</td></tr>
                <tr><td><code>unit_cost</code></td><td>{{ __('No') }}</td><td>{{ __('Unit cost for In lines (blank = product cost)') }}</td></tr>
                <tr><td><code>batch_number</code></td><td>{{ __('Batch items') }}</td><td>{{ __('Required when the product tracks batches or expiry') }}</td></tr>
                <tr><td><code>expires_at</code></td><td>{{ __('No') }}</td><td>{!! __('Expiry date for new batches, :format', ['format' => '<code>YYYY-MM-DD</code>']) !!}</td></tr>
                </tbody>
            </table>
        </div>
        <pre class="mt-4 rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs overflow-x-auto">store_code,date,reason_code,sku,direction,qty,unit_cost,batch_number,expires_at
{{ current_store()?->code ?? 'MAIN' }},{{ today()->toDateString() }},damaged,BEV-0001,out,3,,,
{{ current_store()?->code ?? 'MAIN' }},{{ today()->toDateString() }},opening_stock,DRY-0001,in,24,58.50,LOT-2026-07,2026-07-31</pre>
    </x-card>
</div>
@endsection
