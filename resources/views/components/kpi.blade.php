@props(['label', 'value', 'hint' => null, 'icon' => 'cube', 'tone' => 'primary', 'href' => null])
@php
    $tones = [
        'primary' => 'bg-primary-50 text-primary',
        'success' => 'bg-emerald-50 text-emerald-600',
        'warning' => 'bg-amber-50 text-amber-600',
        'danger' => 'bg-rose-50 text-rose-600',
        'info' => 'bg-sky-50 text-sky-600',
        'violet' => 'bg-violet-50 text-violet-600',
        'slate' => 'bg-slate-100 text-slate-600',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'bg-white rounded-2xl border border-slate-200 shadow-card p-4 flex items-center gap-4 '.($href ? 'hover:border-primary-200 transition' : '')]) }}>
    <span class="h-12 w-12 shrink-0 rounded-xl flex items-center justify-center {{ $tones[$tone] ?? $tones['primary'] }}"><x-icon :name="$icon" class="w-6 h-6"/></span>
    <div class="min-w-0">
        <div class="text-xs font-medium text-muted truncate">{{ $label }}</div>
        <div class="text-2xl font-bold text-ink leading-tight tabular-nums">{{ $value }}</div>
        @if($hint)<div class="text-xs text-muted mt-0.5 truncate">{{ $hint }}</div>@endif
    </div>
</{{ $tag }}>
