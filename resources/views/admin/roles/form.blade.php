@extends('layouts.app')
@section('title', $role->exists ? __('Edit role') : __('New role'))

@php
    $perms = old('permissions', $role->permissions ?? []);
    $everything = (bool) old('everything', in_array('*', $role->permissions ?? [], true));
    $selected = collect($perms)->filter(fn ($p) => $p !== '*')->values();
    $groupKeys = collect($groups)->map(fn ($g) => array_keys($g));
@endphp

@section('content')
<x-page-header :title="$role->exists ? __('Edit role: :name', ['name' => $role->name]) : __('New role')" :back="route('roles.index')"
               :subtitle="$role->exists && $role->is_system ? __('System role: it can be edited but not deleted, and its slug is fixed.') : __('Tick the permissions this role grants. High-risk keys change stock, cost or money.')"/>

<form method="post" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" class="space-y-5"
      x-data="roleForm({ selected: @js($selected), everything: @js($everything), groups: @js($groupKeys), slugLocked: @js($role->exists && $role->is_system) })">
    @csrf
    @if($role->exists) @method('PUT') @endif

    <x-card :title="__('Role')">
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label for="name" class="block text-sm font-medium text-ink mb-1">{{ __('Name') }} <span class="text-rose-500">*</span></label>
                <input type="text" id="name" name="name" value="{{ old('name', $role->name) }}" required maxlength="100" class="form-input {{ $errors->has('name') ? 'is-invalid' : '' }}"
                       @input="if (!slugLocked && !slugTouched) slug = slugify($event.target.value)">
                @error('name')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="slug" class="block text-sm font-medium text-ink mb-1">{{ __('Slug') }}</label>
                <input type="text" id="slug" name="slug" x-model="slug" maxlength="100" class="form-input font-mono {{ $errors->has('slug') ? 'is-invalid' : '' }}"
                       :readonly="slugLocked" @input="slugTouched = true" placeholder="{{ __('auto from name') }}">
                @error('slug')<p class="text-xs text-rose-600 mt-1">{{ $message }}</p>@enderror
                <p class="text-xs text-muted mt-1">{{ $role->exists && $role->is_system ? __('Fixed for system roles.') : __('Lower-case letters, digits and underscores.') }}</p>
            </div>
            <x-input name="description" :label="__('Description')" :value="$role->description" :placeholder="__('What this role is for')"/>
        </div>
        <div class="mt-4 grid gap-3 md:grid-cols-2">
            <x-checkbox name="all_stores" :label="__('All stores')" :checked="$role->all_stores" :help="__('Users with this role see every store; store assignments are ignored.')"/>
            @if($usersCount)
                <p class="text-sm text-muted md:text-right">{{ $usersCount === 1 ? __(':count user holds this role. Changes apply at their next request.', ['count' => $usersCount]) : __(':count users hold this role. Changes apply at their next request.', ['count' => $usersCount]) }}</p>
            @endif
        </div>
    </x-card>

    <x-card :title="__('Permissions')">
        <x-slot:actions>
            <span class="text-xs text-muted" x-show="!everything">{!! __(':count selected', ['count' => '<span x-text="selected.length"></span>']) !!}</span>
            <label class="flex items-center gap-2 cursor-pointer rounded-lg border border-violet-200 bg-violet-50 px-3 py-1.5 text-sm font-semibold text-violet-700">
                <input type="hidden" name="everything" value="0">
                <input type="checkbox" name="everything" value="1" x-model="everything" class="h-4 w-4 rounded border-violet-300 text-violet-600 focus:ring-violet-200">
                {{ __('Everything (*)') }}
            </label>
        </x-slot:actions>

        <div class="rounded-xl bg-violet-50 border border-violet-100 px-4 py-3 text-sm text-violet-800 flex items-start gap-2 mb-4" x-show="everything" x-cloak>
            <x-icon name="shield" class="w-5 h-5 mt-0.5"/>
            <span>{!! __('This role is granted every permission, including ones added in future versions. Stored as :value.', ['value' => '<code>["*"]</code>']) !!}</span>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3" :class="everything ? 'opacity-50 pointer-events-none' : ''">
            @foreach($groups as $group => $keys)
                <div class="rounded-xl border border-slate-200 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-2.5 bg-slate-50 border-b border-slate-100">
                        <span class="font-semibold text-sm">{{ $group }}</span>
                        <label class="flex items-center gap-1.5 text-xs text-muted cursor-pointer">
                            <input type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300 text-primary focus:ring-primary-200"
                                   :checked="groupAll(@js(array_keys($keys)))" :indeterminate="groupSome(@js(array_keys($keys)))"
                                   @change="toggleGroup(@js(array_keys($keys)), $event.target.checked)"> {{ __('All') }}
                        </label>
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach($keys as $key => $label)
                            <label class="flex items-start gap-2.5 px-4 py-2 cursor-pointer hover:bg-slate-50">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" x-model="selected" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary-200">
                                <span class="min-w-0">
                                    <span class="flex items-center gap-1.5 text-sm text-ink">{{ $label }}
                                        @if(in_array($key, $highRisk, true))<span class="inline-flex rounded-full bg-rose-50 text-rose-700 border border-rose-100 px-1.5 text-[10px] font-bold uppercase leading-4">{{ __('High') }}</span>@endif
                                    </span>
                                    <span class="block text-[11px] font-mono text-muted">{{ $key }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        @error('permissions')<p class="text-xs text-rose-600 mt-2">{{ $message }}</p>@enderror
        @error('permissions.*')<p class="text-xs text-rose-600 mt-2">{{ $message }}</p>@enderror
    </x-card>

    <div class="flex items-center gap-2">
        <button type="submit" class="btn btn-primary">{{ $role->exists ? __('Save changes') : __('Create role') }}</button>
        <a href="{{ route('roles.index') }}" class="btn btn-ghost">{{ __('Cancel') }}</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
function roleForm(init) {
    return {
        selected: init.selected, everything: init.everything, groups: init.groups, slugLocked: init.slugLocked,
        slug: @js(old('slug', $role->slug ?? '')), slugTouched: @js(filled(old('slug'))),
        slugify(s) { return s.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, ''); },
        groupAll(keys) { return keys.every(k => this.selected.includes(k)); },
        groupSome(keys) { const n = keys.filter(k => this.selected.includes(k)).length; return n > 0 && n < keys.length; },
        toggleGroup(keys, on) {
            if (on) this.selected = Array.from(new Set([...this.selected, ...keys]));
            else this.selected = this.selected.filter(k => !keys.includes(k));
        }
    }
}
</script>
@endpush
