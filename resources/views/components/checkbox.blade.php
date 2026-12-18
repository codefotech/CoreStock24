@props(['name', 'label', 'checked' => false, 'help' => null, 'value' => 1])
<label {{ $attributes->merge(['class' => 'flex items-start gap-2.5 cursor-pointer']) }}>
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked(old($name, $checked))
           class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
    <span>
        <span class="block text-sm font-medium text-ink">{{ $label }}</span>
        @if($help)<span class="block text-xs text-muted">{{ $help }}</span>@endif
    </span>
</label>
