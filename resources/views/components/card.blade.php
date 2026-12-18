@props(['title' => null, 'padding' => true])
<div {{ $attributes->merge(['class' => 'bg-white rounded-2xl border border-slate-200 shadow-card']) }}>
    @if($title || isset($actions))
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-100">
            <h2 class="font-semibold text-ink">{{ $title }}</h2>
            @isset($actions)<div class="flex items-center gap-2">{{ $actions }}</div>@endisset
        </div>
    @endif
    <div class="{{ $padding ? 'p-5' : '' }}">{{ $slot }}</div>
</div>
