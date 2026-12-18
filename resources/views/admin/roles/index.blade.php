@extends('layouts.app')
@section('title', __('Roles & permissions'))

@section('content')
<x-page-header :title="__('Roles & permissions')" :subtitle="__('A role is a named set of permissions; every inventory action checks one (SRS 3).')">
    <a href="{{ route('users.index') }}" class="btn btn-secondary"><x-icon name="users" class="w-4 h-4"/> {{ __('Users') }}</a>
    <a href="{{ route('roles.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New role') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-72"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search roles…') }}" class="form-input"></div>
        </x-filter-bar>
    </div>

    @if($roles->isEmpty())
        <x-empty-state :title="__('No roles')" :message="__('Create a role to group permissions.')" icon="shield">
            <a href="{{ route('roles.create') }}" class="btn btn-primary">{{ __('New role') }}</a>
        </x-empty-state>
    @else
    @php($total = count(\App\Support\Permissions::all()))
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Role') }}</th><th>{{ __('Slug') }}</th><th>{{ __('Description') }}</th><th>{{ __('Scope') }}</th><th class="num">{{ __('Permissions') }}</th><th class="num">{{ __('Users') }}</th><th class="w-28"></th></tr></thead>
            <tbody>
            @foreach($roles as $role)
                @php($perms = $role->permissions ?? [])
                @php($everything = in_array('*', $perms, true))
                <tr>
                    <td>
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ $role->name }}</span>
                            @if($role->is_system)<x-badge tone="slate">{{ __('System') }}</x-badge>@endif
                        </div>
                    </td>
                    <td class="font-mono text-xs text-muted">{{ $role->slug }}</td>
                    <td class="text-sm text-muted max-w-xs truncate">{{ $role->description ?: __('—') }}</td>
                    <td>@if($role->all_stores)<x-badge tone="info">{{ __('All stores') }}</x-badge>@else<x-badge tone="slate">{{ __('Assigned stores') }}</x-badge>@endif</td>
                    <td class="num">
                        @if($everything)<x-badge tone="violet">{{ __('Everything') }}</x-badge>@else<span class="tabular-nums">{{ count($perms) }}</span><span class="text-muted text-xs"> / {{ $total }}</span>@endif
                    </td>
                    <td class="num"><a href="{{ route('users.index', ['role_id' => $role->id]) }}" class="text-primary hover:underline">{{ $role->users_count }}</a></td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('roles.edit', $role) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>
                        @if(! $role->is_system && $role->users_count === 0)
                            <x-confirm-button :action="route('roles.destroy', $role)" method="DELETE" :confirm="__('Delete role “:name”?', ['name' => $role->name])" class="btn btn-sm btn-ghost text-rose-600" :title="__('Delete')"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @else
                            <span class="btn btn-sm btn-ghost opacity-40 cursor-not-allowed" title="{{ $role->is_system ? __('System roles cannot be deleted') : __('Roles with users cannot be deleted') }}"><x-icon name="trash" class="w-4 h-4"/></span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $roles->links() }}
    @endif
</x-card>
@endsection
