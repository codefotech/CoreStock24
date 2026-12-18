<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Product;
use App\Services\Audit;
use App\Services\CsvExport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M2 - Brands (FR-CAT-02, FR-CAT-03). Reference implementation for a simple master-data screen. */
class BrandController extends Controller
{
    public function index(Request $request)
    {
        $brands = Brand::query()
            ->withCount('products')
            ->when($request->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$request->q.'%'))
            ->orderBy('name')
            ->paginate(25)->withQueryString();

        return view('catalog.brands.index', compact('brands'));
    }

    public function create()
    {
        return view('catalog.brands.form', ['brand' => new Brand]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $brand = Brand::create($data);
        Audit::log('created', $brand);

        return redirect()->route('brands.index')->with('success', __('Brand “:name” created.', ['name' => $brand->name]));
    }

    public function edit(Brand $brand)
    {
        return view('catalog.brands.form', compact('brand'));
    }

    public function update(Request $request, Brand $brand)
    {
        $before = $brand->toArray();
        $brand->update($this->validated($request, $brand));
        Audit::log('updated', $brand, null, $before, $brand->toArray());

        return redirect()->route('brands.index')->with('success', __('Brand “:name” updated.', ['name' => $brand->name]));
    }

    /** Deleting a brand with products first moves them to another brand or to no brand (FR-CAT-02). */
    public function destroy(Request $request, Brand $brand)
    {
        if ($brand->products()->exists()) {
            $request->validate(['move_to' => ['nullable', 'exists:brands,id', Rule::notIn([$brand->id])]]);
            Product::where('brand_id', $brand->id)->update(['brand_id' => $request->input('move_to') ?: null]);
        }
        Audit::log('deleted', $brand);
        $brand->delete();

        return redirect()->route('brands.index')->with('success', __('Brand deleted.'));
    }

    public function export()
    {
        $rows = Brand::withCount('products')->orderBy('name')->get()
            ->map(fn ($b) => [$b->id, $b->name, $b->products_count]);

        return CsvExport::stream('brands', [__('ID'), __('Name'), __('Products')], $rows);

    }

    private function validated(Request $request, ?Brand $brand = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('brands', 'name')->ignore($brand?->id)],
            'logo' => ['nullable', 'image', 'max:2048'],
        ]);
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store('brands', 'public');
        }
        unset($data['logo']);

        return $data;
    }
}
