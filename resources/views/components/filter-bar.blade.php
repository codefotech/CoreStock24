@props(['action' => null, 'reset' => null])
{{-- GET form for list filters. Children are the filter fields; a Filter and Reset button are added. --}}
<form method="get" action="{{ $action ?? url()->current() }}" {{ $attributes->merge(['class' => 'flex flex-wrap items-end gap-3']) }}>
    {{ $slot }}
    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-secondary"><x-icon name="filter" class="w-4 h-4"/> {{ __('Filter') }}</button>
        <a href="{{ $reset ?? url()->current() }}" class="btn btn-ghost">{{ __('Reset') }}</a>
    </div>
</form>
