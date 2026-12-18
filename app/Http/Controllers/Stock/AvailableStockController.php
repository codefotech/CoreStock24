<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\ProductLocation;
use App\Models\PurchaseLine;
use App\Models\StockLevel;
use App\Models\StockTransferLine;
use App\Services\Audit;
use App\Services\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M9 - Available stock: the current balance per product x variant x store (FR-LVL-01..05). */
class AvailableStockController extends Controller
{
    public function index(Request $request)
    {
        [$query, $storeId] = $this->filtered($request);

        $kpis = [
            'items' => (clone $query)->count(),
            'units' => (float) (clone $query)->where('stock_levels.on_hand', '>', 0)->sum('stock_levels.on_hand'),
            'value' => (float) (clone $query)->where('stock_levels.on_hand', '>', 0)->sum(DB::raw('stock_levels.on_hand * stock_levels.avg_cost')),  // FR-LVL-04
            'out' => (clone $query)->where('stock_levels.on_hand', '<=', 0)->count(),
        ];

        $levels = $query->paginate(25)->withQueryString();
        $locations = self::mainLocations($levels->getCollection());
        $incoming = self::incomingFor($levels->getCollection());

        return view('stock.available.index', compact('levels', 'kpis', 'storeId', 'locations', 'incoming'));
    }

    /** Inline "reorder at" per store (FR-LVL-03). Blank clears the override so the product level applies again. */
    public function updateReorder(Request $request, StockLevel $level)
    {
        abort_unless($request->user()->canAccessStore($level->store_id), 403);
        $data = $request->validate(['reorder_level_override' => ['nullable', 'numeric', 'min:0']]);
        $raw = $data['reorder_level_override'] ?? null;
        $value = $raw === null || $raw === '' ? null : round((float) $raw, 4);
        $before = $level->reorder_level_override;
        $level->update(['reorder_level_override' => $value]);
        Audit::log('reorder_level', $level, $level->product->name, ['reorder_level_override' => $before], ['reorder_level_override' => $value], $level->store_id);

        $label = $value === null ? __('cleared (product default applies)') : __('set to :value', ['value' => qty($value)]);

        return back()->with('success', __('Reorder level for :product at :store :state.', ['product' => $level->product->name, 'store' => $level->store->name, 'state' => $label]));
    }

    public function export(Request $request)
    {
        [$query] = $this->filtered($request);
        $levels = $query->get();
        $locations = self::mainLocations($levels);
        $incoming = self::incomingFor($levels);
        $showCost = $request->user()->can('products.update_cost');

        $headers = [__('Product'), __('Variant'), __('SKU'), __('Store'), __('Location'), __('On hand'), __('Reserved'), __('Available')];
        if ($showCost) {
            $headers[] = __('Avg cost');
            $headers[] = __('Value');
        }
        array_push($headers, __('Reorder at'), __('Override'), __('Incoming'), __('Status'), __('Last change'));

        $rows = $levels->map(function (StockLevel $l) use ($locations, $incoming, $showCost) {
            $row = [
                $l->product->name, $l->variant?->name, $l->variant?->sku ?? $l->product->sku, $l->store->name,
                $locations[$l->product_id.':'.$l->store_id] ?? '', (float) $l->on_hand, (float) $l->reserved, $l->available,
            ];
            if ($showCost) {
                $row[] = (float) $l->avg_cost;
                $row[] = round((float) $l->on_hand * (float) $l->avg_cost, 2);
            }
            array_push($row, $l->effectiveReorderLevel(), $l->reorder_level_override !== null ? (float) $l->reorder_level_override : '',
                $incoming[self::key($l)] ?? 0, $l->isOversold() ? __('Below zero') : ($l->isLow() ? __('Low') : ((float) $l->on_hand <= 0 ? __('Out of stock') : __('OK'))),
                $l->last_movement_at?->format('Y-m-d H:i'));

            return $row;
        });

        return CsvExport::stream('available-stock', $headers, $rows);
    }

    // ---------------------------------------------------------------------------------

    /** @return array{0: Builder, 1: int} the filtered query and the selected store id (0 = all accessible stores) */
    private function filtered(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $storeId = $request->has('store_id') ? (int) $request->input('store_id') : (int) current_store()?->id;
        if (! in_array($storeId, $scope, true)) {
            $storeId = 0;
        }
        $q = trim((string) $request->input('q'));
        $status = $request->input('status');

        $query = StockLevel::query()
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'stock_levels.variant_id')
            ->select('stock_levels.*')
            ->with(['product.unit', 'variant', 'store'])
            ->whereIn('stock_levels.store_id', $storeId ? [$storeId] : $scope)
            ->when($q !== '', fn (Builder $b) => $b->where(function (Builder $w) use ($q) {
                $w->where('products.name', 'like', "%{$q}%")
                    ->orWhere('products.sku', 'like', "%{$q}%")
                    ->orWhere('products.barcode', $q)
                    ->orWhere('product_variants.name', 'like', "%{$q}%")
                    ->orWhere('product_variants.sku', 'like', "%{$q}%")
                    ->orWhere('product_variants.barcode', $q);
            }))
            ->when($status === 'low', fn (Builder $b) => $b
                ->whereRaw('COALESCE(stock_levels.reorder_level_override, products.reorder_level) > 0')
                ->whereRaw('stock_levels.on_hand <= COALESCE(stock_levels.reorder_level_override, products.reorder_level)'))
            ->when($status === 'out', fn (Builder $b) => $b->where('stock_levels.on_hand', '<=', 0))
            ->when($status === 'negative', fn (Builder $b) => $b->where('stock_levels.on_hand', '<', 0))
            ->when($status === 'in_stock', fn (Builder $b) => $b->where('stock_levels.on_hand', '>', 0))
            ->orderBy('products.name')->orderBy('product_variants.name')->orderBy('stock_levels.store_id');

        return [$query, $storeId];
    }

    /** "product:variant:store" key used by incomingFor(). */
    public static function key($level): string
    {
        return $level->product_id.':'.((int) $level->variant_id).':'.$level->store_id;
    }

    /** Main shelf location label per "product:store" for the given levels (FR-LOC). */
    public static function mainLocations(Collection $levels): array
    {
        if ($levels->isEmpty()) {
            return [];
        }

        return ProductLocation::query()->where('type', 'main')
            ->whereIn('product_id', $levels->pluck('product_id')->unique()->all())
            ->whereIn('store_id', $levels->pluck('store_id')->unique()->all())
            ->get()
            ->keyBy(fn ($l) => $l->product_id.':'.$l->store_id)
            ->map(fn ($l) => $l->label)
            ->all();
    }

    /**
     * Incoming quantity (stock unit) per "product:variant:store": outstanding open-purchase quantity
     * plus in-transit transfer quantity bound for that store (FR-TRF-07, FR-ALR-02).
     */
    public static function incomingFor(Collection $levels): array
    {
        if ($levels->isEmpty()) {
            return [];
        }
        $productIds = $levels->pluck('product_id')->unique()->all();
        $storeIds = $levels->pluck('store_id')->unique()->all();
        $incoming = [];

        $purchases = PurchaseLine::query()
            ->join('purchases', 'purchases.id', '=', 'purchase_lines.purchase_id')
            ->whereIn('purchases.status', ['draft', 'submitted', 'partially_received'])
            ->whereIn('purchases.store_id', $storeIds)
            ->whereIn('purchase_lines.product_id', $productIds)
            ->groupBy('purchase_lines.product_id', 'purchase_lines.variant_id', 'purchases.store_id')
            ->selectRaw('purchase_lines.product_id, purchase_lines.variant_id, purchases.store_id, SUM((purchase_lines.qty - purchase_lines.received_qty) * purchase_lines.unit_factor) as incoming_qty')
            ->get();
        foreach ($purchases as $row) {
            $key = self::key($row);
            $incoming[$key] = ($incoming[$key] ?? 0) + max(0, (float) $row->incoming_qty);
        }

        $transfers = StockTransferLine::query()
            ->join('stock_transfers', 'stock_transfers.id', '=', 'stock_transfer_lines.stock_transfer_id')
            ->where('stock_transfers.status', 'in_transit')
            ->whereIn('stock_transfers.to_store_id', $storeIds)
            ->whereIn('stock_transfer_lines.product_id', $productIds)
            ->groupBy('stock_transfer_lines.product_id', 'stock_transfer_lines.variant_id', 'stock_transfers.to_store_id')
            ->selectRaw('stock_transfer_lines.product_id, stock_transfer_lines.variant_id, stock_transfers.to_store_id as store_id, SUM(stock_transfer_lines.qty) as incoming_qty')
            ->get();
        foreach ($transfers as $row) {
            $key = self::key($row);
            $incoming[$key] = ($incoming[$key] ?? 0) + (float) $row->incoming_qty;
        }

        return $incoming;
    }
}
