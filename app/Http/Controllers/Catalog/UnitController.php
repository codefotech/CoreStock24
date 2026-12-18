<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** M3 - Units of measure (FR-UOM-01 .. FR-UOM-05). One page: categories as cards, units inline. */
class UnitController extends Controller
{
    public function index()
    {
        $categories = UnitCategory::with('units')->orderBy('name')->get();
        $inUse = Unit::query()->get()->filter(fn ($u) => $u->isInUse())->pluck('id')->all();

        return view('catalog.units.index', compact('categories', 'inUse'));
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash', 'unique:unit_categories,code'],
            'name' => ['required', 'string', 'max:120'],
        ]);
        $data['code'] = strtolower($data['code']);
        $category = UnitCategory::create($data);
        Audit::log('created', $category);

        return redirect()->route('units.index')->with('success', __('Measurement category “:name” created. Now add its base unit.', ['name' => $category->name]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $unit = DB::transaction(function () use ($data) {
            $this->applyBase($data);

            return Unit::create($data);
        });
        Audit::log('created', $unit);

        return redirect()->route('units.index')->with('success', __('Unit “:name” created.', ['name' => $unit->name]));
    }

    public function update(Request $request, Unit $unit)
    {
        $before = $unit->toArray();
        $data = $this->validated($request, $unit);
        DB::transaction(function () use ($unit, $data) {
            $this->applyBase($data, $unit);
            $unit->update($data);
        });
        Audit::log('updated', $unit, null, $before, $unit->toArray());

        return redirect()->route('units.index')->with('success', __('Unit “:name” updated.', ['name' => $unit->name]));
    }

    /** FR-UOM-05: a unit used by any product cannot be deleted. */
    public function destroy(Unit $unit)
    {
        if ($unit->isInUse()) {
            return redirect()->route('units.index')->with('error', __('“:name” is used by products and cannot be deleted. Deactivate it instead.', ['name' => $unit->name]));
        }
        if ($unit->is_base && Unit::where('unit_category_id', $unit->unit_category_id)->where('id', '!=', $unit->id)->exists()) {
            return redirect()->route('units.index')->with('error', __('Choose another base unit for this category before deleting it.'));
        }
        Audit::log('deleted', $unit);
        $unit->delete();

        return redirect()->route('units.index')->with('success', __('Unit deleted.'));

    }

    private function validated(Request $request, ?Unit $unit = null): array
    {
        $data = $request->validate([
            'unit_category_id' => ['required', 'integer', 'exists:unit_categories,id'],
            'code' => ['required', 'string', 'max:20', Rule::unique('units', 'code')->ignore($unit?->id)],
            'name' => ['required', 'string', 'max:120'],
            'factor_to_base' => ['required', 'numeric', 'gt:0'],
            'is_base' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_base'] = (bool) ($data['is_base'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }

    /** A category has exactly one base unit with factor 1; the first unit of a category becomes base automatically. */
    private function applyBase(array &$data, ?Unit $unit = null): void
    {
        $others = Unit::where('unit_category_id', $data['unit_category_id'])->when($unit, fn ($q) => $q->where('id', '!=', $unit->id));
        if (! $others->clone()->exists()) {
            $data['is_base'] = true;
        }
        if ($data['is_base']) {
            $data['factor_to_base'] = 1;
            $others->clone()->update(['is_base' => false]);
        } elseif ($unit && $unit->is_base && $unit->unit_category_id === (int) $data['unit_category_id']) {
            // Un-flagging the only base unit is not allowed: keep it base.
            $data['is_base'] = true;
            $data['factor_to_base'] = 1;
        }
    }
}
