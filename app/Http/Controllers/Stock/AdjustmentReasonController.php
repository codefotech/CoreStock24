<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentReason;
use App\Models\StockAdjustment;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M5 - Adjustment reason picklist (FR-RSN-01, FR-RSN-02). Managed inline with modals. */
class AdjustmentReasonController extends Controller
{
    public function index()
    {
        $reasons = AdjustmentReason::query()->orderBy('sort_order')->orderBy('name')->get();
        // AdjustmentReason has no adjustments() relation, so count usage with one grouped query.
        $usage = StockAdjustment::query()->whereNotNull('reason_id')
            ->selectRaw('reason_id, COUNT(*) as total, SUM(CASE WHEN status = \'posted\' THEN 1 ELSE 0 END) as posted')
            ->groupBy('reason_id')->get()->keyBy('reason_id');

        return view('stock.adjustment-reasons.index', compact('reasons', 'usage'));
    }

    public function store(Request $request)
    {
        $reason = AdjustmentReason::create($this->validated($request));
        Audit::log('created', $reason, $reason->name);

        return redirect()->route('adjustment-reasons.index')->with('success', __('Reason “:name” created.', ['name' => $reason->name]));
    }

    public function update(Request $request, AdjustmentReason $adjustment_reason)
    {
        $before = $adjustment_reason->toArray();
        $adjustment_reason->update($this->validated($request, $adjustment_reason));
        Audit::log('updated', $adjustment_reason, $adjustment_reason->name, $before, $adjustment_reason->toArray());

        return redirect()->route('adjustment-reasons.index')->with('success', __('Reason “:name” updated.', ['name' => $adjustment_reason->name]));
    }

    /** A reason used on a posted document cannot be deleted, only deactivated (FR-RSN-02). */
    public function destroy(AdjustmentReason $adjustment_reason)
    {
        if ($adjustment_reason->isUsedOnPostedDocument()) {
            return back()->with('error', __('“:name” is used on posted adjustments and cannot be deleted. Deactivate it instead.', ['name' => $adjustment_reason->name]));
        }
        Audit::log('deleted', $adjustment_reason, $adjustment_reason->name);
        $adjustment_reason->delete();

        return redirect()->route('adjustment-reasons.index')->with('success', __('Reason deleted.'));
    }

    private function validated(Request $request, ?AdjustmentReason $reason = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_\-]+$/i', Rule::unique('adjustment_reasons', 'code')->ignore($reason?->id)],
            'name' => ['required', 'string', 'max:120'],
            'direction' => ['required', 'in:in,out,both'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ], ['code.regex' => __('The code may only contain letters, numbers, dashes and underscores.')]);

        $data['code'] = strtolower($data['code']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }
}
