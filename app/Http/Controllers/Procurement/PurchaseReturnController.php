<?php

namespace App\Http\Controllers\Procurement;

use App\Exceptions\StockException;
use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\DocumentNumber;
use App\Services\Documents\PostPurchaseReturn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** M13 - Purchase returns (FR-PRT-01..06). */
class PurchaseReturnController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->filtered($request);
        $kpi = [
            'count' => (clone $query)->count(),
            'posted_total' => (float) (clone $query)->where('status', 'posted')->sum('total'),
            'drafts' => (clone $query)->where('status', 'draft')->count(),
        ];
        $returns = $query->with(['purchase', 'supplier', 'store'])->orderByDesc('return_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $suppliers = Supplier::orderBy('name')->pluck('name', 'id')->all();

        return view('procurement.purchase-returns.index', compact('returns', 'kpi', 'suppliers'));
    }

    /** FR-PRT-01: a return starts from a received purchase (?purchase_id=). */
    public function create(Request $request)
    {
        if (! $request->filled('purchase_id')) {
            return redirect()->route('purchases.index', ['status' => 'received'])->with('error', __('Choose a received purchase, then use “Create return”.'));
        }
        $purchase = Purchase::with(['supplier', 'store', 'lines.product', 'lines.variant', 'lines.unit'])->findOrFail($request->purchase_id);
        abort_unless($request->user()->canAccessStore($purchase->store_id), 403);
        if (! $purchase->isReceived()) {
            return redirect()->route('purchases.show', $purchase)->with('error', __('Returns can only be created against received purchases.'));
        }

        return view('procurement.purchase-returns.form', ['purchase' => $purchase, 'return' => new PurchaseReturn(['return_date' => today()])]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'purchase_id' => ['required', 'exists:purchases,id'],
            'return_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.deduct_stock' => ['nullable', 'boolean'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:60'],
        ]);

        $purchase = Purchase::with(['store', 'lines.product.unit'])->findOrFail($request->purchase_id);
        abort_unless($request->user()->canAccessStore($purchase->store_id), 403);
        if (! $purchase->isReceived()) {
            throw new StockException(__('Returns can only be created against received purchases.'));
        }

        $rows = [];
        foreach ($purchase->lines as $line) {
            $input = $request->input("lines.{$line->id}", []);
            $qty = round((float) ($input['qty'] ?? 0), 4);
            if ($qty <= 0) {
                continue;
            }
            $returnable = round($line->receivedStockQty() - (float) $line->returned_qty, 4);
            if ($qty > $returnable + 0.0001) {
                throw ValidationException::withMessages(["lines.{$line->id}.qty" => __(':product: only :qty :unit can still be returned (BR-DOC-03).', ['product' => $line->product->name, 'qty' => qty($returnable), 'unit' => $line->product->unit?->code])]);
            }
            $batch = trim((string) ($input['batch_number'] ?? '')) ?: null;
            if ($line->product->tracksBatches() && ! $batch) {
                throw ValidationException::withMessages(["lines.{$line->id}.batch_number" => __(':product is batch-tracked: name the batch being returned (FR-PRT-05).', ['product' => $line->product->name])]);
            }
            $unitCost = round($line->landedUnitCostBase(), 4);
            $tax = (float) ($input['tax_percent'] ?? $line->tax_percent);
            $rows[] = [
                'purchase_line_id' => $line->id,
                'product_id' => $line->product_id,
                'variant_id' => $line->variant_id,
                'batch_number' => $batch,
                'qty' => $qty,
                'unit_cost' => $unitCost,
                'tax_percent' => $tax,
                'line_total' => round($qty * $unitCost * (1 + $tax / 100), 4),
                'deduct_stock' => (bool) ($input['deduct_stock'] ?? false),
            ];
        }
        if (empty($rows)) {
            throw ValidationException::withMessages(['lines' => __('Enter a return quantity on at least one line.')]);
        }

        $return = DB::transaction(function () use ($request, $purchase, $rows) {
            $return = PurchaseReturn::create([
                'number' => DocumentNumber::next('purchase_return', $purchase->store, now()),
                'purchase_id' => $purchase->id,
                'supplier_id' => $purchase->supplier_id,
                'store_id' => $purchase->store_id,
                'return_date' => $request->return_date,
                'notes' => $request->notes,
                'created_by' => $request->user()->id,
            ]);
            $return->lines()->createMany($rows);
            $return->load('lines');
            $return->recalculateTotals();
            $return->save();
            Audit::log('created', $return);

            return $return;
        });

        return redirect()->route('purchase-returns.show', $return)->with('success', __('Return :number saved as draft. Post it to update stock and the supplier balance.', ['number' => $return->number]));
    }

    public function show(Request $request, PurchaseReturn $purchaseReturn)
    {
        abort_unless($request->user()->canAccessStore($purchaseReturn->store_id), 403);
        $purchaseReturn->load(['purchase', 'supplier', 'store', 'creator', 'poster', 'lines.product.unit', 'lines.variant', 'lines.purchaseLine.unit']);

        return view('procurement.purchase-returns.show', ['return' => $purchaseReturn]);
    }

    /** FR-PRT-03: post the return (stock out for Deduct-stock lines, supplier balance reduced). */
    public function post(Request $request, PurchaseReturn $purchaseReturn)
    {
        abort_unless($request->user()->canAccessStore($purchaseReturn->store_id), 403);
        app(PostPurchaseReturn::class)->handle($purchaseReturn, $request->user());

        return redirect()->route('purchase-returns.show', $purchaseReturn)->with('success', __('Return :number posted.', ['number' => $purchaseReturn->number]));
    }

    public function destroy(Request $request, PurchaseReturn $purchaseReturn)
    {
        abort_unless($request->user()->canAccessStore($purchaseReturn->store_id), 403);
        if (! $purchaseReturn->isDraft()) {
            throw new StockException(__('Posted returns cannot be deleted (BR-STK-03).'));
        }
        Audit::log('deleted', $purchaseReturn);
        $purchaseReturn->delete();

        return redirect()->route('purchase-returns.index')->with('success', __('Draft return :number deleted.', ['number' => $purchaseReturn->number]));
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->with(['purchase', 'supplier', 'store'])->orderByDesc('return_date')->get()->map(fn (PurchaseReturn $r) => [
            $r->number, $r->purchase?->number, $r->supplier?->name, $r->store?->name, $r->return_date?->toDateString(),
            money($r->subtotal, false), money($r->tax, false), money($r->total, false), __(ucfirst($r->status)), $r->posted_at?->toDateTimeString(),
        ]);

        return CsvExport::stream('purchase-returns', [__('Number'), __('Purchase'), __('Supplier'), __('Store'), __('Date'), __('Subtotal'), __('Tax'), __('Total'), __('Status'), __('Posted at')], $rows);
    }

    private function filtered(Request $request)
    {
        return PurchaseReturn::query()
            ->whereIn('store_id', $request->user()->accessibleStoreIds())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->supplier_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('return_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('return_date', '<=', $request->to))
            ->when($request->filled('q'), fn ($q) => $q->where('number', 'like', '%'.$request->q.'%'));
    }
}
