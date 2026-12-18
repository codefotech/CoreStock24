@extends('layouts.app')
@section('title', __('Settings'))

@php
    $s = fn (string $key, $default = '') => old($key, $settings[$key] ?? $default);
    $on = fn (string $key) => in_array(old($key, $settings[$key] ?? '0'), [1, '1', true, 'true', 'on'], true);
    $tokens = ['{store}' => __('store code'), '{Y}' => __('year (2026)'), '{y}' => __('year (26)'), '{m}' => __('month (01)'), '{d}' => __('day (01)'), '{Ym}' => '202601', '{Ymd}' => '20260101', '{seq}' => __('sequence'), '{seq:04}' => __('zero-padded sequence (0001)')];
@endphp

@section('content')
<x-page-header :title="__('Settings')" :subtitle="__('Company, pricing & stock policy, shelf locations, numbering, barcodes, scale and updates (M17). Changes are audit-logged (FR-SET-01).')"/>

<form method="post" action="{{ route('settings.update') }}" x-data="settingsPage(@js($tab))" class="space-y-5">
    @csrf @method('PUT')
    <input type="hidden" name="tab" :value="tab">

    <div class="flex flex-wrap gap-1 border-b border-slate-200">
        @foreach($tabs as $key => $label)
            <button type="button" @click="show('{{ $key }}')" :class="tab === '{{ $key }}' ? 'border-primary text-primary' : 'border-transparent text-muted hover:text-ink'"
                    class="px-4 py-2.5 text-sm font-semibold border-b-2 -mb-px transition">{{ __($label) }}</button>
        @endforeach
    </div>

    {{-- General --}}
    <div x-show="tab === 'general'" x-cloak>
        <x-card :title="__('Company')" class="max-w-3xl">
            <div class="space-y-4">
                <x-input name="company_name" :label="__('Company name')" :value="$s('company_name')" required :help="__('Printed on documents and labels.')"/>
                <x-textarea name="company_address" :label="__('Company address')" :value="$s('company_address')" rows="3"/>
            </div>
        </x-card>
    </div>

    {{-- Language & currency --}}
    <div x-show="tab === 'localization'" x-cloak class="grid gap-5 xl:grid-cols-2">
        <x-card :title="__('Language')">
            <x-select name="default_locale" :label="__('Default language')" :value="$s('default_locale', 'en')" :options="collect(\App\Services\Localization::locales())->map(fn ($m) => $m['native'].' ('.$m['name'].')')->all()" :help="__('Used on the sign-in page and for users who have not chosen their own language. Each user can switch from the top bar.')"/>
            <p class="text-xs text-muted mt-3">{{ __('Arabic is shown right-to-left. Dates and number separators follow the chosen language.') }}</p>
        </x-card>
        <x-card :title="__('Currency')">
            <dl class="text-sm space-y-2">
                <div class="flex justify-between"><dt class="text-muted">{{ __('Base currency') }}</dt><dd class="font-semibold">{{ \App\Services\Money::base()->code }} · {{ \App\Services\Money::base()->name }}</dd></div>
                <div class="flex justify-between"><dt class="text-muted">{{ __('Active currencies') }}</dt><dd>{{ \App\Models\Currency::active()->count() }}</dd></div>
            </dl>
            <p class="text-xs text-muted mt-3">{{ __('All amounts are stored in the base currency. Exchange rates and the list of currencies users can pick are managed under') }} <a href="{{ route('currencies.index') }}" class="text-primary hover:underline">{{ __('Currencies') }}</a>.</p>
        </x-card>
    </div>

    {{-- Pricing & stock policy --}}
    <div x-show="tab === 'policy'" x-cloak class="grid gap-5 xl:grid-cols-2">
        <x-card :title="__('Pricing')">
            <div class="space-y-4">
                <x-select name="pricing_method" :label="__('Pricing method')" :options="['product' => __('Product-based (one price per product)'), 'batch' => __('Batch-wise (each batch keeps its own price)')]" :value="$s('pricing_method', 'product')" :help="__('Batch-wise pricing needs batch tracking on the product.')"/>
                <x-checkbox name="update_prices_on_receive" :label="__('Update selling prices on receive')" :checked="$on('update_prices_on_receive')" :help="__('Default state of the markup checkbox on the Receive screen.')"/>
            </div>
        </x-card>
        <x-card :title="__('Stock policy')">
            <div class="space-y-4">
                <div>
                    <x-checkbox name="allow_overselling" :label="__('Allow overselling')" :checked="$on('allow_overselling')" :help="__('Lets a sale or adjustment take stock negative (only for users with inventory.sell_below_stock).')"/>
                    <div class="mt-2 ml-6 rounded-lg bg-amber-50 border border-amber-100 px-3 py-2 text-xs text-amber-800 flex items-start gap-2">
                        <x-icon name="exclamation" class="w-4 h-4 mt-0.5 shrink-0"/>
                        <span>{{ __('Oversold lines appear in the Oversold items alert until corrected. Never applies to batch-tracked items: a batch can never go below zero.') }}</span>
                    </div>
                </div>
                <x-checkbox name="auto_batch_pick" :label="__('Auto batch pick at checkout (FEFO)')" :checked="$on('auto_batch_pick')" :help="__('On: the first-expiring batch is picked automatically. Off: the cashier chooses a batch at every scan.')"/>
                <x-checkbox name="block_expired_batches" :label="__('Block expired batches')" :checked="$on('block_expired_batches')" :help="__('Expired batches cannot be sold unless the user holds inventory.sell_expired.')"/>
                <x-input name="expiring_soon_days" :label="__('Expiring-soon window (days)')" type="number" min="1" :value="$s('expiring_soon_days', 30)" required class="max-w-xs" :help="__('Batches expiring within this many days show as “Expiring soon”.')"/>
            </div>
        </x-card>
        <x-card :title="__('Stock takes')" class="xl:col-span-2">
            <div class="grid gap-4 md:grid-cols-2">
                <x-select name="stock_take_uncounted_policy" :label="__('Uncounted items when posting')" :options="['unchanged' => __('Leave unchanged (only counted lines are adjusted)'), 'zero' => __('Treat as zero (uncounted lines are written off)')]" :value="$s('stock_take_uncounted_policy', 'unchanged')"/>
                <div class="md:pt-6"><x-checkbox name="blind_count_sheet" :label="__('Blind count sheet')" :checked="$on('blind_count_sheet')" :help="__('Printed count sheets hide the expected quantity.')"/></div>
            </div>
        </x-card>
    </div>

    {{-- Shelf locations --}}
    <div x-show="tab === 'locations'" x-cloak>
        <x-card :title="__('Shelf location fields')" class="max-w-3xl">
            <p class="text-sm text-muted mb-4">{{ __('Switch on the coordinates your stores use and rename them to match the shop floor (FR-LOC-01). Disabled fields are hidden on product and label screens.') }}</p>
            <div class="space-y-3">
                @foreach($locationFields as $field => $default)
                    <div class="flex items-center gap-4 rounded-xl border border-slate-200 px-4 py-3" x-data="{ on: @js($on("location_{$field}_enabled")) }">
                        <label class="flex items-center gap-2.5 w-40 cursor-pointer">
                            <input type="hidden" name="location_{{ $field }}_enabled" value="0">
                            <input type="checkbox" name="location_{{ $field }}_enabled" value="1" x-model="on" class="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
                            <span class="text-sm font-medium">{{ __($default) }}</span>
                        </label>
                        <div class="flex-1">
                            <input type="text" name="location_{{ $field }}_label" value="{{ $s("location_{$field}_label", $default) }}" class="form-input {{ $errors->has("location_{$field}_label") ? 'is-invalid' : '' }}" placeholder="{{ __('Label shown to users') }}" maxlength="30" :class="on ? '' : 'opacity-50'" required>
                            @error("location_{$field}_label")<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </x-card>
    </div>

    {{-- Numbering --}}
    <div x-show="tab === 'numbering'" x-cloak class="space-y-5">
        <x-card :title="__('Document numbering')" :padding="false">
            <x-slot:actions><span class="text-xs text-muted">{!! __('Preview uses store :store, today and sequence 1', ['store' => '<span class="font-mono font-semibold">'.e($previewStore->code).'</span>']) !!}</span></x-slot:actions>
            <div class="px-5 py-3 text-sm text-muted border-b border-slate-100">
                {!! __('Formats must contain :token (FR-SET-02). Tokens:', ['token' => '<code>{seq}</code>']) !!}
                @foreach($tokens as $tok => $desc)<span class="inline-flex items-center gap-1 mr-2"><code class="rounded bg-slate-100 px-1 text-xs">{{ $tok }}</code><span class="text-xs">{{ $desc }}</span></span>@endforeach
                <br>{!! __('Each document type keeps its own sequence per store (when the format has :token) and per period implied by the date tokens. Changes apply only to new numbers.', ['token' => '<code>{store}</code>']) !!}
            </div>
            <div class="overflow-x-auto">
                <table class="table-list">
                    <thead><tr><th class="w-56">{{ __('Document') }}</th><th>{{ __('Format') }}</th><th class="w-64">{{ __('Preview') }}</th></tr></thead>
                    <tbody>
                    @foreach($documentTypes as $type => $label)
                        @php($key = "numbering_{$type}")
                        <tr>
                            <td class="font-medium">{{ __($label) }}<div class="text-[11px] font-mono text-muted">{{ $key }}</div></td>
                            <td>
                                <input type="text" name="{{ $key }}" value="{{ $s($key) }}" class="form-input font-mono {{ $errors->has($key) ? 'is-invalid' : '' }}" required maxlength="60" x-data x-on:input="$dispatch('fmt', { key: '{{ $key }}', value: $event.target.value })">
                                @error($key)<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                            </td>
                            <td class="font-mono text-sm" x-data="{ v: @js($previews[$key]) }" x-on:fmt.window="if ($event.detail.key === '{{ $key }}') v = render($event.detail.value)" :class="v.startsWith(INVALID) ? 'text-rose-600' : 'text-ink'" x-text="v">{{ $previews[$key] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
        <x-card :title="__('SKU format')" class="max-w-3xl">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="sku_format" class="block text-sm font-medium text-ink mb-1">{{ __('Format for blank SKUs') }}</label>
                    <input type="text" id="sku_format" name="sku_format" value="{{ $s('sku_format') }}" class="form-input font-mono {{ $errors->has('sku_format') ? 'is-invalid' : '' }}" required maxlength="60" x-data x-on:input="$dispatch('fmt', { key: 'sku_format', value: $event.target.value })">
                    @error('sku_format')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                    <p class="text-xs text-muted mt-1">{!! __('Used only when a product is saved without a SKU; continues from the highest existing SKU in this format. :token is not allowed.', ['token' => '<code>{store}</code>']) !!}</p>
                </div>
                <div>
                    <span class="block text-sm font-medium text-ink mb-1">{{ __('Preview') }}</span>
                    <div class="form-input font-mono bg-slate-50" x-data="{ v: @js($previews['sku_format']) }" x-on:fmt.window="if ($event.detail.key === 'sku_format') v = render($event.detail.value)" :class="v.startsWith(INVALID) ? 'text-rose-600' : ''" x-text="v">{{ $previews['sku_format'] }}</div>
                </div>
            </div>
        </x-card>
    </div>

    {{-- Barcodes & scale --}}
    <div x-show="tab === 'barcodes'" x-cloak class="grid gap-5 xl:grid-cols-2" x-data="scaleTester()">
        <x-card :title="__('In-store barcodes')">
            <x-input name="instore_barcode_prefix" :label="__('In-store barcode prefix')" :value="$s('instore_barcode_prefix', '20')" required inputmode="numeric" pattern="[0-9]{1,7}" class="max-w-xs" :help="__('1–7 digits (default 20). Printed labels for products without a manufacturer barcode start with it. Must differ from the scale prefix.')" x-model="instorePrefix"/>
        </x-card>
        <x-card :title="__('Weighing scale barcodes')">
            <div class="space-y-4">
                <label class="flex items-start gap-2.5 cursor-pointer">
                    <input type="hidden" name="scale_enabled" value="0">
                    <input type="checkbox" name="scale_enabled" value="1" x-model="enabled" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
                    <span><span class="block text-sm font-medium text-ink">{{ __('Scale barcodes enabled') }}</span><span class="block text-xs text-muted">{{ __('Decode barcodes printed by a labelling scale: prefix + PLU + value.') }}</span></span>
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="scale_prefix" :label="__('Scale prefix')" :value="$s('scale_prefix', '21')" required inputmode="numeric" pattern="[0-9]{1,7}" x-model="prefix" :help="__('Digits a scale barcode starts with.')"/>
                    <x-input name="scale_plu_digits" :label="__('PLU digits')" type="number" min="1" :value="$s('scale_plu_digits', 5)" required x-model.number="plu" :help="__('Length of the product (PLU) code.')"/>
                    <x-input name="scale_skip_digits" :label="__('Digits to skip')" type="number" min="0" :value="$s('scale_skip_digits', 0)" required x-model.number="skip" :help="__('Check digit or filler between PLU and value.')"/>
                    <x-input name="scale_value_digits" :label="__('Value digits')" type="number" min="1" :value="$s('scale_value_digits', 5)" required x-model.number="valueDigits"/>
                    <x-input name="scale_value_decimals" :label="__('Value decimals')" type="number" min="0" :value="$s('scale_value_decimals', 3)" required x-model.number="decimals" :help="__('Implied decimal places in the value.')"/>
                    <x-select name="scale_value_type" :label="__('Value is')" :options="['weight' => __('Weight (kg)'), 'price' => __('Total price')]" :value="$s('scale_value_type', 'weight')" x-model="valueType"/>
                </div>
            </div>
        </x-card>
        <x-card :title="__('Test barcode')" class="xl:col-span-2">
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="test_barcode" class="block text-sm font-medium text-ink mb-1">{{ __('Scan or type a barcode') }}</label>
                    <input type="text" id="test_barcode" x-model="test" class="form-input font-mono" placeholder="{{ __('e.g. 2100123012345') }}" inputmode="numeric" autocomplete="off">
                    <p class="text-xs text-muted mt-1">{{ __('Not saved. Layout:') }} <span class="font-mono" x-text="layout()"></span></p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm">
                    <template x-if="!test.trim()"><p class="text-muted">{{ __('Enter a barcode to see how it decodes.') }}</p></template>
                    <template x-if="test.trim() && !result.ok"><p class="text-rose-600" x-text="result.error"></p></template>
                    <template x-if="test.trim() && result.ok">
                        <dl class="grid grid-cols-2 gap-y-1">
                            <dt class="text-muted">{{ __('Prefix') }}</dt><dd class="font-mono" x-text="result.prefix"></dd>
                            <dt class="text-muted">{{ __('PLU') }}</dt><dd class="font-mono font-semibold" x-text="result.plu"></dd>
                            <dt class="text-muted" x-show="skip > 0">{{ __('Skipped') }}</dt><dd class="font-mono" x-show="skip > 0" x-text="result.skipped"></dd>
                            <dt class="text-muted" x-text="valueType === 'price' ? @js(__('Total price')) : @js(__('Weight'))"></dt><dd class="font-mono font-semibold" x-text="result.value + (valueType === 'price' ? ' {{ config('corestock.currency_symbol') }}' : ' kg')"></dd>
                            <dt class="text-muted" x-show="result.rest">{{ __('Trailing') }}</dt><dd class="font-mono" x-show="result.rest" x-text="result.rest + ' ' + @js(__('(check digit / ignored)'))"></dd>
                        </dl>
                    </template>
                </div>
            </div>
        </x-card>
    </div>

    {{-- Updates & registration --}}
    <div x-show="tab === 'updates'" x-cloak class="grid gap-5 xl:grid-cols-2">
        <x-card :title="__('Update check')">
            <div class="space-y-4">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-muted">{{ __('Installed version') }}</dt><dd class="font-medium">{{ $update['version'] }}</dd>
                    <dt class="text-muted">{{ __('Latest version') }}</dt>
                    <dd class="font-medium">
                        @if($update['available'])
                            <a href="{{ $update['available']['url'] }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ $update['available']['version'] }}</a>
                            @if($update['available']['security'])<x-badge tone="danger">{{ __('Security update') }}</x-badge>@endif
                        @elseif($update['checked_at'] && ! $update['error'])
                            {{ __('You are up to date.') }}
                        @else
                            <span class="text-muted">{{ __('Not known yet') }}</span>
                        @endif
                    </dd>
                    <dt class="text-muted">{{ __('Last checked') }}</dt>
                    <dd>{{ $update['checked_at'] ? \Illuminate\Support\Carbon::parse($update['checked_at'])->translatedFormat(\App\Services\Localization::dateTimePattern()) : __('Never') }}</dd>
                </dl>
                @if($update['error'])
                    <p class="rounded-lg bg-amber-50 border border-amber-100 px-3 py-2 text-xs text-amber-800">{{ __('The last check failed: :error', ['error' => $update['error']]) }}</p>
                @endif
                @if($update['server_off'])
                    <p class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 text-xs text-muted">{{ __('The server owner turned the update check off (CORESTOCK_UPDATE_URL is empty).') }}</p>
                @else
                    <x-checkbox name="update_check_enabled" :label="__('Check for new versions once a day')" :checked="$on('update_check_enabled')" :help="__('Shows a notice on the dashboard when a new or security release is out. Nothing else is collected.')"/>
                @endif
                @if($update['enabled'])
                    <button type="submit" form="check-updates-form" class="btn btn-secondary btn-sm">{{ __('Check now') }}</button>
                @endif
            </div>
        </x-card>

        <x-card :title="__('Register this installation (optional)')">
            <div class="space-y-4">
                <p class="text-sm text-muted">{{ __('Tell CodeFoTech who uses CoreStock24 to get release news and security alerts by email. Your contact is sent with the daily update check and is never sold or shared.') }}</p>
                <x-checkbox name="registration_enabled" :label="__('Send our contact details with the update check')" :checked="$on('registration_enabled')"/>
                <x-input name="registration_company" :label="__('Company')" :value="$s('registration_company') ?: $s('company_name')"/>
                <x-input name="registration_email" type="email" :label="__('Email for release and security news')" :value="$s('registration_email')" placeholder="you@company.com"/>
            </div>
        </x-card>

        <x-card :title="__('Exactly what is sent')" class="xl:col-span-2">
            <div class="space-y-3 text-sm">
                <p class="text-muted">{{ __('Once a day this server sends the data below to :url and receives the latest version number. Stock, sales, customers, users and other business data never leave this server.', ['url' => $update['url'] ?: '-']) }}</p>
                <pre dir="ltr" class="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs overflow-x-auto">{{ json_encode($update['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                <p class="text-xs text-muted">{{ __('The installation ID is random and identifies only this installation. The contact block is added only when registration is ticked.') }}
                    <a href="{{ config('corestock.source_url') }}" target="_blank" rel="noopener" class="text-primary hover:underline">{{ __('Read the code that sends it') }}</a></p>
            </div>
        </x-card>
    </div>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary">{{ __('Save settings') }}</button>
        <a href="{{ route('settings.index', ['tab' => $tab]) }}" class="btn btn-ghost">{{ __('Reset') }}</a>
    </div>
</form>
<form id="check-updates-form" method="post" action="{{ route('settings.check-updates') }}" class="hidden">@csrf</form>
@endsection

@push('scripts')
<script>
function settingsPage(initial) {
    return {
        tab: initial,
        show(t) { this.tab = t; history.replaceState(null, '', '?tab=' + t); },
    }
}
// Server-side twin of App\Services\DocumentNumber::render, used for the live preview only.
const INVALID = @js(__('Invalid'));
function render(format) {
    if (!/\{seq(?::\d+)?\}/.test(format)) return INVALID + ': ' + @js(__('must contain {seq}'));
    const d = new Date(), p = n => String(n).padStart(2, '0');
    const Y = String(d.getFullYear()), m = p(d.getMonth() + 1), day = p(d.getDate());
    let out = format.replaceAll('{store}', @js($previewStore->code)).replaceAll('{Ymd}', Y + m + day).replaceAll('{Ym}', Y + m)
        .replaceAll('{Y}', Y).replaceAll('{y}', Y.slice(2)).replaceAll('{m}', m).replaceAll('{d}', day);
    return out.replace(/\{seq(?::(\d+))?\}/g, (_, w) => '1'.padStart(w ? parseInt(w) : 0, '0'));
}
function scaleTester() {
    return {
        enabled: @js($on('scale_enabled')), instorePrefix: @js((string) $s('instore_barcode_prefix', '20')), prefix: @js((string) $s('scale_prefix', '21')),
        plu: @js((int) $s('scale_plu_digits', 5)), skip: @js((int) $s('scale_skip_digits', 0)), valueDigits: @js((int) $s('scale_value_digits', 5)),
        decimals: @js((int) $s('scale_value_decimals', 3)), valueType: @js($s('scale_value_type', 'weight')), test: '',
        layout() { return `${this.prefix} | ` + @js(__('PLU')) + `×${this.plu}` + (this.skip ? ` | ` + @js(__('skip')) + `×${this.skip}` : '') + ` | ` + @js(__('value')) + `×${this.valueDigits} (${this.decimals} ` + @js(__('dp')) + `)`; },
        get result() {
            const code = this.test.replace(/\D/g, '');
            if (!code.startsWith(this.prefix)) return { ok: false, error: @js(__('Does not start with the scale prefix :prefix.')).replace(':prefix', this.prefix) };
            let i = this.prefix.length;
            const plu = code.substr(i, this.plu); i += this.plu;
            const skipped = code.substr(i, this.skip); i += this.skip;
            const raw = code.substr(i, this.valueDigits); i += this.valueDigits;
            if (plu.length < this.plu || raw.length < this.valueDigits) return { ok: false, error: @js(__('Too short: expected at least :count digits.')).replace(':count', this.prefix.length + this.plu + this.skip + this.valueDigits) };
            const value = (parseInt(raw, 10) / Math.pow(10, this.decimals)).toFixed(this.decimals);
            return { ok: true, prefix: this.prefix, plu, skipped, value, rest: code.substr(i) };
        }
    }
}
</script>
@endpush
