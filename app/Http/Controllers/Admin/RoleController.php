<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Audit;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Roles and the permission matrix (SRS 3.1, 3.2). */
class RoleController extends Controller
{
    /** Permission keys the SRS marks as High risk; the matrix shows a red "High" badge next to them. */
    public const HIGH_RISK = [
        'products.update_cost', 'products.adjust_stock', 'stock_takes.post', 'products.transfer_stock', 'transfers.receive',
        'inventory.sell_expired', 'inventory.sell_below_stock', 'purchases.receive', 'supplier_payments.void', 'returns.void',
        'settings.manage', 'users.manage',
    ];

    public function index(Request $request)
    {
        $roles = Role::query()
            ->withCount('users')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->q.'%'))
            ->orderByDesc('is_system')->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('admin.roles.index', compact('roles'));
    }

    public function create()
    {
        return $this->form(new Role(['permissions' => [], 'all_stores' => false, 'is_system' => false]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $role = Role::create($data + ['is_system' => false]);
        Audit::log('created', $role);

        return redirect()->route('roles.index')->with('success', __('Role “:name” created.', ['name' => $role->name]));
    }

    public function edit(Role $role)
    {
        return $this->form($role);
    }

    public function update(Request $request, Role $role)
    {
        $data = $this->validated($request, $role);
        if ($role->is_system) {
            unset($data['slug']); // system role slugs are referenced by the seeder and templates
        }
        $before = $role->toArray();
        $role->update($data);
        Audit::log('updated', $role, null, $before, $role->fresh()->toArray());

        return redirect()->route('roles.index')->with('success', __('Role “:name” updated.', ['name' => $role->name]));
    }

    public function destroy(Role $role)
    {
        if ($role->is_system) {
            return back()->with('error', __('“:name” is a system role and cannot be deleted.', ['name' => $role->name]));
        }
        if ($role->users()->exists()) {
            return back()->with('error', __('“:name” is still assigned to :count user(s). Move them to another role first.', ['name' => $role->name, 'count' => $role->users()->count()]));
        }
        Audit::log('deleted', $role);
        $role->delete();

        return redirect()->route('roles.index')->with('success', __('Role deleted.'));
    }

    private function form(Role $role)
    {
        return view('admin.roles.form', [
            'role' => $role,
            'groups' => Permissions::groups(),
            'highRisk' => self::HIGH_RISK,
            'usersCount' => $role->exists ? $role->users()->count() : 0,
        ]);
    }

    private function validated(Request $request, ?Role $role = null): array
    {
        if (! $request->filled('slug') || ($role && $role->is_system)) {
            $request->merge(['slug' => $role?->slug ?: Str::slug((string) $request->input('name'), '_')]);
        } else {
            $request->merge(['slug' => Str::slug((string) $request->input('slug'), '_')]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/', Rule::unique('roles', 'slug')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'all_stores' => ['boolean'],
            'everything' => ['boolean'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ]);

        // "Everything (*)" stores the wildcard on its own; otherwise keep the keys in the canonical order.
        $data['permissions'] = $data['everything'] ?? false
            ? ['*']
            : array_values(array_intersect(Permissions::all(), $data['permissions'] ?? []));
        $data['all_stores'] = (bool) ($data['all_stores'] ?? false);
        unset($data['everything']);

        return $data;
    }
}
