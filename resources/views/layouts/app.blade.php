<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Services\Localization::direction() }}" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', __('Dashboard')) · CoreStock24</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="theme-color" content="#0066E0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @include('layouts.partials.locale-fonts')
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        // CoreStock24 application palette (see the design reference): Core blue + navy ink.
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'Noto Sans Arabic', 'Noto Sans Devanagari', 'Noto Sans JP', 'Noto Sans KR', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                    colors: {
                        primary: { 50: '#EBF3FF', 100: '#D6E7FF', 200: '#ADCFFF', 300: '#7DB3FF', 400: '#3D8FFF', 500: '#007AFF', 600: '#0066E0', 700: '#0052B8', 800: '#003E8C', 900: '#072A5C', DEFAULT: '#0066E0' },
                        ink: '#0A2540',
                        muted: '#5B6B82',
                        surface: '#F5F8FC',
                        accent: '#55AFF9',
                        border: '#E3EAF3',
                    },
                    boxShadow: { card: '0 1px 2px rgba(10,37,64,0.04), 0 1px 3px rgba(10,37,64,0.06)' },
                }
            }
        }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body class="h-full bg-surface text-ink font-sans antialiased" x-data="{ sidebarOpen: false }">
{{-- The page itself never scrolls: the sidebar and the main column each scroll on their own --}}
<div class="h-screen flex overflow-hidden">

    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 start-0 z-40 w-64 shrink-0 bg-white border-e border-slate-200 flex flex-col transform transition-transform lg:translate-x-0 lg:static lg:inset-auto lg:h-full"
           :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full rtl:translate-x-full lg:!translate-x-0'">
        <div class="h-16 flex items-center px-5 border-b border-slate-100">
            {{-- Brand kit: horizontal logo for light backgrounds, keep clear space around it --}}
            <a href="{{ route('dashboard') }}" class="block" title="{{ __('Dashboard') }}">
                <img src="{{ asset('images/brand/logo-horizontal-light.svg') }}" alt="CoreStock24" class="h-11 w-auto">
            </a>
        </div>
        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 text-sm">
            @include('layouts.partials.nav')
        </nav>
        <div class="p-4 border-t border-slate-100">
            <div class="rounded-xl bg-primary-50 p-3 text-xs text-primary-800">
                <div class="font-semibold">{{ __('Working store') }}</div>
                <div class="mt-1 text-ink font-medium">{{ current_store()?->name ?? __('No store assigned') }}</div>
            </div>
        </div>
    </aside>

    {{-- Mobile overlay --}}
    <div class="fixed inset-0 z-30 bg-ink/40 lg:hidden" x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false" x-cloak></div>

    {{-- Main --}}
    <div class="flex-1 flex flex-col min-w-0 h-full overflow-y-auto">
        <header class="h-16 shrink-0 bg-white border-b border-slate-200 flex items-center gap-4 px-4 lg:px-6 sticky top-0 z-20">
            <button class="lg:hidden p-2 rounded-lg hover:bg-slate-100" @click="sidebarOpen = true"><x-icon name="menu" class="w-5 h-5"/></button>

            <form action="{{ route('search') }}" method="get" class="flex-1 max-w-xl">
                <label class="relative block">
                    <span class="absolute inset-y-0 start-3 flex items-center text-muted"><x-icon name="search" class="w-4 h-4"/></span>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search products, SKU, barcode, documents...') }}"
                           class="w-full rounded-full bg-surface border border-transparent focus:border-primary-300 focus:bg-white focus:ring-2 focus:ring-primary-100 ps-9 pe-4 py-2 text-sm">
                </label>
            </form>

            <div class="ms-auto flex items-center gap-2">
                {{-- Language + display currency --}}
                @include('layouts.partials.locale-switcher')

                {{-- Store switcher --}}
                @php($stores = accessible_stores())
                @if($stores->count() > 1)
                <div x-data="{ open: false }" class="relative">
                    <button @click="open = !open" class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm hover:bg-slate-50">
                        <x-icon name="store" class="w-4 h-4 text-primary"/>
                        <span class="font-medium">{{ current_store()?->name }}</span>
                        <x-icon name="chevron-down" class="w-4 h-4 text-muted"/>
                    </button>
                    <div x-show="open" @click.away="open = false" x-cloak class="absolute end-0 mt-2 w-56 rounded-xl bg-white shadow-lg border border-slate-100 py-1 z-30">
                        @foreach($stores as $s)
                            <form method="post" action="{{ route('switch-store', $s) }}">@csrf
                                <button class="w-full text-left px-4 py-2 text-sm hover:bg-primary-50 flex items-center justify-between {{ current_store()?->id === $s->id ? 'text-primary font-semibold' : '' }}">
                                    <span>{{ $s->name }} <span class="text-muted text-xs">({{ $s->code }})</span></span>
                                    @if(current_store()?->id === $s->id)<x-icon name="check" class="w-4 h-4"/>@endif
                                </button>
                            </form>
                        @endforeach
                    </div>
                </div>
                @endif

                {{-- User menu --}}
                <div x-data="{ open: false }" class="relative">
                    <button @click="open = !open" class="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-slate-50">
                        <span class="h-9 w-9 rounded-full bg-primary text-white flex items-center justify-center font-semibold text-sm">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="hidden md:block text-left">
                            <span class="block text-sm font-semibold leading-tight">{{ auth()->user()->name }}</span>
                            <span class="block text-xs text-muted leading-tight">{{ auth()->user()->role?->name }}</span>
                        </span>
                        <x-icon name="chevron-down" class="w-4 h-4 text-muted hidden md:block"/>
                    </button>
                    <div x-show="open" @click.away="open = false" x-cloak class="absolute end-0 mt-2 w-48 rounded-xl bg-white shadow-lg border border-slate-100 py-1 z-30">
                        <form method="post" action="{{ route('logout') }}">@csrf
                            <button class="w-full text-left px-4 py-2 text-sm hover:bg-slate-50 flex items-center gap-2"><x-icon name="logout" class="w-4 h-4"/> {{ __('Sign out') }}</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="flex-1 p-4 lg:p-6 space-y-5">
            @include('layouts.partials.flash')
            @yield('content')
        </main>

        <footer class="px-6 py-4 text-xs text-muted">{{ __('Powered by') }} <a href="https://codefotech.com" target="_blank" rel="noopener" class="hover:text-ink">CoreStock24</a> {{ config('corestock.version') }} · {{ __('by CodeFoTech') }} · <a href="{{ config('corestock.source_url') }}" target="_blank" rel="noopener" class="hover:text-ink underline">{{ __('Source code') }}</a> (AGPL-3.0)</footer>
    </div>
</div>
@stack('scripts')
</body>
</html>
