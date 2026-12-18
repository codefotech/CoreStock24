@props(['name', 'label' => null, 'value' => null, 'rows' => 3, 'required' => false, 'help' => null])
<div {{ $attributes->only('class') }}>
    @if($label)
        <label for="{{ $name }}" class="block text-sm font-medium text-ink mb-1">{{ $label }}@if($required)<span class="text-rose-500"> *</span>@endif</label>
    @endif
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" @if($required) required @endif
              {{ $attributes->except(['class'])->merge(['class' => 'form-textarea '.($errors->has($name) ? 'is-invalid' : '')]) }}>{{ old($name, $value) }}</textarea>
    @if($help)<p class="text-xs text-muted mt-1">{{ $help }}</p>@endif
    @error($name)<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
</div>
