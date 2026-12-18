<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\TaxRule;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M2 - Tax rules applied to products or inherited from categories. */
class TaxRuleController extends Controller
{
    public function index()
    {
        $rules = TaxRule::query()->orderBy('name')->get();
        $productCounts = Product::query()->selectRaw('tax_rule_id, COUNT(*) AS c')->whereNotNull('tax_rule_id')->groupBy('tax_rule_id')->pluck('c', 'tax_rule_id');
        $categoryCounts = Category::query()->selectRaw('tax_rule_id, COUNT(*) AS c')->whereNotNull('tax_rule_id')->groupBy('tax_rule_id')->pluck('c', 'tax_rule_id');

        return view('catalog.tax-rules.index', compact('rules', 'productCounts', 'categoryCounts'));
    }

    public function store(Request $request)
    {
        $rule = TaxRule::create($this->validated($request));
        Audit::log('created', $rule);

        return redirect()->route('tax-rules.index')->with('success', __('Tax rule “:name” created.', ['name' => $rule->name]));
    }

    public function update(Request $request, TaxRule $tax_rule)
    {
        $before = $tax_rule->toArray();
        $tax_rule->update($this->validated($request, $tax_rule));
        Audit::log('updated', $tax_rule, null, $before, $tax_rule->toArray());

        return redirect()->route('tax-rules.index')->with('success', __('Tax rule “:name” updated.', ['name' => $tax_rule->name]));
    }

    public function destroy(TaxRule $tax_rule)
    {
        $used = Product::where('tax_rule_id', $tax_rule->id)->exists() || Category::where('tax_rule_id', $tax_rule->id)->exists();
        if ($used) {
            return redirect()->route('tax-rules.index')->with('error', __('“:name” is used by products or categories and cannot be deleted. Deactivate it instead.', ['name' => $tax_rule->name]));
        }
        Audit::log('deleted', $tax_rule);
        $tax_rule->delete();

        return redirect()->route('tax-rules.index')->with('success', __('Tax rule deleted.'));

    }

    private function validated(Request $request, ?TaxRule $rule = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('tax_rules', 'name')->ignore($rule?->id)],
            'rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }
}
