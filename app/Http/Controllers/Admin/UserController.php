<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Users: accounts, role, store assignments and API tokens (SRS 3, FR-SEC-01). */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            ->with(['role', 'stores'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->when($request->filled('role_id'), fn ($q) => $q->where('role_id', $request->role_id))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->status === 'active'))
            ->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function create()
    {
        return $this->form(new User(['is_active' => true]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $storeIds = $this->storeIds($request, $data);
        unset($data['stores'], $data['password_confirmation']);
        $data['current_store_id'] = $this->currentStoreFor($data['current_store_id'] ?? null, $storeIds, $data['role_id']);

        $user = User::create($data);
        $user->stores()->sync($storeIds);
        Audit::log('created', $user, $user->email);

        return redirect()->route('users.index')->with('success', __('User “:name” created.', ['name' => $user->name]));
    }

    public function edit(User $user)
    {
        return $this->form($user);
    }

    public function update(Request $request, User $user)
    {
        // API token actions share the update route (routes are fixed); they are handled before the profile form.
        $action = (string) $request->input('_action', '');
        if ($action === 'create_token') {
            return $this->createToken($request, $user);
        }
        if (str_starts_with($action, 'revoke_token:')) {
            return $this->revokeToken($user, (int) substr($action, strlen('revoke_token:')));
        }

        $data = $this->validated($request, $user);
        $storeIds = $this->storeIds($request, $data);
        unset($data['stores'], $data['password_confirmation']);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        if ($user->id === $request->user()->id && ! ($data['is_active'] ?? true)) {
            return back()->withInput()->with('error', __('You cannot deactivate your own account.'));
        }
        $data['current_store_id'] = $this->currentStoreFor($data['current_store_id'] ?? null, $storeIds, $data['role_id']);

        $before = $user->makeHidden(['password', 'remember_token'])->toArray();
        $before['stores'] = $user->stores()->pluck('code')->all();
        $user->update($data);
        $user->stores()->sync($storeIds);
        $after = $user->fresh()->makeHidden(['password', 'remember_token'])->toArray();
        $after['stores'] = $user->stores()->pluck('code')->all();
        if (array_key_exists('password', $data)) {
            $before['password'] = '********';
            $after['password'] = '(changed)';
        }
        Audit::log('updated', $user, $user->email, $before, $after);

        return redirect()->route('users.index')->with('success', __('User “:name” updated.', ['name' => $user->name]));
    }

    /** A user who has posted stock history is deactivated rather than deleted so the By column stays meaningful (FR-SEC-04). */
    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', __('You cannot delete your own account.'));
        }
        $hasHistory = StockMovement::where('user_id', $user->id)->exists()
            || AuditLog::where('user_id', $user->id)->whereIn('action', ['posted', 'completed', 'received', 'dispatched', 'voided'])->exists();
        if ($hasHistory) {
            $user->update(['is_active' => false]);
            $user->tokens()->delete();
            Audit::log('updated', $user, $user->email, ['is_active' => true], ['is_active' => false]);

            return redirect()->route('users.index')->with('warning', __('“:name” has posted documents, so the account was deactivated instead of deleted. Their history stays attributed to them.', ['name' => $user->name]));
        }
        Audit::log('deleted', $user, $user->email);
        $user->tokens()->delete();
        $user->stores()->detach();
        $user->delete();

        return redirect()->route('users.index')->with('success', __('User deleted.'));
    }

    private function form(User $user)
    {
        return view('admin.users.form', [
            'user' => $user,
            'roles' => Role::orderBy('name')->get(),
            'stores' => Store::orderByDesc('is_default')->orderBy('name')->get(),
            'assigned' => $user->exists ? $user->stores()->pluck('stores.id')->all() : [],
            'tokens' => $user->exists ? $user->tokens()->orderByDesc('created_at')->get() : collect(),
        ]);
    }

    private function createToken(Request $request, User $user)
    {
        $data = $request->validate(['token_name' => ['required', 'string', 'max:100']]);
        $token = $user->createToken($data['token_name']);
        Audit::log('created', $user, 'API token “'.$data['token_name'].'” for '.$user->email);

        return redirect()->route('users.edit', $user)
            ->with('success', __('API token “:name” created. Copy it now, it will not be shown again: :token', ['name' => $data['token_name'], 'token' => $token->plainTextToken]))
            ->with('plain_token', $token->plainTextToken);
    }

    private function revokeToken(User $user, int $tokenId)
    {
        $token = $user->tokens()->whereKey($tokenId)->first();
        if (! $token) {
            return back()->with('error', __('That token no longer exists.'));
        }
        $name = $token->name;
        $token->delete();
        Audit::log('deleted', $user, 'API token “'.$name.'” for '.$user->email);

        return redirect()->route('users.edit', $user)->with('success', __('API token “:name” revoked.', ['name' => $name]));
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:40'],
            'locale' => ['nullable', 'string', Rule::in(array_keys(config('corestock.locales', [])))],
            'currency_code' => ['nullable', 'string', 'size:3', 'exists:currencies,code'],
            'role_id' => ['required', 'exists:roles,id'],
            'stores' => ['nullable', 'array'],
            'stores.*' => ['integer', 'exists:stores,id'],
            'current_store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'is_active' => ['boolean'],
        ]);
    }

    /** Store assignments are ignored when the role already covers every store. */
    private function storeIds(Request $request, array $data): array
    {
        $role = Role::find($data['role_id']);
        if ($role?->all_stores) {
            return [];
        }

        return array_values(array_unique(array_map('intval', $data['stores'] ?? [])));
    }

    private function currentStoreFor(?int $requested, array $storeIds, int|string $roleId): ?int
    {
        $allStores = (bool) Role::find($roleId)?->all_stores;
        if ($requested && ($allStores || in_array($requested, $storeIds, true))) {
            return $requested;
        }
        if ($allStores) {
            return Store::default()?->id;
        }
        $default = Store::default();

        return $default && in_array($default->id, $storeIds, true) ? $default->id : ($storeIds[0] ?? null);
    }
}
