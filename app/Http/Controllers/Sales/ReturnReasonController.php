<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\ReturnReason;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M15 - Return reasons (FR-RFD-03). Inline add / edit on a single screen. */
class ReturnReasonController extends Controller
{
    public function index()
    {
        $reasons = ReturnReason::query()
            ->addSelect(['*', 'refunds_count' => Refund::selectRaw('COUNT(*)')->whereColumn('reason_id', 'return_reasons.id')])
            ->orderBy('sort_order')->orderBy('name')->get();

        return view('sales.return-reasons.index', compact('reasons'));
    }

    public function store(Request $request)
    {
        $reason = ReturnReason::create($this->validated($request));
        Audit::log('created', $reason);

        return redirect()->route('return-reasons.index')->with('success', __('Return reason “:name” added.', ['name' => $reason->name]));
    }

    public function update(Request $request, ReturnReason $return_reason)
    {
        $before = $return_reason->toArray();
        $return_reason->update($this->validated($request, $return_reason));
        Audit::log('updated', $return_reason, null, $before, $return_reason->toArray());

        return redirect()->route('return-reasons.index')->with('success', __('Return reason “:name” updated.', ['name' => $return_reason->name]));
    }

    public function destroy(ReturnReason $return_reason)
    {
        if (Refund::where('reason_id', $return_reason->id)->exists()) {
            return redirect()->route('return-reasons.index')->with('error', __('“:name” is used by refunds and cannot be deleted. Deactivate it instead.', ['name' => $return_reason->name]));
        }
        Audit::log('deleted', $return_reason);
        $return_reason->delete();

        return redirect()->route('return-reasons.index')->with('success', __('Return reason deleted.'));
    }

    private function validated(Request $request, ?ReturnReason $reason = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_\-]+$/', Rule::unique('return_reasons', 'code')->ignore($reason?->id)],
            'name' => ['required', 'string', 'max:255'],
            'restocks_by_default' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], ['code.regex' => __('The code may only contain lowercase letters, digits, dashes and underscores.')]);

        return [
            'code' => $data['code'],
            'name' => $data['name'],
            'restocks_by_default' => $request->boolean('restocks_by_default'),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
