<?php

namespace App\Http\Controllers\Procurement;

use App\Exceptions\StockException;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\DocumentNumber;
use App\Services\Documents\ReceivePurchase;
use App\Services\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** M12 - Purchases and receiving (FR-PUR-01..07). */
class PurchaseController extends Controller
{
    private const RECEIVED = ['received', 'partially_received', 'partially_paid', 'paid'];

    public function index(Request $request)
    {
        $query = $this->filtered($request);

        $kpi = [
            'total' => (float) (clone $query)->whereNotIn('status', ['draft', 'cancelled'])->sum('total'),
            'count' => (clone $query)->count(),
            'paid' => (float) (clone $query)->whereIn('status', self::RECEIVED)->sum('paid'),
            'outstanding' => (float) (clone $query)->whereIn('status', ['received', 'partially_received', 'partially_paid'])->sum('balance'),
        ];

        $purchases = $query->with(['supplier', 'store'])->orderByDesc('purchase_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $suppliers = Supplier::orderBy('name')->pluck('name', 'id')->all();

        return view('procurement.purchases.index', compact('purchases', 'kpi', 'suppliers'));
    }

    public function create(Request $request)
    {
        $purchase = new Purchase([
            'purchase_date' => today(),
            'currency_code' => \App\Services\Money::base()->code,
            'exchange_rate_to_base' => 1,
            'store_id' => current_store()?->id,
            'supplier_id' => $request->integer('supplier_id') ?: null,
        ]);

        return view('procurement.purchases.form', $this->formData($purchase));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $lines = $data['lines'];
        unset($data['lines'], $data['action'], $data['attachment']);

        $purchase = DB::transaction(function () use ($request, $data, $lines) {
            $store = Store::findOrFail($data['store_id']);
            $data['number'] = DocumentNumber::next('purchase', $store, Carbon::parse($data['purchase_date']));
            $data['status'] = $request->input('action') === 'submit' ? 'submitted' : 'draft';
            $data['created_by'] = $request->user()->id;
            if ($request->hasFile('attachment')) {
                $data['attachment_path'] = $request->file('attachment')->store('purchases', 'public');
            }
            $purchase = Purchase::create($data);
            $purchase->lines()->createMany($lines);
            $purchase->load('lines');
            $purchase->recalculateTotals();
            $purchase->save();
            Audit::log('created', $purchase);
            if ($purchase->status === 'submitted') {
                Audit::log('submitted', $purchase);
            }

            return $purchase;
        });

        return redirect()->route('purchases.show', $purchase)->with('success', $purchase->status === 'submitted' ? __('Purchase :number submitted.', ['number' => $purchase->number]) : __('Purchase :number saved as draft.', ['number' => $purchase->number]));
    }

    public function show(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        $purchase->load(['supplier', 'store', 'creator', 'receiver', 'lines.product', 'lines.variant', 'lines.unit',
            'receipts.receiver', 'receipts.lines.purchaseLine.product', 'allocations.payment', 'returns']);

        return view('procurement.purchases.show', compact('purchase'));
    }

    public function edit(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        if (! $purchase->isEditable()) {
            return redirect()->route('purchases.show', $purchase)->with('error', __('Only draft or submitted purchases can be edited (FR-PUR-05).'));
        }
        $purchase->load('lines.product', 'lines.variant', 'lines.unit');

        return view('procurement.purchases.form', $this->formData($purchase));
    }

    public function update(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        if (! $purchase->isEditable()) {
            throw new StockException(__('Only draft or submitted purchases can be edited.'));
        }
        $data = $this->validated($request);
        $lines = $data['lines'];
        unset($data['lines'], $data['action'], $data['attachment']);

        DB::transaction(function () use ($request, $purchase, $data, $lines) {
            $before = $purchase->toArray();
            if ($request->hasFile('attachment')) {
                if ($purchase->attachment_path) {
                    Storage::disk('public')->delete($purchase->attachment_path);
                }
                $data['attachment_path'] = $request->file('attachment')->store('purchases', 'public');
            }
            if ($request->input('action') === 'submit') {
                $data['status'] = 'submitted';
            }
            $purchase->fill($data);
            $purchase->lines()->delete();
            $purchase->lines()->createMany($lines);
            $purchase->load('lines');
            $purchase->recalculateTotals();
            $purchase->save();
            Audit::log('updated', $purchase, null, $before, $purchase->toArray());
        });

        return redirect()->route('purchases.show', $purchase)->with('success', __('Purchase :number updated.', ['number' => $purchase->number]));
    }

    public function destroy(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        if ($purchase->status !== 'draft') {
            throw new StockException(__('Only draft purchases can be deleted.'));
        }
        if ($purchase->attachment_path) {
            Storage::disk('public')->delete($purchase->attachment_path);
        }
        Audit::log('deleted', $purchase);
        $purchase->delete();

        return redirect()->route('purchases.index')->with('success', __('Draft :number deleted.', ['number' => $purchase->number]));
    }

    public function submit(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        if ($purchase->status !== 'draft') {
            throw new StockException(__('Only drafts can be submitted.'));
        }
        if ($purchase->lines()->count() === 0) {
            throw new StockException(__('Add at least one line before submitting.'));
        }
        $purchase->update(['status' => 'submitted']);
        Audit::log('submitted', $purchase);

        return redirect()->route('purchases.show', $purchase)->with('success', __('Purchase :number submitted.', ['number' => $purchase->number]));
    }

    public function cancel(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        if (! in_array($purchase->status, ['draft', 'submitted'], true)) {
            throw new StockException(__('Only draft or submitted purchases can be cancelled.'));
        }
        $purchase->update(['status' => 'cancelled']);
        Audit::log('cancelled', $purchase);

        return redirect()->route('purchases.show', $purchase)->with('success', __('Purchase :number cancelled.', ['number' => $purchase->number]));
    }

    /** FR-PUR-03 / FR-PUR-04: receive outstanding quantities (partial GRN allowed). */
    public function receiveForm(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        if (! $purchase->canReceive()) {
            return redirect()->route('purchases.show', $purchase)->with('error', __('This purchase cannot be received in its current status.'));
        }
        $purchase->load(['supplier', 'store', 'lines.product', 'lines.variant', 'lines.unit']);
        $hasMarkup = $purchase->lines->contains(fn ($l) => $l->variant_id === null && $l->product->markup_percent !== null);

        return view('procurement.purchases.receive', [
            'purchase' => $purchase,
            'hasMarkup' => $hasMarkup,
            'applyMarkupDefault' => Settings::bool('update_prices_on_receive'),
        ]);
    }

    public function receive(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        $request->validate([
            'received_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'lines' => ['required', 'array'],
            'lines.*' => ['nullable', 'numeric', 'min:0'],
        ]);

        app(ReceivePurchase::class)->handle($purchase, $request->user(), $request->input('lines', []), $request->boolean('apply_markup'), $request->received_date, $request->notes);

        return redirect()->route('purchases.show', $purchase)->with('success', __('Goods received and stock updated.'));
    }

    public function print(Request $request, Purchase $purchase)
    {
        $this->authorizeStore($request, $purchase);
        $purchase->load(['supplier', 'store', 'lines.product', 'lines.variant', 'lines.unit']);

        return view('procurement.purchases.print', ['purchase' => $purchase, 'company' => Settings::get('company_name'), 'companyAddress' => Settings::get('company_address')]);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->with(['supplier', 'store'])->orderByDesc('purchase_date')->get()->map(fn (Purchase $p) => [
            $p->number, $p->supplier?->name, $p->store?->name, $p->purchase_date?->toDateString(), $p->due_date?->toDateString(), $p->supplier_invoice_number,
            $p->currency_code, money($p->subtotal, false), money($p->discount, false), money($p->tax, false), money($p->total, false),
            money($p->paid, false), money($p->returned, false), money($p->balance, false), __(Purchase::STATUSES[$p->status] ?? $p->status), $p->isOverdue() ? __('Yes') : __('No'),
        ]);

        return CsvExport::stream('purchases', [__('Number'), __('Supplier'), __('Store'), __('Date'), __('Due'), __('Supplier invoice'), __('Currency'), __('Subtotal'), __('Discount'), __('Tax'), __('Total'), __('Paid'), __('Returned'), __('Balance'), __('Status'), __('Overdue')], $rows);
    }

    // ---------------------------------------------------------------------------------

    private function filtered(Request $request)
    {
        return Purchase::query()
            ->whereIn('store_id', $request->user()->accessibleStoreIds())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->supplier_id))
            ->when($request->filled('store_id'), fn ($q) => $q->where('store_id', $request->store_id))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('purchase_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('purchase_date', '<=', $request->to))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('number', 'like', $term)->orWhere('supplier_invoice_number', 'like', $term));
            });
    }

    private function authorizeStore(Request $request, Purchase $purchase): void
    {
        abort_unless($request->user()->canAccessStore($purchase->store_id), 403, __('You do not have access to this store.'));
    }

    /** Data for the create/edit form: pickers plus JSON maps used by the Alpine line editor. */
    private function formData(Purchase $purchase): array
    {
        $suppliers = Supplier::active()->orderBy('name')->get();
        if ($purchase->supplier_id && ! $suppliers->contains('id', $purchase->supplier_id)) {
            $suppliers->push(Supplier::find($purchase->supplier_id));   // keep an inactive supplier selectable on an existing draft
        }

        // Every unit, grouped client-side by category: unit options for a line are the units in the
        // stock unit's category and unit_factor = factor_to_base(chosen) / factor_to_base(stock unit).
        $units = Unit::where('is_active', true)->orderByDesc('is_base')->orderBy('name')->get()
            ->map(fn (Unit $u) => ['id' => $u->id, 'code' => $u->code, 'name' => $u->name, 'category_id' => $u->unit_category_id, 'factor' => (float) $u->factor_to_base])
            ->values();

        // Products with a dedicated purchase unit / pack factor (FR-UOM-04): product_id => {unit_id, factor}.
        $purchaseUnits = Product::query()->where(fn ($q) => $q->whereNotNull('purchase_unit_id')->orWhereNotNull('purchase_unit_factor'))
            ->with(['unit', 'purchaseUnit'])->get()
            ->mapWithKeys(fn (Product $p) => [$p->id => ['unit_id' => $p->purchase_unit_id ?: $p->unit_id, 'factor' => $p->purchaseUnitFactor()]]);

        $lines = old('lines');
        if ($lines === null) {
            $lines = $purchase->exists ? $purchase->lines->map(fn ($l) => [
                'product_id' => $l->product_id, 'variant_id' => $l->variant_id,
                'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : ''), 'sku' => $l->variant?->sku ?? $l->product->sku,
                'stock_unit' => $l->product->unit?->code, 'track_batches' => $l->product->tracksBatches() ? 1 : 0,
                'qty' => (float) $l->qty, 'unit_id' => $l->unit_id, 'unit_factor' => (float) $l->unit_factor, 'unit_cost' => (float) $l->unit_cost,
                'discount_percent' => (float) $l->discount_percent, 'tax_percent' => (float) $l->tax_percent,
                'batch_number' => $l->batch_number, 'manufactured_at' => $l->manufactured_at?->toDateString(), 'expires_at' => $l->expires_at?->toDateString(),
                'batch_selling_price' => $l->batch_selling_price, 'batch_mrp' => $l->batch_mrp,
            ])->values()->all() : [];
        } else {
            $lines = array_values($lines);
        }

        return [
            'purchase' => $purchase,
            'suppliers' => $suppliers,
            'supplierTerms' => $suppliers->pluck('payment_terms_days', 'id'),
            'stores' => accessible_stores()->where('is_active', true),
            'units' => $units,
            'purchaseUnits' => $purchaseUnits,
            'lines' => $lines,
        ];
    }

    private function validated(Request $request): array
    {
        $storeIds = $request->user()->accessibleStoreIds();
        $data = $request->validate([
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')],
            'store_id' => ['required', Rule::in($storeIds)],
            'purchase_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:purchase_date'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:60'],
            'currency_code' => ['required', 'string', 'size:3'],
            'exchange_rate_to_base' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,gif,webp,doc,docx,xls,xlsx'],
            'action' => ['nullable', Rule::in(['draft', 'submit'])],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', Rule::exists('products', 'id')],
            'lines.*.variant_id' => ['nullable', Rule::exists('product_variants', 'id')],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_id' => ['nullable', Rule::exists('units', 'id')],
            'lines.*.unit_factor' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:60'],
            'lines.*.manufactured_at' => ['nullable', 'date'],
            'lines.*.expires_at' => ['nullable', 'date'],
            'lines.*.batch_selling_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.batch_mrp' => ['nullable', 'numeric', 'min:0'],
        ], [
            'lines.required' => __('Add at least one line.'),
            'store_id.in' => __('You do not have access to the selected store.'),
        ]);

        $supplier = Supplier::find($data['supplier_id']);
        if (! $supplier->is_active && ! ($request->route('purchase')?->supplier_id === $supplier->id)) {
            throw ValidationException::withMessages(['supplier_id' => __('Inactive suppliers cannot be used on new purchases (BR-DOC-08).')]);
        }
        if (! Store::find($data['store_id'])->is_active) {
            throw ValidationException::withMessages(['store_id' => __('The receiving store is inactive (BR-DOC-08).')]);
        }
        if (empty($data['due_date'])) {
            $data['due_date'] = Carbon::parse($data['purchase_date'])->addDays((int) $supplier->payment_terms_days)->toDateString();   // BR-DOC-05
        }
        $data['currency_code'] = strtoupper($data['currency_code']);

        $products = Product::whereIn('id', collect($data['lines'])->pluck('product_id'))->get()->keyBy('id');
        $lines = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $product = $products[$line['product_id']];
            if (! $product->is_active) {
                throw ValidationException::withMessages(["lines.$i.product_id" => __(':product is inactive and cannot be purchased (BR-DOC-08).', ['product' => $product->name])]);
            }
            if ($product->tracksBatches() && blank($line['batch_number'] ?? null)) {
                throw ValidationException::withMessages(["lines.$i.batch_number" => __(':product is batch-tracked: enter a batch number.', ['product' => $product->name])]);
            }
            if (! empty($line['manufactured_at']) && ! empty($line['expires_at']) && $line['expires_at'] < $line['manufactured_at']) {
                throw ValidationException::withMessages(["lines.$i.expires_at" => __(':product: expiry must be after the manufacturing date.', ['product' => $product->name])]);
            }
            $qty = (float) $line['qty'];
            $cost = (float) $line['unit_cost'];
            $disc = (float) ($line['discount_percent'] ?? 0);
            $tax = (float) ($line['tax_percent'] ?? 0);
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => ($line['variant_id'] ?? null) ?: null,
                'qty' => $qty,
                'unit_id' => ($line['unit_id'] ?? null) ?: $product->unit_id,
                'unit_factor' => (float) $line['unit_factor'],
                'unit_cost' => $cost,
                'discount_percent' => $disc,
                'tax_percent' => $tax,
                'line_total' => round($qty * $cost * (1 - $disc / 100) * (1 + $tax / 100), 4),
                'batch_number' => $product->tracksBatches() ? (($line['batch_number'] ?? null) ?: null) : null,
                'manufactured_at' => $product->tracksBatches() ? (($line['manufactured_at'] ?? null) ?: null) : null,
                'expires_at' => $product->tracksBatches() ? (($line['expires_at'] ?? null) ?: null) : null,
                'batch_selling_price' => $product->tracksBatches() ? (($line['batch_selling_price'] ?? null) ?: null) : null,
                'batch_mrp' => $product->tracksBatches() ? (($line['batch_mrp'] ?? null) ?: null) : null,
            ];
        }
        $data['lines'] = $lines;

        return $data;
    }
}
