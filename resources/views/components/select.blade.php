@props(['name', 'label' => null, 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null, 'help' => null])
<div {{ $attributes->only('class') }}>
    @if($label)
        <label for="{{ $name }}" class="block text-sm font-medium text-ink mb-1">{{ $label }}@if($required)<span class="text-rose-500"> *</span>@endif</label>
    @endif
    <select id="{{ $name }}" name="{{ $name }}" @if($required) required @endif
            {{ $attributes->except(['class'])->merge(['class' => 'form-select '.($errors->has($name) ? 'is-invalid' : '')]) }}>
        @if($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected((string) old($name, $value) === (string) $optValue)>{{ $optLabel }}</option>
        @endforeach
    </select>
    @if($help)<p class="text-xs text-muted mt-1">{{ $help }}</p>@endif
    @error($name)<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
</div>
