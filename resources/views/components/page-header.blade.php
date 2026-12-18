@props(['title', 'subtitle' => null, 'back' => null])
<div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
    <div class="flex items-start gap-3">
        @if($back)
            <a href="{{ $back }}" class="mt-1 p-1.5 rounded-lg hover:bg-white border border-transparent hover:border-slate-200 text-muted"><x-icon name="arrow-left" class="w-5 h-5"/></a>
        @endif
        <div>
            <h1 class="text-xl md:text-2xl font-bold tracking-tight text-ink">{{ $title }}</h1>
            @if($subtitle)<p class="text-sm text-muted mt-0.5">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @if(trim($slot))
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
