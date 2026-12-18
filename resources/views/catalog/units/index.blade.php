@extends('layouts.app')
@section('title', __('Units of measure'))

@section('content')
<div x-data="unitsPage()">
<x-page-header :title="__('Units of measure')" :subtitle="__('Every unit belongs to a measurement category with one base unit; conversion is a factor to that base (FR-UOM-03).')">
    <button type="button" class="btn btn-secondary" @click="$dispatch('open-modal', 'unit-category')"><x-icon name="plus" class="w-4 h-4"/> {{ __('New category') }}</button>
    <button type="button" class="btn btn-primary" @click="openUnit(null, {{ $categories->first()?->id ?? 'null' }})"><x-icon name="plus" class="w-4 h-4"/> {{ __('New unit') }}</button>
</x-page-header>

@if($categories->isEmpty())
    <x-card><x-empty-state :title="__('No measurement categories')" :message="__('Create a category such as Count, Weight or Volume, then add its base unit.')" icon="scale"/></x-card>
@else
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    @foreach($categories as $cat)
        <x-card :padding="false">
            <x-slot:actions>
                <button type="button" class="btn btn-sm btn-secondary" @click="openUnit(null, {{ $cat->id }})"><x-icon name="plus" class="w-4 h-4"/> {{ __('Add unit') }}</button>
            </x-slot:actions>
            <x-slot:title>{{ $cat->name }} <span class="text-xs text-muted font-normal ml-1">{{ $cat->code }}</span></x-slot:title>
            @if($cat->units->isEmpty())
                <div class="px-5 py-6 text-sm text-muted text-center">{{ __('No units yet. The first unit you add becomes the base unit.') }}</div>
            @else
            <table class="table-list">
                <thead><tr><th>{{ __('Code') }}</th><th>{{ __('Name') }}</th><th class="num">{{ __('Factor to base') }}</th><th>{{ __('Status') }}</th><th class="w-24"></th></tr></thead>
                <tbody>
                @foreach($cat->units as $u)
                    <tr>
                        <td class="font-mono text-xs">{{ $u->code }}</td>
                        <td class="font-medium">{{ $u->name }} @if($u->is_base)<x-badge tone="primary" class="ml-1">{{ __('Base') }}</x-badge>@endif</td>
                        <td class="num tabular-nums">{{ rtrim(rtrim(number_format((float) $u->factor_to_base, 9, '.', ''), '0'), '.') }} {{ $cat->baseUnit?->code }}</td>
                        <td><x-status-badge :status="$u->is_active ? 'active' : 'inactive'"/></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}" @click="openUnit(@js(['id' => $u->id, 'unit_category_id' => $u->unit_category_id, 'code' => $u->code, 'name' => $u->name, 'factor_to_base' => (float) $u->factor_to_base, 'is_base' => (bool) $u->is_base, 'is_active' => (bool) $u->is_active]))"><x-icon name="pencil" class="w-4 h-4"/></button>
                            @if(in_array($u->id, $inUse, true))
                                <button type="button" class="btn btn-sm btn-ghost opacity-40 cursor-not-allowed" disabled title="{{ __('In use by products (FR-UOM-05)') }}"><x-icon name="trash" class="w-4 h-4"/></button>
                            @else
                                <x-confirm-button :action="route('units.destroy', $u)" method="DELETE" :confirm="__('Delete unit :code?', ['code' => $u->code])" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @endif
        </x-card>
    @endforeach
</div>
@endif

{{-- Add measurement category --}}
<x-modal name="unit-category" :title="__('New measurement category')">
    <form method="post" action="{{ route('unit-categories.store') }}" class="space-y-4">
        @csrf
        <x-input name="code" :label="__('Code')" :placeholder="__('e.g. area')" required :help="__('Short identifier, letters and dashes.')"/>
        <x-input name="name" :label="__('Name')" :placeholder="__('e.g. Area')" required/>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'unit-category')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary">{{ __('Create category') }}</button>
        </div>
    </form>
</x-modal>

{{-- Add / edit unit --}}
<x-modal name="unit-form" :title="''">
    <form method="post" :action="unit.id ? '{{ url('units') }}/' + unit.id : '{{ route('units.store') }}'" class="space-y-4">
        @csrf
        <template x-if="unit.id"><input type="hidden" name="_method" value="PUT"></template>
        <h4 class="font-semibold -mt-2" x-text="unit.id ? @js(__('Edit unit')) : @js(__('New unit'))"></h4>
        <div>
            <label class="block text-sm font-medium text-ink mb-1">{{ __('Measurement category') }}</label>
            <select name="unit_category_id" class="form-select" x-model="unit.unit_category_id" required>
                @foreach($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach
            </select>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-ink mb-1">{{ __('Code') }}</label>
                <input type="text" name="code" x-model="unit.code" class="form-input" maxlength="20" placeholder="{{ __('e.g. kg') }}" required>
            </div>
            <div>
                <label class="block text-sm font-medium text-ink mb-1">{{ __('Name') }}</label>
                <input type="text" name="name" x-model="unit.name" class="form-input" maxlength="120" placeholder="{{ __('e.g. Kilogram') }}" required>
            </div>
        </div>
        <div>
            <label class="block text-sm font-medium text-ink mb-1">{{ __('Factor to base') }} <span class="text-muted font-normal">{{ __('(1 of this unit = ? base units)') }}</span></label>
            <input type="number" name="factor_to_base" x-model="unit.factor_to_base" step="0.000000001" min="0" class="form-input" :readonly="unit.is_base" required>
            <p class="text-xs text-muted mt-1">{{ __('Examples: g = 0.001 kg, dozen = 12 pc, lb = 0.45359237 kg.') }}</p>
        </div>
        <div class="flex gap-6">
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_base" value="0">
                <input type="checkbox" name="is_base" value="1" x-model="unit.is_base" @change="if (unit.is_base) unit.factor_to_base = 1" class="h-4 w-4 rounded border-slate-300 text-primary"> {{ __('Base unit of its category') }}
            </label>
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" x-model="unit.is_active" class="h-4 w-4 rounded border-slate-300 text-primary"> {{ __('Active') }}
            </label>
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'unit-form')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary" x-text="unit.id ? @js(__('Save changes')) : @js(__('Create unit'))"></button>
        </div>
    </form>
</x-modal>
</div>
@endsection

@push('scripts')
<script>
function unitsPage() {
    return {
        unit: { id: null, unit_category_id: '', code: '', name: '', factor_to_base: 1, is_base: false, is_active: true },
        openUnit(existing, categoryId) {
            this.unit = existing
                ? Object.assign({}, existing)
                : { id: null, unit_category_id: categoryId || '', code: '', name: '', factor_to_base: 1, is_base: false, is_active: true };
            this.$dispatch('open-modal', 'unit-form');
        }
    }
}
</script>
@endpush
