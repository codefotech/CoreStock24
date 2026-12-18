<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CsvExport;
use App\Services\Documents\CompleteRefund;
use Illuminate\Http\Request;

/** M15 - Customer refunds against a sale (FR-RFD-01..04). */
class RefundController extends Controller
{
    public function index(Request $request)
    {
        $scope = $this->scope($request);
        $refunds = $this->filtered($request, $scope)->with(['sale', 'store', 'reason', 'user'])
            ->orderByDesc('refunded_at')->orderByDesc('id')->paginate(25)->withQueryString();

        $kpis = [
            'period_total' => $this->filtered($request, $scope)->where('status', 'completed')->sum('total'),
            'period_count' => $this->filtered($request, $scope)->where('status', 'completed')->count(),
            'voided' => $this->filtered($request, $scope)->where('status', 'voided')->count(),
        ];

        if ($request->boolean('export')) {
            $rows = $this->filtered($request, $scope)->with(['sale', 'store', 'reason', 'user'])->orderByDesc('refunded_at')->get()
                ->map(fn ($r) => [$r->number, $r->sale?->number, $r->refunded_at->format('Y-m-d H:i'), $r->store->name, $r->reason?->name,
                    number_format($r->total, 2, '.', ''), $r->status, $r->user?->name]);

            return CsvExport::stream('refunds', [__('Number'), __('Sale'), __('Date'), __('Store'), __('Reason'), __('Total'), __('Status'), __('By')], $rows);
        }

        return view('sales.refunds.index', compact('refunds', 'kpis'));
    }

    public function create(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('returns.create'), 403);
        $sale = Sale::with(['store', 'lines.product', 'lines.variant'])->findOrFail($request->integer('sale_id'));
        abort_unless($user->canAccessStore($sale->store_id), 403);
        $reasons = ReturnReason::active()->get();

        return view('sales.refunds.create', compact('sale', 'reasons'));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('returns.create'), 403);

        $data = $request->validate([
            'sale_id' => ['required', 'exists:sales,id'],
            'reason_id' => ['nullable', 'exists:return_reasons,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.restock' => ['nullable', 'boolean'],
        ]);

        $sale = Sale::with(['store', 'lines'])->findOrFail($data['sale_id']);
        abort_unless($user->canAccessStore($sale->store_id), 403);

        $lines = [];
        $refundTotal = 0.0;
        foreach ($data['lines'] as $saleLineId => $input) {
            $qty = (float) ($input['qty'] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $lines[(int) $saleLineId] = ['qty' => $qty, 'restock' => (bool) ($input['restock'] ?? false)];
            if ($saleLine = $sale->lines->firstWhere('id', (int) $saleLineId)) {
                $unitNet = (float) $saleLine->unit_price * (1 - (float) $saleLine->discount_percent / 100);
                $refundTotal += $qty * $unitNet * (1 + (float) $saleLine->tax_percent / 100);
            }
        }

        // FR-RFD-04: refunds above the store threshold need an extra permission.
        $threshold = (float) $sale->store->discount_threshold_percent;
        if ($threshold > 0 && $refundTotal > (float) $sale->total * $threshold / 100 && ! $user->hasPermission('returns.create_above_threshold')) {
            abort(403, __('This refund (:amount) exceeds :percent% of the sale total. Ask a user with the "Approve refunds above the store threshold" permission.', ['amount' => money($refundTotal), 'percent' => qty($threshold)]));
        }

        $refund = app(CompleteRefund::class)->handle($sale, $user, $lines, $data['reason_id'] ? (int) $data['reason_id'] : null, $data['notes'] ?? null);

        return redirect()->route('refunds.show', $refund)->with('success', __('Refund :number completed.', ['number' => $refund->number]));
    }

    public function show(Request $request, Refund $refund)
    {
        abort_unless($request->user()->canAccessStore($refund->store_id), 403);
        $refund->load(['sale', 'store', 'reason', 'user', 'lines.product', 'lines.variant', 'lines.saleLine']);
        $voider = $refund->voided_by ? User::find($refund->voided_by) : null;
        $movements = StockMovement::with(['product', 'variant', 'batch'])
            ->where('reference_type', 'refund')->where('reference_id', $refund->id)->orderBy('id')->get();

        return view('sales.refunds.show', compact('refund', 'movements', 'voider'));
    }

    public function void(Request $request, Refund $refund)
    {
        abort_unless($request->user()->canAccessStore($refund->store_id), 403);
        app(CompleteRefund::class)->void($refund, $request->user());

        return redirect()->route('refunds.show', $refund)->with('success', __('Refund :number voided; restocked quantities were reversed.', ['number' => $refund->number]));
    }

    // ---------------------------------------------------------------------------------

    private function scope(Request $request): array
    {
        $ids = $request->user()->accessibleStoreIds();
        $storeId = $request->integer('store_id');

        return $storeId && in_array($storeId, $ids, true) ? [$storeId] : $ids;
    }

    private function filtered(Request $request, array $scope)
    {
        return Refund::query()
            ->whereIn('store_id', $scope)
            ->when($request->filled('from'), fn ($q) => $q->whereDate('refunded_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('refunded_at', '<=', $request->to))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim($request->q).'%';
                $q->where(fn ($w) => $w->where('number', 'like', $term)->orWhereHas('sale', fn ($s) => $s->where('number', 'like', $term)));
            });
    }
}
