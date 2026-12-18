<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\CsvExport;
use App\Services\Documents\RecordSupplierPayment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M14 - Supplier payments (FR-PAY-01..06).
 *
 * FR-PAY-03 (a cash payment is drawn from the open till and blocked when it exceeds the till's cash)
 * is out of scope here: tills/shifts are part of the POS integration, so cash payments are recorded
 * without a till check.
 */
class SupplierPaymentController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->filtered($request);
        $kpi = [
            'total_paid' => (float) (clone $query)->whereNull('voided_at')->sum('amount'),
            'entries' => (clone $query)->count(),
            'suppliers' => (clone $query)->distinct()->count('supplier_id'),
            'unallocated' => (float) (clone $query)->whereNull('voided_at')->sum('unallocated'),
        ];
        $payments = $query->with(['supplier', 'store'])->orderByDesc('payment_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $suppliers = Supplier::orderBy('name')->pluck('name', 'id')->all();

        return view('procurement.supplier-payments.index', compact('payments', 'kpi', 'suppliers'));
    }

    public function create(Request $request)
    {
        $supplierId = $request->integer('supplier_id') ?: null;
        $purchaseId = $request->integer('purchase_id') ?: null;
        $purchase = $purchaseId ? Purchase::find($purchaseId) : null;
        if ($purchase && ! $supplierId) {
            $supplierId = $purchase->supplier_id;
        }

        $suppliers = Supplier::active()->orderBy('name')->get();
        if ($supplierId && ! $suppliers->contains('id', $supplierId)) {
            $extra = Supplier::find($supplierId);
            if ($extra) {
                $suppliers->push($extra);
            }
        }

        return view('procurement.supplier-payments.create', [
            'suppliers' => $suppliers,
            'stores' => accessible_stores()->where('is_active', true),
            'supplierId' => $supplierId,
            'purchase' => $purchase,
            'methods' => SupplierPayment::METHODS,
            'defaultStoreId' => $purchase?->store_id ?: current_store()?->id,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'store_id' => ['required', Rule::in($request->user()->accessibleStoreIds())],
            'payment_date' => ['required', 'date'],
            'method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'reference' => ['nullable', 'string', 'max:80',
                // BR-DOC-07: references are unique per supplier and method.
                Rule::unique('supplier_payments', 'reference')->where('supplier_id', $request->supplier_id)->where('method', $request->method)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string'],
            'mode' => ['required', Rule::in(['auto', 'manual'])],
            'allocations' => ['nullable', 'array'],
            'allocations.*' => ['nullable', 'numeric', 'min:0'],
        ], ['store_id.in' => __('You do not have access to the selected store.')]);

        $supplier = Supplier::findOrFail($data['supplier_id']);
        $auto = $data['mode'] === 'auto';
        $allocations = $auto ? [] : collect($request->input('allocations', []))->map(fn ($v) => (float) $v)->filter(fn ($v) => $v > 0)->all();

        $payment = app(RecordSupplierPayment::class)->handle($supplier, $request->user(), [
            'store_id' => $data['store_id'],
            'payment_date' => $data['payment_date'],
            'method' => $data['method'],
            'reference' => $data['reference'] ?? null,
            'amount' => $data['amount'],
            'notes' => $data['notes'] ?? null,
        ], $allocations, $auto);

        $msg = __('Payment :number of :amount recorded.', ['number' => $payment->number, 'amount' => money($payment->amount)]);
        if ((float) $payment->unallocated > 0) {
            $msg .= ' '.__(':amount is unallocated supplier credit.', ['amount' => money($payment->unallocated)]);
        }

        return redirect()->route('supplier-payments.show', $payment)->with('success', $msg);
    }

    public function show(Request $request, SupplierPayment $supplierPayment)
    {
        abort_unless($request->user()->canAccessStore($supplierPayment->store_id), 403);
        $supplierPayment->load(['supplier', 'store', 'creator', 'allocations.purchase']);

        return view('procurement.supplier-payments.show', ['payment' => $supplierPayment]);
    }

    /** FR-PAY-05: void a payment and reverse its allocations. */
    public function void(Request $request, SupplierPayment $supplierPayment)
    {
        abort_unless($request->user()->canAccessStore($supplierPayment->store_id), 403);
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        app(RecordSupplierPayment::class)->void($supplierPayment, $request->user(), $request->input('reason'));

        return redirect()->route('supplier-payments.show', $supplierPayment)->with('success', __('Payment :number voided and its allocations reversed.', ['number' => $supplierPayment->number]));
    }

    /** JSON list of open purchases for the manual allocation table (FR-PAY-01). */
    public function openPurchases(Request $request, Supplier $supplier)
    {
        $purchases = Purchase::query()
            ->where('supplier_id', $supplier->id)
            ->whereIn('store_id', $request->user()->accessibleStoreIds())
            ->whereIn('status', ['received', 'partially_received', 'partially_paid'])
            ->where('balance', '>', 0)
            ->orderBy('due_date')->orderBy('purchase_date')
            ->get()
            ->map(fn (Purchase $p) => [
                'id' => $p->id,
                'number' => $p->number,
                'purchase_date' => $p->purchase_date?->toDateString(),
                'due_date' => $p->due_date?->toDateString(),
                'overdue' => $p->isOverdue(),
                'total' => round((float) $p->total, 2),
                'balance' => round((float) $p->balance, 2),
            ])->values();

        return response()->json($purchases);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->with(['supplier', 'store'])->orderByDesc('payment_date')->get()->map(fn (SupplierPayment $p) => [
            $p->number, $p->payment_date?->toDateString(), $p->supplier?->name, $p->store?->name, __(SupplierPayment::METHODS[$p->method] ?? $p->method),
            $p->reference, money($p->amount, false), money($p->unallocated, false), $p->isVoided() ? __('Voided') : __('Recorded'), $p->void_reason, $p->notes,
        ]);

        return CsvExport::stream('supplier-payments', [__('Number'), __('Date'), __('Supplier'), __('Store'), __('Method'), __('Reference'), __('Amount'), __('Unallocated'), __('Status'), __('Void reason'), __('Notes')], $rows);
    }

    private function filtered(Request $request)
    {
        return SupplierPayment::query()
            ->whereIn('store_id', $request->user()->accessibleStoreIds())
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->supplier_id))
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->method))
            ->when($request->filled('store_id'), fn ($q) => $q->where('store_id', $request->store_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('payment_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('payment_date', '<=', $request->to))
            ->when($request->status === 'voided', fn ($q) => $q->whereNotNull('voided_at'))
            ->when($request->status === 'recorded', fn ($q) => $q->whereNull('voided_at'))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('number', 'like', $term)->orWhere('reference', 'like', $term));
            });
    }
}
