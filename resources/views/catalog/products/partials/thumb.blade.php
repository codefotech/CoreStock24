{{-- Product thumbnail: uploaded file (storage/products) or https link, else initials. Usage: @include('catalog.products.partials.thumb', ['product' => $p, 'class' => 'h-10 w-10']) --}}
@php
    $thumbClass = $class ?? 'h-10 w-10';
    $thumbSrc = null;
    if ($product->image_path) {
        $thumbSrc = \Illuminate\Support\Str::startsWith($product->image_path, ['http://', 'https://']) ? $product->image_path : asset('storage/'.$product->image_path);
    }
@endphp
@if($thumbSrc)
    <img src="{{ $thumbSrc }}" alt="" class="{{ $thumbClass }} shrink-0 rounded-lg object-cover bg-slate-50 border border-slate-100">
@else
    <span class="{{ $thumbClass }} shrink-0 rounded-lg bg-primary-50 text-primary flex items-center justify-center text-xs font-bold">{{ strtoupper(mb_substr($product->name, 0, 2)) }}</span>
@endif
