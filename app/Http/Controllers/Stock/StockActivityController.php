<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\StockMovement;
use App\Services\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** M9 - Stock activity: the read-only ledger of every quantity change (FR-LED-01..04). */
class StockActivityController extends Controller
{
    /** Translated labels for StockMovement::TYPES (same keys). */
    public static function typeLabels(): array
    {
        return [
            'opening' => __('Opening'),
            'adjustment' => __('Adjustment'),
            'purchase' => __('Purchase'),
            'purchase_return' => __('Purchase return'),
            'sale' => __('Sale'),
            'return' => __('Return'),
            'transfer_out' => __('Transfer out'),
            'transfer_in' => __('Transfer in'),
        ];
    }

    public function index(Request $request)
    {
        [$query, $storeId] = $this->filtered($request);

        $totals = (clone $query)->reorder()
            ->selectRaw('COUNT(*) as movements, COALESCE(SUM(CASE WHEN qty > 0 THEN qty ELSE 0 END), 0) as units_in, COALESCE(SUM(CASE WHEN qty < 0 THEN -qty ELSE 0 END), 0) as units_out')
            ->first();

        $movements = $query->paginate(25)->withQueryString();

        return view('stock.activity.index', [
            'movements' => $movements,
            'totals' => $totals,
            'storeId' => $storeId,
            'types' => self::typeLabels() + StockMovement::TYPES,
        ]);
    }

    public function export(Request $request)
    {
        [$query] = $this->filtered($request);
        $showCost = $request->user()->can('products.update_cost');
        $types = self::typeLabels();

        $headers = [__('Time'), __('Product'), __('Variant'), __('SKU'), __('Store'), __('Batch'), __('Type'), __('Qty'), __('Balance after')];
        if ($showCost) {
            $headers[] = __('Unit cost');
        }
        array_push($headers, __('Reference'), __('Reason'), __('User'));

        $rows = $query->lazy()->map(function (StockMovement $m) use ($showCost, $types) {
            $row = [
                $m->occurred_at->format('Y-m-d H:i:s'), $m->product->name, $m->variant?->name, $m->variant?->sku ?? $m->product->sku,
                $m->store->name, $m->batch?->batch_number, $types[$m->type] ?? $m->typeLabel(), (float) $m->qty, (float) $m->balance_after,
            ];
            if ($showCost) {
                $row[] = (float) $m->unit_cost;
            }
            array_push($row, $m->reference_number, $m->reason, $m->user?->name);

            return $row;
        });

        return CsvExport::stream('stock-activity', $headers, $rows);
    }

    /** @return array{0: Builder, 1: int} */
    private function filtered(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $storeId = $request->has('store_id') ? (int) $request->input('store_id') : (int) current_store()?->id;
        if (! in_array($storeId, $scope, true)) {
            $storeId = 0;
        }
        $q = trim((string) $request->input('q'));

        $query = StockMovement::query()
            ->with(['product', 'variant', 'store', 'batch', 'user'])
            ->whereIn('store_id', $storeId ? [$storeId] : $scope)
            ->when($request->filled('type') && isset(StockMovement::TYPES[$request->type]), fn (Builder $b) => $b->where('type', $request->type))
            ->when($request->filled('from'), fn (Builder $b) => $b->where('occurred_at', '>=', $request->date('from')->startOfDay()))
            ->when($request->filled('to'), fn (Builder $b) => $b->where('occurred_at', '<=', $request->date('to')->endOfDay()))
            ->when($q !== '', fn (Builder $b) => $b->where(function (Builder $w) use ($q) {
                $w->where('reference_number', 'like', "%{$q}%")
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', $q))
                    ->orWhereHas('variant', fn (Builder $v) => $v->where('sku', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"));
            }))
            ->orderByDesc('occurred_at')->orderByDesc('id');

        return [$query, $storeId];
    }
}
