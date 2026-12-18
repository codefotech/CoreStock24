<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Services\Localization::direction() }}" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Sign in') }} · CoreStock24</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="theme-color" content="#0066E0">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @include('layouts.partials.locale-fonts')
    <script src="https://cdn.tailwindcss.com"></script>
    <script>tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter', 'sans-serif'] }, colors: { primary: { 50: '#EBF3FF', 100: '#D6E7FF', 600: '#0066E0', 700: '#0052B8', DEFAULT: '#0066E0' }, ink: '#0A2540', muted: '#5B6B82', surface: '#F5F8FC' } } } }</script>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="h-full bg-surface font-sans text-ink antialiased">
<div class="min-h-full grid lg:grid-cols-2">
    <div class="hidden lg:flex flex-col justify-between p-12 bg-ink text-white relative overflow-hidden">
        <div class="absolute -top-24 -right-24 h-96 w-96 rounded-full bg-primary/30 blur-3xl"></div>
        <div class="absolute -bottom-32 -left-16 h-96 w-96 rounded-full bg-sky-400/20 blur-3xl"></div>
        <div class="relative">
            <img src="{{ asset('images/brand/logo-horizontal-dark.svg') }}" alt="CoreStock24" class="h-14 w-auto">
        </div>
        <div class="relative max-w-md">
            <h1 class="text-4xl font-extrabold leading-tight">{!! __('Every stock change,<br>one ledger.') !!}</h1>
            <p class="mt-4 text-slate-300">{{ __('Multi-store inventory and warehouse management: purchases, adjustments, transfers, stock takes, batches and expiry, suppliers and reports — all derived from one immutable stock ledger.') }}</p>
            <ul class="mt-8 space-y-3 text-sm text-slate-200">
                <li class="flex items-center gap-3"><span class="h-6 w-6 rounded-full bg-primary flex items-center justify-center text-xs">✓</span> {{ __('Draft → Post document workflow with full audit trail') }}</li>
                <li class="flex items-center gap-3"><span class="h-6 w-6 rounded-full bg-primary flex items-center justify-center text-xs">✓</span> {{ __('Moving average costing per store, FEFO batch picking') }}</li>
                <li class="flex items-center gap-3"><span class="h-6 w-6 rounded-full bg-primary flex items-center justify-center text-xs">✓</span> {{ __('Low stock, oversold and expiry alerts on the dashboard') }}</li>
            </ul>
        </div>
        <div class="relative text-xs text-slate-400">CoreStock24 {{ __('by CodeFoTech') }}</div>
    </div>

    <div class="flex items-center justify-center p-6 relative">
        <div class="absolute top-6 end-6">@include('layouts.partials.locale-switcher', ['guest' => true])</div>
        <div class="w-full max-w-md">
            <div class="lg:hidden mb-8 text-center"><img src="{{ asset('images/brand/logo-horizontal-light.svg') }}" alt="CoreStock24" class="h-12 w-auto mx-auto"></div>
            <div class="bg-white rounded-2xl border border-slate-200 shadow-card p-8">
                <h2 class="text-2xl font-bold">{{ __('Welcome back') }}</h2>
                <p class="text-sm text-muted mt-1">{{ __('Sign in to your inventory workspace.') }}</p>

                @if(session('error'))<div class="mt-4 rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-sm text-rose-700">{{ session('error') }}</div>@endif

                <form method="post" action="{{ route('login') }}" class="mt-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium mb-1" for="email">{{ __('Email') }}</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="form-input {{ $errors->has('email') ? 'is-invalid' : '' }}" placeholder="you@company.com">
                        @error('email')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1" for="password">{{ __('Password') }}</label>
                        <input id="password" name="password" type="password" required class="form-input" placeholder="••••••••">
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-primary"> {{ __('Keep me signed in') }}</label>
                    <button type="submit" class="btn btn-primary w-full justify-center py-2.5">{{ __('Sign in') }}</button>
                </form>
            </div>
            <p class="mt-6 text-center text-xs text-muted">{{ __('Powered by') }} <a href="https://codefotech.com" target="_blank" rel="noopener" class="hover:text-ink">CoreStock24</a> · <a href="{{ config('corestock.source_url') }}" target="_blank" rel="noopener" class="hover:text-ink underline">{{ __('Source code') }}</a></p>
            @if($demoLogin)
                <p class="mt-2 text-center text-xs text-muted">{{ __('Demo login:') }} <span class="font-medium text-ink">{{ $demoLogin['email'] }}</span> / <span class="font-medium text-ink">{{ $demoLogin['password'] }}</span></p>
            @endif
        </div>
    </div>
</div>
</body>
</html>
