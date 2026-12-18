@props(['title' => null, 'message' => null, 'icon' => 'cube'])
<div class="py-14 text-center">
    <span class="mx-auto h-14 w-14 rounded-2xl bg-primary-50 text-primary flex items-center justify-center"><x-icon :name="$icon" class="w-7 h-7"/></span>
    <h3 class="mt-4 font-semibold text-ink">{{ $title ?? __('Nothing here yet') }}</h3>
    @if($message)<p class="mt-1 text-sm text-muted max-w-md mx-auto">{{ $message }}</p>@endif
    @if(trim($slot))<div class="mt-4 flex justify-center gap-2">{{ $slot }}</div>@endif
</div>
