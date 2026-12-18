<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Audit;
use App\Services\CsvExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** M1 - Store / warehouse master (FR-STR-01..05). */
class StoreController extends Controller
{
    public function index(Request $request)
    {
        $stores = $this->filtered($request)->paginate(25)->withQueryString();

        return view('admin.stores.index', compact('stores'));
    }

    public function create()
    {
        return view('admin.stores.form', ['store' => new Store(['country_code' => 'BD', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $makeDefault = (bool) ($data['is_default'] ?? false);
        unset($data['is_default']);
        $data['store_type'] = $request->validate(['store_type' => ['required', Rule::in(array_keys(Store::TYPES))]])['store_type']; // fixed at creation
        $data['discount_threshold_percent'] ??= 0;

        $store = DB::transaction(function () use ($request, $data, $makeDefault) {
            // The very first store is always the default.
            $data['is_default'] = $makeDefault || ! Store::query()->exists();
            if ($data['is_default']) {
                Store::query()->where('is_default', true)->update(['is_default' => false]); // FR-STR-04
            }
            $store = Store::create($data);

            // Let the creator see the store they just made unless their role already covers every store.
            $user = $request->user();
            if (! $user->role?->all_stores) {
                $store->users()->syncWithoutDetaching([$user->id]);
            }

            return $store;
        });
        Audit::log('created', $store, $store->code.' '.$store->name);

        return redirect()->route('stores.index')->with('success', __('Store “:name” created.', ['name' => $store->name]));
    }

    public function edit(Store $store)
    {
        return view('admin.stores.form', compact('store'));
    }

    public function update(Request $request, Store $store)
    {
        $data = $this->validated($request, $store);
        $makeDefault = (bool) ($data['is_default'] ?? false);
        unset($data['is_default']);
        $before = $store->toArray();

        DB::transaction(function () use ($store, $data, $makeDefault) {
            if ($makeDefault && ! $store->is_default) {
                if (! ($data['is_active'] ?? $store->is_active)) {
                    throw new \App\Exceptions\StockException(__('An inactive store cannot be the default store.'));
                }
                Store::query()->where('is_default', true)->where('id', '!=', $store->id)->update(['is_default' => false]); // FR-STR-04
                $data['is_default'] = true;
            }
            // store_type is fixed at creation; is_default cannot be unticked (choose another default instead).
            $store->update($data);
        });
        Audit::log('updated', $store, $store->code.' '.$store->name, $before, $store->fresh()->toArray());

        return redirect()->route('stores.index')->with('success', __('Store “:name” updated.', ['name' => $store->name]));
    }

    /** FR-STR-03: a store with stock or document history can only be deactivated. */
    public function destroy(Store $store)
    {
        if ($store->is_default) {
            return back()->with('error', __('The default store cannot be deleted. Make another store the default first.'));
        }
        if ($store->hasHistory()) {
            return back()->with('error', __('“:name” has stock or document history and cannot be deleted. Deactivate it instead: it keeps its data but accepts no new transactions.', ['name' => $store->name]));
        }
        Audit::log('deleted', $store, $store->code.' '.$store->name);
        $store->users()->detach();
        $store->delete();

        return redirect()->route('stores.index')->with('success', __('Store deleted.'));
    }

    /** FR-STR-04: one default store; the previous default is cleared in the same transaction. */
    public function setDefault(Store $store)
    {
        if (! $store->is_active) {
            return back()->with('error', __('Only an active store can be the default store.'));
        }
        if ($store->is_default) {
            return back()->with('success', __('“:name” is already the default store.', ['name' => $store->name]));
        }
        $previous = Store::default();
        DB::transaction(function () use ($store) {
            Store::query()->where('is_default', true)->update(['is_default' => false]);
            $store->update(['is_default' => true]);
        });
        Audit::log('updated', $store, $store->code.' '.$store->name, ['is_default' => false, 'previous_default' => $previous?->code], ['is_default' => true]);

        return back()->with('success', __('“:name” is now the default store.', ['name' => $store->name]));
    }

    public function toggle(Store $store)
    {
        if ($store->is_active && $store->is_default) {
            return back()->with('error', __('The default store cannot be deactivated. Make another store the default first.'));
        }
        $before = ['is_active' => $store->is_active];
        $store->update(['is_active' => ! $store->is_active]);
        Audit::log('updated', $store, $store->code.' '.$store->name, $before, ['is_active' => $store->is_active]);

        return back()->with('success', $store->is_active ? __('Store “:name” activated.', ['name' => $store->name]) : __('Store “:name” deactivated.', ['name' => $store->name]));
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->get()->map(fn ($s) => [
            $s->code, $s->name, __(Store::TYPES[$s->store_type] ?? $s->store_type), $s->phone, $s->email, $s->address, $s->city, $s->country_code,
            $s->users_count, $s->enforce_shifts, (float) $s->discount_threshold_percent, $s->tax_inclusive_pricing, $s->is_default, $s->is_active ? __('Active') : __('Inactive'),
        ]);

        return CsvExport::stream('stores', [__('Code'), __('Name'), __('Type'), __('Phone'), __('Email'), __('Address'), __('City'), __('Country'), __('Users'), __('Enforce shifts'), __('Discount threshold %'), __('Tax-inclusive'), __('Default'), __('Status')], $rows);
    }

    private function filtered(Request $request)
    {
        return Store::query()
            ->withCount('users')
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('city', 'like', $term));
            })
            ->when($request->filled('store_type'), fn ($q) => $q->where('store_type', $request->store_type))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->status === 'active'))
            ->orderByDesc('is_default')->orderBy('name');
    }

    private function validated(Request $request, ?Store $store = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code'))), 'country_code' => strtoupper(trim((string) $request->input('country_code', 'BD')))]);

        return $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('stores', 'code')->ignore($store?->id)], // FR-STR-02
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'country_code' => ['required', 'string', 'size:2', 'alpha'],
            'enforce_shifts' => ['boolean'],
            'discount_threshold_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_inclusive_pricing' => ['boolean'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ], ['code.regex' => __('The code may only contain letters, digits and dashes.')]);
    }
}
