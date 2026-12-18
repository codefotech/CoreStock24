@extends('layouts.app')
@section('title', $brand->exists ? __('Edit brand') : __('New brand'))

@section('content')
<x-page-header :title="$brand->exists ? __('Edit brand') : __('New brand')" :back="route('brands.index')"/>

<form method="post" action="{{ $brand->exists ? route('brands.update', $brand) : route('brands.store') }}" enctype="multipart/form-data" class="max-w-xl">
    @csrf
    @if($brand->exists) @method('PUT') @endif
    <x-card>
        <div class="space-y-4">
            <x-input name="name" :label="__('Brand name')" :value="$brand->name" required/>
            <div>
                <label class="block text-sm font-medium mb-1">{{ __('Logo') }} <span class="text-muted font-normal">{{ __('(optional, ≤ 2 MB)') }}</span></label>
                <input type="file" name="logo" accept="image/*" class="block text-sm text-muted file:mr-3 file:btn file:btn-secondary file:btn-sm">
                @if($brand->logo_path)<img src="{{ asset('storage/'.$brand->logo_path) }}" class="mt-2 h-12 object-contain" alt="">@endif
            </div>
        </div>
        <div class="mt-6 flex items-center gap-2">
            <button type="submit" class="btn btn-primary">{{ $brand->exists ? __('Save changes') : __('Create brand') }}</button>
            <a href="{{ route('brands.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
        </div>
    </x-card>
</form>
@endsection
