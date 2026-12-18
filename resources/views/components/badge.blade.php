@props(['tone' => 'slate', 'dot' => false])
@php
    $tones = [
        'slate' => 'bg-slate-100 text-slate-700',
        'primary' => 'bg-primary-50 text-primary-700',
        'success' => 'bg-emerald-50 text-emerald-700',
        'warning' => 'bg-amber-50 text-amber-700',
        'danger' => 'bg-rose-50 text-rose-700',
        'info' => 'bg-sky-50 text-sky-700',
        'violet' => 'bg-violet-50 text-violet-700',
    ];
    $dots = ['slate' => 'bg-slate-400', 'primary' => 'bg-primary', 'success' => 'bg-emerald-500', 'warning' => 'bg-amber-500', 'danger' => 'bg-rose-500', 'info' => 'bg-sky-500', 'violet' => 'bg-violet-500'];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap '.($tones[$tone] ?? $tones['slate'])]) }}>
    @if($dot)<span class="h-1.5 w-1.5 rounded-full {{ $dots[$tone] ?? $dots['slate'] }}"></span>@endif{{ $slot }}
</span>
