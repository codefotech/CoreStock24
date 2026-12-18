@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'help' => null, 'placeholder' => null, 'step' => null, 'min' => null])
<div {{ $attributes->only('class') }}>
    @if($label)
        <label for="{{ $name }}" class="block text-sm font-medium text-ink mb-1">{{ $label }}@if($required)<span class="text-rose-500"> *</span>@endif</label>
    @endif
    <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}"
           value="{{ old($name, $value) }}"
           @if($placeholder) placeholder="{{ $placeholder }}" @endif
           @if($step !== null) step="{{ $step }}" @endif
           @if($min !== null) min="{{ $min }}" @endif
           @if($required) required @endif
           {{ $attributes->except(['class'])->merge(['class' => 'form-input '.($errors->has($name) ? 'is-invalid' : '')]) }}>
    @if($help)<p class="text-xs text-muted mt-1">{{ $help }}</p>@endif
    @error($name)<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
</div>
