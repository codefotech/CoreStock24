@props(['name', 'title' => null, 'width' => 'max-w-lg'])
{{-- Alpine modal. Open with: $dispatch('open-modal', 'name') or window.dispatchEvent(new CustomEvent('open-modal', {detail: 'name'})) --}}
<div x-data="{ open: false }"
     x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true"
     x-on:close-modal.window="if ($event.detail === '{{ $name }}') open = false"
     x-on:keydown.escape.window="open = false"
     x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-ink/40" @click="open = false" x-show="open" x-transition.opacity></div>
    <div class="relative w-full {{ $width }} bg-white rounded-2xl shadow-xl border border-slate-100" x-show="open" x-transition>
        <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-100">
            <h3 class="font-semibold text-ink">{{ $title }}</h3>
            <button type="button" @click="open = false" class="p-1 rounded-lg text-muted hover:bg-slate-100"><x-icon name="x" class="w-5 h-5"/></button>
        </div>
        <div class="p-5">{{ $slot }}</div>
    </div>
</div>
