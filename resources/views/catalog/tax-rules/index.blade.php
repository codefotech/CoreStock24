@extends('layouts.app')
@section('title', __('Tax rules'))

@section('content')
<div x-data="taxRulesPage()">
<x-page-header :title="__('Tax rules')" :subtitle="__('Rates applied to products directly or inherited from their category.')">
    <button type="button" class="btn btn-primary" @click="openRule(null)"><x-icon name="plus" class="w-4 h-4"/> {{ __('New tax rule') }}</button>
</x-page-header>

<x-card :padding="false">
    @if($rules->isEmpty())
        <x-empty-state :title="__('No tax rules yet')" :message="__('Create a rule such as VAT 15% and assign it to categories or products.')" icon="receipt-percent">
            <button type="button" class="btn btn-primary" @click="openRule(null)">{{ __('New tax rule') }}</button>
        </x-empty-state>
    @else
    <table class="table-list">
        <thead><tr><th>{{ __('Name') }}</th><th class="num">{{ __('Rate') }}</th><th class="num">{{ __('Products') }}</th><th class="num">{{ __('Categories') }}</th><th>{{ __('Status') }}</th><th class="w-24"></th></tr></thead>
        <tbody>
        @foreach($rules as $rule)
            @php($used = (int) ($productCounts[$rule->id] ?? 0) + (int) ($categoryCounts[$rule->id] ?? 0))
            <tr>
                <td class="font-medium">{{ $rule->name }}</td>
                <td class="num tabular-nums">{{ rtrim(rtrim(number_format((float) $rule->rate_percent, 3, '.', ''), '0'), '.') }} %</td>
                <td class="num">{{ (int) ($productCounts[$rule->id] ?? 0) }}</td>
                <td class="num">{{ (int) ($categoryCounts[$rule->id] ?? 0) }}</td>
                <td><x-status-badge :status="$rule->is_active ? 'active' : 'inactive'"/></td>
                <td class="text-right whitespace-nowrap">
                    <button type="button" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}" @click="openRule(@js(['id' => $rule->id, 'name' => $rule->name, 'rate_percent' => (float) $rule->rate_percent, 'is_active' => (bool) $rule->is_active]))"><x-icon name="pencil" class="w-4 h-4"/></button>
                    @if($used > 0)
                        <button type="button" class="btn btn-sm btn-ghost opacity-40 cursor-not-allowed" disabled title="{{ __('In use by products or categories') }}"><x-icon name="trash" class="w-4 h-4"/></button>
                    @else
                        <x-confirm-button :action="route('tax-rules.destroy', $rule)" method="DELETE" :confirm="__('Delete tax rule “:name”?', ['name' => $rule->name])" class="btn btn-sm btn-ghost text-rose-600"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</x-card>

<x-modal name="tax-rule-form" :title="''">
    <form method="post" :action="rule.id ? '{{ url('tax-rules') }}/' + rule.id : '{{ route('tax-rules.store') }}'" class="space-y-4">
        @csrf
        <template x-if="rule.id"><input type="hidden" name="_method" value="PUT"></template>
        <h4 class="font-semibold -mt-2" x-text="rule.id ? @js(__('Edit tax rule')) : @js(__('New tax rule'))"></h4>
        <div>
            <label class="block text-sm font-medium text-ink mb-1">{{ __('Name') }}</label>
            <input type="text" name="name" x-model="rule.name" class="form-input" maxlength="120" placeholder="{{ __('e.g. VAT 15%') }}" required>
        </div>
        <div>
            <label class="block text-sm font-medium text-ink mb-1">{{ __('Rate %') }}</label>
            <input type="number" name="rate_percent" x-model="rule.rate_percent" step="0.001" min="0" max="100" class="form-input" required>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" x-model="rule.is_active" class="h-4 w-4 rounded border-slate-300 text-primary"> {{ __('Active') }}
        </label>
        <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-secondary" @click="$dispatch('close-modal', 'tax-rule-form')">{{ __('Cancel') }}</button>
            <button type="submit" class="btn btn-primary" x-text="rule.id ? @js(__('Save changes')) : @js(__('Create rule'))"></button>
        </div>
    </form>
</x-modal>
</div>
@endsection

@push('scripts')
<script>
function taxRulesPage() {
    return {
        rule: { id: null, name: '', rate_percent: 0, is_active: true },
        openRule(existing) {
            this.rule = existing ? Object.assign({}, existing) : { id: null, name: '', rate_percent: 0, is_active: true };
            this.$dispatch('open-modal', 'tax-rule-form');
        }
    }
}
</script>
@endpush
