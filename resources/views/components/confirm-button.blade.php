@props(['action', 'method' => 'POST', 'confirm' => null, 'class' => 'btn btn-secondary'])
{{-- A small form that submits after a browser confirmation. Used for Post / Dispatch / Delete actions. --}}
<form method="post" action="{{ $action }}" class="inline" onsubmit="return confirm(@js($confirm ?? __('Are you sure?')));">
    @csrf
    @if(strtoupper($method) !== 'POST')@method($method)@endif
    <button type="submit" class="{{ $class }}" {{ $attributes->except(['class']) }}>{{ $slot }}</button>
</form>
