@extends('layouts.app')
@section('title', __('Users'))

@section('content')
<x-page-header :title="__('Users')" :subtitle="__('Accounts, roles and the stores each person may work in (FR-SEC-01).')">
    <a href="{{ route('roles.index') }}" class="btn btn-secondary"><x-icon name="shield" class="w-4 h-4"/> {{ __('Roles') }}</a>
    <a href="{{ route('users.create') }}" class="btn btn-primary"><x-icon name="plus" class="w-4 h-4"/> {{ __('New user') }}</a>
</x-page-header>

<x-card :padding="false">
    <div class="px-5 py-4 border-b border-slate-100">
        <x-filter-bar>
            <div class="w-64"><input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Search name, email or phone…') }}" class="form-input"></div>
            <div class="w-48"><select name="role_id" class="form-select">
                <option value="">{{ __('All roles') }}</option>
                @foreach($roles as $id => $name)<option value="{{ $id }}" @selected((string) request('role_id') === (string) $id)>{{ $name }}</option>@endforeach
            </select></div>
            <div class="w-40"><select name="status" class="form-select">
                <option value="">{{ __('All statuses') }}</option>
                <option value="active" @selected(request('status') === 'active')>{{ __('Active') }}</option>
                <option value="inactive" @selected(request('status') === 'inactive')>{{ __('Inactive') }}</option>
            </select></div>
        </x-filter-bar>
    </div>

    @if($users->isEmpty())
        <x-empty-state :title="__('No users match')" :message="__('Try another search or create a user.')" icon="users">
            <a href="{{ route('users.create') }}" class="btn btn-primary">{{ __('New user') }}</a>
        </x-empty-state>
    @else
    <div class="overflow-x-auto">
        <table class="table-list">
            <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Email') }}</th><th>{{ __('Role') }}</th><th>{{ __('Stores') }}</th><th>{{ __('Status') }}</th><th>{{ __('Last login') }}</th><th class="w-28"></th></tr></thead>
            <tbody>
            @foreach($users as $user)
                <tr class="{{ $user->is_active ? '' : 'opacity-60' }}">
                    <td>
                        <div class="flex items-center gap-3">
                            <span class="h-8 w-8 rounded-full bg-primary-50 text-primary flex items-center justify-center text-xs font-bold">{{ strtoupper(substr($user->name, 0, 1)) }}</span>
                            <div>
                                <div class="font-medium">{{ $user->name }} @if($user->id === auth()->id())<span class="text-xs text-muted">{{ __('(you)') }}</span>@endif</div>
                                @if($user->phone)<div class="text-xs text-muted">{{ $user->phone }}</div>@endif
                            </div>
                        </div>
                    </td>
                    <td class="text-sm">{{ $user->email }}</td>
                    <td>@if($user->role)<x-badge tone="{{ in_array('*', $user->role->permissions ?? [], true) ? 'violet' : 'slate' }}">{{ $user->role->name }}</x-badge>@else<span class="text-muted text-xs">{{ __('No role') }}</span>@endif</td>
                    <td>
                        @if($user->role?->all_stores)
                            <x-badge tone="info">{{ __('All stores') }}</x-badge>
                        @elseif($user->stores->isEmpty())
                            <span class="text-xs text-rose-600">{{ __('No store assigned') }}</span>
                        @else
                            <div class="flex flex-wrap gap-1">
                                @foreach($user->stores as $s)<span class="inline-flex rounded-md bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-700" title="{{ $s->name }}">{{ $s->code }}</span>@endforeach
                            </div>
                        @endif
                    </td>
                    <td><x-status-badge :status="$user->is_active ? 'active' : 'inactive'"/></td>
                    <td class="text-sm text-muted whitespace-nowrap" title="{{ $user->last_login_at?->toDayDateTimeString() }}">{{ $user->last_login_at?->diffForHumans() ?? __('Never') }}</td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('users.edit', $user) }}" class="btn btn-sm btn-ghost" title="{{ __('Edit') }}"><x-icon name="pencil" class="w-4 h-4"/></a>
                        @if($user->id !== auth()->id())
                            <x-confirm-button :action="route('users.destroy', $user)" method="DELETE" :confirm="__('Delete “:name”? Users who have posted documents are deactivated instead.', ['name' => $user->name])" class="btn btn-sm btn-ghost text-rose-600" :title="__('Delete')"><x-icon name="trash" class="w-4 h-4"/></x-confirm-button>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
    @endif
</x-card>
@endsection
