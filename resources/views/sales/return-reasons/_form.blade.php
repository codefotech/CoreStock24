<form method="post" action="{{ $action }}" class="space-y-4">
    @csrf
    @if($method !== 'POST') @method($method) @endif
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-sm font-medium text-ink mb-1">{{ __('Code') }} <span class="text-rose-500">*</span></label>
            <input type="text" name="code" value="{{ $reason?->code }}" class="form-input font-mono" placeholder="changed_mind" required pattern="[a-z0-9_\-]+">
        </div>
        <div>
            <label class="block text-sm font-medium text-ink mb-1">{{ __('Sort order') }}</label>
            <input type="number" name="sort_order" value="{{ $reason?->sort_order ?? 0 }}" min="0" class="form-input">
        </div>
    </div>
    <div>
        <label class="block text-sm font-medium text-ink mb-1">{{ __('Name') }} <span class="text-rose-500">*</span></label>
        <input type="text" name="name" value="{{ $reason?->name }}" class="form-input" required>
    </div>
    <label class="flex items-start gap-2.5 cursor-pointer">
        <input type="hidden" name="restocks_by_default" value="0">
        <input type="checkbox" name="restocks_by_default" value="1" @checked($reason ? $reason->restocks_by_default : true) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
        <span><span class="block text-sm font-medium text-ink">{{ __('Restocks by default') }}</span><span class="block text-xs text-muted">{{ __('Refund lines with this reason put goods back into stock unless the cashier unticks them.') }}</span></span>
    </label>
    <label class="flex items-start gap-2.5 cursor-pointer">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked($reason ? $reason->is_active : true) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
        <span class="block text-sm font-medium text-ink">{{ __('Active') }}</span>
    </label>
    <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', '{{ $modal }}')">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary">{{ $reason ? __('Save changes') : __('Add reason') }}</button>
    </div>
</form>
