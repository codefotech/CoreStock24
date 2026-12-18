<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\StockLevel;
use App\Models\Store;
use App\Models\Supplier;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** M10 - Replenishment alerts: low stock and oversold items (FR-ALR-01..07). */
class AlertController extends Controller
{
    public function lowStock(Request $request)
    {
        [$query, $storeId] = $this->lowStockFiltered($request);

        $kpis = [
            'items' => (clone $query)->count(),
            'out' => (clone $query)->where('stock_levels.on_hand', '<=', 0)->count(),
            'short' => (float) (clone $query)->reorder()->sum(DB::raw('COALESCE(stock_levels.reorder_level_override, products.reorder_level) - stock_levels.on_hand')),
            'no_supplier' => (clone $query)->whereNull('products.preferred_supplier_id')->count(),
        ];

        $levels = $query->paginate(25)->withQueryString();
        $locations = AvailableStockController::mainLocations($levels->getCollection());
        $incoming = AvailableStockController::incomingFor($levels->getCollection());

        return view('stock.alerts.low-stock', compact('levels', 'kpis', 'storeId', 'locations', 'incoming'));
    }

    public function lowStockExport(Request $request)
    {
        [$query] = $this->lowStockFiltered($request);
        $levels = $query->get();
        $locations = AvailableStockController::mainLocations($levels);
        $incoming = AvailableStockController::incomingFor($levels);

        $rows = $levels->map(fn (StockLevel $l) => [
            $l->product->name, $l->variant?->name, $l->variant?->sku ?? $l->product->sku, $l->store->name,
            $locations[$l->product_id.':'.$l->store_id] ?? '',
            (float) $l->on_hand, $l->effectiveReorderLevel(), round((float) $l->on_hand - $l->effectiveReorderLevel(), 4),
            (float) $l->product->reorder_quantity, $incoming[AvailableStockController::key($l)] ?? 0,
            self::suggestedQty($l, $incoming), $l->product->preferredSupplier?->name,
            (float) $l->on_hand <= 0 ? __('Out of stock') : __('Below threshold'),
        ]);

        return CsvExport::stream('low-stock', [__('Product'), __('Variant'), __('SKU'), __('Store'), __('Location'), __('On hand'), __('Reorder at'), __('Deficit'), __('Reorder qty'), __('Incoming'), __('Suggested order'), __('Preferred supplier'), __('Status')], $rows);
    }

    /**
     * Reorder all: one DRAFT purchase per preferred supplier for every low-stock item at the store (FR-ALR-03).
     * Products without a preferred supplier are listed in a warning and skipped.
     */
    public function reorderAll(Request $request)
    {
        $scope = $request->user()->accessibleStoreIds();
        $data = $request->validate(['store_id' => ['required', 'integer', Rule::in($scope)]]);
        $store = Store::findOrFail($data['store_id']);
        if (! $store->is_active) {
            return back()->with('error', __('The store is inactive and accepts no new purchases.'));
        }

        $levels = $this->lowStockBase([$store->id])
            ->with(['product.unit', 'product.purchaseUnit', 'product.preferredSupplier', 'product.taxRule', 'product.category.taxRule', 'variant'])
            ->get();
        $incoming = AvailableStockController::incomingFor($levels);

        $groups = [];
        $missing = [];
        foreach ($levels as $level) {
            $qty = self::suggestedQty($level, $incoming);
            if ($qty <= 0) {
                continue;
            }
            if (! $level->product->preferred_supplier_id) {
                $missing[] = $level->product->name.($level->variant ? ' ('.$level->variant->name.')' : '');

                continue;
            }
            $groups[$level->product->preferred_supplier_id][] = [$level, $qty];
        }

        if (empty($groups)) {
            return back()->with('warning', empty($missing)
                ? __('Nothing to reorder at :store.', ['store' => $store->name])
                : __('No purchases created: none of the low-stock items has a preferred supplier (:items).', ['items' => implode(', ', $missing)]));
        }

        $numbers = [];
        DB::transaction(function () use ($groups, $store, $request, &$numbers) {
            foreach ($groups as $supplierId => $items) {
                $supplier = Supplier::findOrFail($supplierId);
                $purchase = Purchase::create([
                    'number' => DocumentNumber::next('purchase', $store),
                    'supplier_id' => $supplier->id,
                    'store_id' => $store->id,
                    'purchase_date' => today(),
                    'due_date' => today()->addDays((int) $supplier->payment_terms_days),
                    'currency_code' => $supplier->default_currency_code ?: config('corestock.base_currency'),
                    'exchange_rate_to_base' => 1,
                    'status' => 'draft',
                    'notes' => __('Created by "Reorder all" from the low-stock list.'),
                    'created_by' => $request->user()->id,
                ]);

                foreach ($items as [$level, $stockQty]) {
                    $product = $level->product;
                    try {
                        $factor = $product->purchaseUnitFactor();
                    } catch (\InvalidArgumentException) {
                        $factor = 1.0;
                    }
                    $factor = $factor > 0 ? $factor : 1.0;
                    $qty = round($stockQty / $factor, 4);
                    // last_purchase_cost and cost_price are per stock unit; the purchase line is priced per purchase unit.
                    $unitCost = round((float) ($product->last_purchase_cost ?? $product->cost_price) * $factor, 4);
                    $tax = $product->taxRatePercent();
                    $purchase->lines()->create([
                        'product_id' => $product->id,
                        'variant_id' => $level->variant_id,
                        'qty' => $qty,
                        'unit_id' => $product->purchase_unit_id ?? $product->unit_id,
                        'unit_factor' => $factor,
                        'unit_cost' => $unitCost,
                        'discount_percent' => 0,
                        'tax_percent' => $tax,
                        'line_total' => round($qty * $unitCost * (1 + $tax / 100), 4),
                    ]);
                }

                $purchase->load('lines');
                $purchase->recalculateTotals();
                $purchase->save();
                Audit::log('created', $purchase, $purchase->number, null, ['source' => 'reorder_all'], $store->id);
                $numbers[] = $purchase->number;
            }
        });

        $params = ['count' => count($numbers), 'store' => $store->name, 'numbers' => implode(', ', $numbers)];
        $redirect = redirect()->route('purchases.index')
            ->with('success', count($numbers) === 1
                ? __(':count draft purchase created for :store: :numbers. Review and submit them.', $params)
                : __(':count draft purchases created for :store: :numbers. Review and submit them.', $params));
        if ($missing) {
            $redirect->with('warning', __('Skipped (no preferred supplier): :items.', ['items' => implode(', ', $missing)]));
        }

        return $redirect;
    }

    public function oversold(Request $request)
    {
        [$query, $storeId] = $this->oversoldFiltered($request);
        $kpis = [
            'items' => (clone $query)->count(),
            'units' => abs((float) (clone $query)->reorder()->sum('on_hand')),
        ];
        $levels = $query->paginate(25)->withQueryString();

        return view('stock.alerts.oversold', compact('levels', 'kpis', 'storeId'));
    }

    public function oversoldExport(Request $request)
    {
        [$query] = $this->oversoldFiltered($request);
        $rows = $query->get()->map(fn (StockLevel $l) => [
            $l->product->name, $l->variant?->name, $l->variant?->sku ?? $l->product->sku, $l->store->name,
            (float) $l->on_hand, abs((float) $l->on_hand), $l->last_movement_at?->format('Y-m-d H:i'),
        ]);

        return CsvExport::stream('oversold', [__('Product'), __('Variant'), __('SKU'), __('Store'), __('On hand'), __('Oversold by'), __('Last movement')], $rows);
    }

    /** Suggested order qty = max(reorder quantity, reorder at - on hand + incoming) in the stock unit (FR-ALR-02). */
    public static function suggestedQty(StockLevel $level, array $incoming): float
    {
        $in = (float) ($incoming[AvailableStockController::key($level)] ?? 0);
        $need = $level->effectiveReorderLevel() - (float) $level->on_hand + $in;

        return round(max((float) $level->product->reorder_quantity, $need, 0), 4);
    }

    // ---------------------------------------------------------------------------------

    /** Low stock = on hand <= effective reorder level and reorder level > 0 (BR-REP-02), biggest deficit first. */
    private function lowStockBase(array $storeIds): Builder
    {
        return StockLevel::query()
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->whereIn('stock_levels.store_id', $storeIds)
            ->where('products.is_active', true)
            ->whereRaw('COALESCE(stock_levels.reorder_level_override, products.reorder_level) > 0')
            ->whereRaw('stock_levels.on_hand <= COALESCE(stock_levels.reorder_level_override, products.reorder_level)')
            ->select('stock_levels.*')
            ->orderByRaw('(stock_levels.on_hand - COALESCE(stock_levels.reorder_level_override, products.reorder_level)) ASC')
            ->orderBy('products.name');
    }

    private function storeFilter(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $storeId = $request->has('store_id') ? (int) $request->input('store_id') : (int) current_store()?->id;
        if (! in_array($storeId, $scope, true)) {
            $storeId = 0;
        }

        return [$storeId ? [$storeId] : $scope, $storeId];
    }

    private function lowStockFiltered(Request $request): array
    {
        [$storeIds, $storeId] = $this->storeFilter($request);
        $q = trim((string) $request->input('q'));
        $query = $this->lowStockBase($storeIds)
            ->with(['product.unit', 'product.preferredSupplier', 'variant', 'store'])
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('products.name', 'like', "%{$q}%")->orWhere('products.sku', 'like', "%{$q}%")));

        return [$query, $storeId];
    }

    private function oversoldFiltered(Request $request): array
    {
        [$storeIds, $storeId] = $this->storeFilter($request);
        $q = trim((string) $request->input('q'));
        $query = StockLevel::query()
            ->with(['product.unit', 'variant', 'store'])
            ->whereIn('store_id', $storeIds)
            ->where('on_hand', '<', 0)
            ->when($q !== '', fn (Builder $b) => $b->whereHas('product', fn (Builder $p) => $p->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")))
            ->orderBy('on_hand');

        return [$query, $storeId];
    }
}
