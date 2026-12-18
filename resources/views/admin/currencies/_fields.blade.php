{{-- Shared by the add and edit currency modals. $c is null for a new currency. --}}
<div class="grid grid-cols-2 gap-3">
    @if($c)
        <div><label class="block text-sm font-medium text-ink mb-1">{{ __('Code') }}</label><input class="form-input bg-slate-50" value="{{ $c->code }}" disabled></div>
    @else
        <div><label for="code" class="block text-sm font-medium text-ink mb-1">{{ __('Code') }} <span class="text-rose-500">*</span></label><input id="code" name="code" maxlength="3" required placeholder="EUR" class="form-input uppercase" value="{{ old('code') }}"></div>
    @endif
    <div><label class="block text-sm font-medium text-ink mb-1">{{ __('Name') }} <span class="text-rose-500">*</span></label><input name="name" required class="form-input" value="{{ $c?->name }}"></div>
    <div><label class="block text-sm font-medium text-ink mb-1">{{ __('Symbol') }} <span class="text-rose-500">*</span></label><input name="symbol" required maxlength="8" class="form-input" value="{{ $c?->symbol }}"></div>
    <div><label class="block text-sm font-medium text-ink mb-1">{{ __('Symbol position') }}</label>
        <select name="symbol_position" class="form-select">
            <option value="before" @selected(($c?->symbol_position ?? 'before') === 'before')>{{ __('Before the amount') }}</option>
            <option value="after" @selected($c?->symbol_position === 'after')>{{ __('After the amount') }}</option>
        </select></div>
    <div><label class="block text-sm font-medium text-ink mb-1">{{ __('Decimals') }}</label><input type="number" name="decimals" min="0" max="4" class="form-input" value="{{ $c?->decimals ?? 2 }}"></div>
    <div><label class="block text-sm font-medium text-ink mb-1">{{ __('Rate per 1 :code', ['code' => $base->code]) }} <span class="text-rose-500">*</span></label>
        <input type="number" step="0.00000001" min="0.00000001" name="exchange_rate" required class="form-input" value="{{ $c ? rtrim(rtrim(number_format((float) $c->exchange_rate, 8, '.', ''), '0'), '.') : '' }}" @disabled($c?->is_base)>
        @if($c?->is_base)<p class="text-xs text-muted mt-1">{{ __('The base currency is always 1.') }}</p>@endif
    </div>
</div>
@unless($c?->is_base)
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" class="rounded border-slate-300" @checked($c ? $c->is_active : true)> {{ __('Active (selectable by users)') }}</label>
@endunless
