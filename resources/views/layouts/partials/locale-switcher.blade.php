{{-- Language (and, when signed in, display currency) pickers. $guest = true on the login page. --}}
@props(['guest' => false])
@php
    $locales = \App\Services\Localization::locales();
    $current = app()->getLocale();
@endphp
<div x-data="{ open: false }" class="relative">
    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-50 {{ $guest ? 'bg-white' : '' }}" title="{{ __('Language') }}">
        <x-icon name="globe" class="w-4 h-4 text-primary"/>
        <span class="font-medium">{{ $locales[$current]['native'] ?? strtoupper($current) }}</span>
        <x-icon name="chevron-down" class="w-4 h-4 text-muted"/>
    </button>
    <div x-show="open" @click.away="open = false" x-cloak class="absolute end-0 mt-2 w-48 rounded-xl bg-white shadow-lg border border-slate-100 py-1 z-30">
        @foreach($locales as $code => $meta)
            <form method="post" action="{{ $guest ? route('switch-locale.guest', $code) : route('switch-locale', $code) }}">@csrf
                <button class="w-full text-start px-4 py-2 text-sm hover:bg-primary-50 flex items-center justify-between {{ $current === $code ? 'text-primary font-semibold' : '' }}" dir="{{ $meta['dir'] }}">
                    <span>{{ $meta['native'] }} <span class="text-muted text-xs">({{ $meta['name'] }})</span></span>
                    @if($current === $code)<x-icon name="check" class="w-4 h-4"/>@endif
                </button>
            </form>
        @endforeach
    </div>
</div>

@unless($guest)
@php($currencies = \App\Models\Currency::active()->orderByDesc('is_base')->orderBy('code')->get())
@if($currencies->count() > 1)
<div x-data="{ open: false }" class="relative">
    @php($display = \App\Services\Money::display())
    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-50" title="{{ __('Display currency') }}">
        <x-icon name="currency" class="w-4 h-4 text-primary"/>
        <span class="font-medium">{{ $display->code }}</span>
        <x-icon name="chevron-down" class="w-4 h-4 text-muted"/>
    </button>
    <div x-show="open" @click.away="open = false" x-cloak class="absolute end-0 mt-2 w-56 max-h-80 overflow-auto rounded-xl bg-white shadow-lg border border-slate-100 py-1 z-30">
        @foreach($currencies as $c)
            <form method="post" action="{{ route('switch-currency', $c->code) }}">@csrf
                <button class="w-full text-start px-4 py-2 text-sm hover:bg-primary-50 flex items-center justify-between {{ $display->code === $c->code ? 'text-primary font-semibold' : '' }}">
                    <span>{{ $c->code }} <span class="text-muted text-xs">{{ $c->symbol }} · {{ $c->name }}</span></span>
                    @if($display->code === $c->code)<x-icon name="check" class="w-4 h-4"/>@endif
                </button>
            </form>
        @endforeach
        @if($display->code !== \App\Services\Money::base()->code)
            <div class="px-4 py-2 text-xs text-muted border-t border-slate-100">{{ __('Amounts are converted from :base for display only.', ['base' => \App\Services\Money::base()->code]) }}</div>
        @endif
    </div>
</div>
@endif
@endunless
