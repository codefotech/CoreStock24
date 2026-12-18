<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\TaxRule;
use App\Services\Audit;
use App\Services\CsvExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M2 - Category tree (FR-CAT-01, FR-CAT-02, FR-CAT-03). */
class CategoryController extends Controller
{
    public function index()
    {
        $tree = Category::tree();
        $counts = Product::query()->selectRaw('category_id, COUNT(*) AS c')->whereNotNull('category_id')->groupBy('category_id')->pluck('c', 'category_id');
        $taxRules = TaxRule::query()->pluck('name', 'id');

        // Sibling order per parent, used by the up / down buttons (posted to categories.reorder).
        $siblings = [];
        foreach ($tree as $node) {
            $siblings[$node->parent_id ?? 0][] = $node->id;
        }

        return view('catalog.categories.index', compact('tree', 'counts', 'taxRules', 'siblings'));
    }

    public function create()
    {
        return view('catalog.categories.form', $this->formData(new Category(['sort_order' => 0])));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['name']);
        $category = Category::create($data);
        Audit::log('created', $category);

        return redirect()->route('categories.index')->with('success', __('Category “:name” created.', ['name' => $category->name]));
    }

    public function edit(Category $category)
    {
        return view('catalog.categories.form', $this->formData($category));
    }

    public function update(Request $request, Category $category)
    {
        $before = $category->toArray();
        $data = $this->validated($request, $category);
        if ($data['name'] !== $category->name) {
            $data['slug'] = $this->uniqueSlug($data['name'], $category->id);
        }
        $category->update($data);
        Audit::log('updated', $category, null, $before, $category->toArray());

        return redirect()->route('categories.index')->with('success', __('Category “:name” updated.', ['name' => $category->name]));
    }

    /** Products are moved first (FR-CAT-02); children are re-attached to the deleted node's parent. */
    public function destroy(Request $request, Category $category)
    {
        if ($category->is_system) {
            return redirect()->route('categories.index')->with('error', __('“:name” is a system category and cannot be deleted.', ['name' => $category->name]));
        }
        if ($category->products()->exists()) {
            $request->validate(['move_to' => ['nullable', 'exists:categories,id', Rule::notIn([$category->id])]]);
            Product::where('category_id', $category->id)->update(['category_id' => $request->input('move_to') ?: null]);
        }
        DB::transaction(function () use ($category) {
            Category::where('parent_id', $category->id)->update(['parent_id' => $category->parent_id]);
            $category->delete();
        });
        Audit::log('deleted', $category);

        return redirect()->route('categories.index')->with('success', __('Category deleted.'));
    }

    /** ids[] in the wanted order (siblings of one parent); sort_order is rewritten 1..n. */
    public function reorder(Request $request)
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'exists:categories,id']]);
        foreach (array_values($data['ids']) as $i => $id) {
            Category::where('id', $id)->update(['sort_order' => $i + 1]);
        }

        return redirect()->route('categories.index')->with('success', __('Category order saved.'));
    }

    public function export()
    {
        $counts = Product::query()->selectRaw('category_id, COUNT(*) AS c')->whereNotNull('category_id')->groupBy('category_id')->pluck('c', 'category_id');
        $taxRules = TaxRule::query()->pluck('name', 'id');
        $rows = collect(Category::tree())->map(fn ($c) => [
            $c->id, $c->name, $c->path, $c->parent_id, $c->slug, $c->sort_order,
            $c->tax_rule_id ? ($taxRules[$c->tax_rule_id] ?? '') : '', (int) ($counts[$c->id] ?? 0), (bool) $c->is_system,
        ]);

        return CsvExport::stream('categories', [__('ID'), __('Name'), __('Path'), __('Parent ID'), __('Slug'), __('Sort order'), __('Tax rule'), __('Products'), __('System')], $rows);
    }

    private function formData(Category $category): array
    {
        // The node itself and its descendants cannot be chosen as parent.
        $excluded = $category->exists ? array_merge([$category->id], array_map(fn ($c) => $c->id, Category::tree($category->id))) : [];
        $parents = [];
        foreach (Category::tree() as $node) {
            if (! in_array($node->id, $excluded, true)) {
                $parents[$node->id] = str_repeat('— ', $node->depth).$node->name;
            }
        }

        return [
            'category' => $category,
            'parents' => $parents,
            'taxRules' => TaxRule::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id', Rule::notIn($category ? [$category->id] : [])],
            'tax_rule_id' => ['nullable', 'integer', 'exists:tax_rules,id'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
        if ($category && filled($data['parent_id'] ?? null)) {
            $descendants = array_map(fn ($c) => $c->id, Category::tree($category->id));
            if (in_array((int) $data['parent_id'], $descendants, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => __('A category cannot be moved under one of its own children.')]);

            }
        }
        $data['parent_id'] = ($data['parent_id'] ?? null) ?: null;
        $data['tax_rule_id'] = ($data['tax_rule_id'] ?? null) ?: null;
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $n = 2;
        while (Category::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
