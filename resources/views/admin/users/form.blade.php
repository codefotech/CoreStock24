@extends('layouts.app')
@section('title', $user->exists ? __('Edit user') : __('New user'))

@php
    $allStoreRoles = $roles->filter(fn ($r) => $r->all_stores)->pluck('id')->map(fn ($id) => (string) $id)->values();
    $selectedRole = (string) old('role_id', $user->role_id ?? '');
    $selectedStores = collect(old('stores', $assigned))->map(fn ($id) => (string) $id)->values();
    $storeNames = $stores->mapWithKeys(fn ($s) => [(string) $s->id => $s->name.' ('.$s->code.')']);
@endphp

@section('content')
<x-page-header :title="$user->exists ? __('Edit user: :name', ['name' => $user->name]) : __('New user')" :back="route('users.index')"/>

<div class="grid gap-5 xl:grid-cols-3">
<form method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="space-y-5 xl:col-span-2"
      x-data="userForm({
          allStoreRoles: @js($allStoreRoles),
          roleId: @js($selectedRole),
          stores: @js($selectedStores),
          storeNames: @js($storeNames),
          currentStoreId: @js((string) old('current_store_id', $user->current_store_id ?? '')),
      })">
    @csrf
    @if($user->exists) @method('PUT') @endif

    <x-card :title="__('Account')">
        <div class="grid gap-4 md:grid-cols-2">
            <x-input name="name" :label="__('Full name')" :value="$user->name" required/>
            <x-input name="email" :label="__('Email')" type="email" :value="$user->email" required :help="__('Used to sign in; must be unique.')"/>
            <x-input name="password" :label="__('Password')" type="password" :required="! $user->exists" autocomplete="new-password" :help="$user->exists ? __('Leave blank to keep the current password. Min 8 characters.') : __('Min 8 characters.')"/>
            <x-input name="password_confirmation" :label="__('Confirm password')" type="password" :required="! $user->exists" autocomplete="new-password"/>
            <x-input name="phone" :label="__('Phone')" :value="$user->phone"/>
            <x-select name="locale" :label="__('Language')" :value="$user->locale" :placeholder="__('— Company default (:name) —', ['name' => \App\Services\Localization::locales()[setting('default_locale', 'en')]['native'] ?? 'English'])" :options="collect(\App\Services\Localization::locales())->map(fn ($m) => $m['native'].' ('.$m['name'].')')->all()"/>
            <x-select name="currency_code" :label="__('Display currency')" :value="$user->currency_code" :placeholder="__('— Base currency (:code) —', ['code' => \App\Services\Money::base()->code])" :options="\App\Models\Currency::active()->orderBy('code')->get()->mapWithKeys(fn ($c) => [$c->code => $c->code.' · '.$c->name])->all()" :help="__('Amounts are converted from the base currency for display only.')"/>
            <div class="md:pt-6">
                <x-checkbox name="is_active" :label="__('Active')" :checked="$user->exists ? $user->is_active : true" :help="__('Inactive users cannot sign in or use API tokens.')"/>
            </div>
        </div>
    </x-card>

    <x-card :title="__('Role and store access')">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="role_id" class="block text-sm font-medium text-ink mb-1">{{ __('Role') }} <span class="text-rose-500">*</span></label>
                <select id="role_id" name="role_id" x-model="roleId" class="form-select {{ $errors->has('role_id') ? 'is-invalid' : '' }}" required>
                    <option value="">{{ __('— Choose a role —') }}</option>
                    @foreach($roles as $role)
                        <option value="{{ $role->id }}">{{ $role->name }}@if($role->all_stores) · {{ __('all stores') }} @endif</option>
                    @endforeach
                </select>
                @error('role_id')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                <p class="text-xs text-muted mt-1">{{ __('Permissions come from the role.') }} <a href="{{ route('roles.index') }}" class="text-primary hover:underline">{{ __('Manage roles') }}</a></p>
            </div>
            <div>
                <label for="current_store_id" class="block text-sm font-medium text-ink mb-1">{{ __('Working store') }}</label>
                <select id="current_store_id" name="current_store_id" x-model="currentStoreId" class="form-select">
                    <option value="">{{ __('— Default store —') }}</option>
                    <template x-for="id in storeChoices()" :key="id">
                        <option :value="id" x-text="storeNames[id]" :selected="id === currentStoreId"></option>
                    </template>
                </select>
                <p class="text-xs text-muted mt-1">{{ __('The store the user starts in after signing in.') }}</p>
            </div>
        </div>

        <div class="mt-5" x-show="!allStores" x-cloak>
            <div class="flex items-center justify-between mb-2">
                <span class="block text-sm font-medium text-ink">{{ __('Assigned stores') }} <span class="text-rose-500">*</span></span>
                <span class="text-xs text-muted">{!! __(':selected of :total selected', ['selected' => '<span x-text="stores.length"></span>', 'total' => $stores->count()]) !!} ·
                    <button type="button" class="text-primary hover:underline" @click="stores = Object.keys(storeNames)">{{ __('all') }}</button> ·
                    <button type="button" class="text-primary hover:underline" @click="stores = []">{{ __('none') }}</button></span>
            </div>
            @if($stores->isEmpty())
                <p class="text-sm text-rose-600">{{ __('No stores exist yet.') }} <a href="{{ route('stores.create') }}" class="underline">{{ __('Create one first.') }}</a></p>
            @endif
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($stores as $s)
                    <label class="flex items-start gap-2.5 rounded-xl border border-slate-200 px-3 py-2.5 cursor-pointer hover:border-primary-200" :class="stores.includes('{{ $s->id }}') ? 'border-primary-300 bg-primary-50' : ''">
                        <input type="checkbox" name="stores[]" value="{{ $s->id }}" x-model="stores" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
                        <span>
                            <span class="block text-sm font-medium text-ink">{{ $s->name }} @if($s->is_default)<x-badge tone="success" class="ml-1">{{ __('Default') }}</x-badge>@endif</span>
                            <span class="block text-xs text-muted font-mono">{{ $s->code }}@if(! $s->is_active) · {{ __('inactive') }} @endif</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @error('stores')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            <p class="text-xs text-muted mt-2">{{ __('Lists, forms and reports are filtered to these stores (FR-SEC-01).') }}</p>
        </div>
        <div class="mt-5 rounded-xl bg-sky-50 border border-sky-100 px-4 py-3 text-sm text-sky-800 flex items-start gap-2" x-show="allStores" x-cloak>
            <x-icon name="info" class="w-5 h-5 mt-0.5"/>
            <span>{{ __('This role sees every store, so store assignments are not needed and will be ignored.') }}</span>
        </div>
    </x-card>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary">{{ $user->exists ? __('Save changes') : __('Create user') }}</button>
        <a href="{{ route('users.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>

@if($user->exists)
<div class="space-y-5">
    <x-card :title="__('API tokens')">
        <x-slot:actions><x-badge tone="slate">{{ __('Sanctum') }}</x-badge></x-slot:actions>
        <p class="text-sm text-muted">{!! __('Tokens let a sales channel (CorePOS24, e-commerce) call the REST API as this user with :header. The token is shown once, right after it is created.', ['header' => '<code class="text-xs">Authorization: Bearer …</code>']) !!}</p>

        @if(session('plain_token'))
            <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3">
                <div class="text-xs font-semibold text-emerald-800 mb-1">{{ __('New token (copy it now)') }}</div>
                <div x-data="{ copied: false }" class="flex items-center gap-2">
                    <input type="text" readonly value="{{ session('plain_token') }}" class="form-input font-mono text-xs" x-ref="tok" @focus="$refs.tok.select()">
                    <button type="button" class="btn btn-sm btn-secondary" @click="navigator.clipboard.writeText($refs.tok.value).then(() => copied = true)"><span x-text="copied ? @js(__('Copied')) : @js(__('Copy'))"></span></button>
                </div>
            </div>
        @endif

        <div class="mt-4 divide-y divide-slate-100">
            @forelse($tokens as $token)
                <div class="py-2.5 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-sm font-medium truncate">{{ $token->name }}</div>
                        <div class="text-xs text-muted">{{ __('Created :date', ['date' => $token->created_at?->translatedFormat(\App\Services\Localization::datePattern())]) }} · {{ $token->last_used_at ? __('last used :time', ['time' => $token->last_used_at->diffForHumans()]) : __('never used') }}</div>
                    </div>
                    <form method="post" action="{{ route('users.update', $user) }}" onsubmit="return confirm(@js(__('Revoke this token? Clients using it will stop working.')));">
                        @csrf @method('PUT')
                        <input type="hidden" name="_action" value="revoke_token:{{ $token->id }}">
                        <button class="btn btn-sm btn-danger">{{ __('Revoke') }}</button>
                    </form>
                </div>
            @empty
                <p class="py-3 text-sm text-muted">{{ __('No tokens yet.') }}</p>
            @endforelse
        </div>

        <form method="post" action="{{ route('users.update', $user) }}" class="mt-4 flex items-end gap-2">
            @csrf @method('PUT')
            <input type="hidden" name="_action" value="create_token">
            <div class="flex-1">
                <label for="token_name" class="block text-sm font-medium text-ink mb-1">{{ __('New token name') }}</label>
                <input type="text" id="token_name" name="token_name" value="{{ old('token_name') }}" placeholder="{{ __('e.g. CorePOS24 counter 1') }}" class="form-input {{ $errors->has('token_name') ? 'is-invalid' : '' }}" required maxlength="100">
                @error('token_name')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-secondary"><x-icon name="plus" class="w-4 h-4"/> {{ __('Create token') }}</button>
        </form>
    </x-card>

    <x-card :title="__('Details')">
        <dl class="text-sm space-y-2">
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Created') }}</dt><dd>{{ $user->created_at?->translatedFormat(\App\Services\Localization::datePattern()) }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Last login') }}</dt><dd>{{ $user->last_login_at?->toDayDateTimeString() ?? __('Never') }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('Audit entries') }}</dt><dd><a href="{{ route('audit-log.index', ['user_id' => $user->id]) }}" class="text-primary hover:underline">{{ __('View activity') }}</a></dd></div>
        </dl>
    </x-card>
</div>
@endif
</div>
@endsection

@push('scripts')
<script>
function userForm(init) {
    return {
        allStoreRoles: init.allStoreRoles, roleId: init.roleId, stores: init.stores, storeNames: init.storeNames, currentStoreId: init.currentStoreId,
        get allStores() { return this.allStoreRoles.includes(String(this.roleId)); },
        storeChoices() { return this.allStores ? Object.keys(this.storeNames) : this.stores; },
        init() {
            this.$watch('stores', () => { if (!this.allStores && !this.stores.includes(this.currentStoreId)) this.currentStoreId = ''; });
        }
    }
}
</script>
@endpush
