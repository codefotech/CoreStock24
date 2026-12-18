<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Services\Audit;
use App\Services\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** M8 - Batches and expiry (FR-BAT-08, FR-BAT-10). */
class BatchController extends Controller
{
    public const TABS = ['all' => 'All', 'live' => 'Live', 'expiring_soon' => 'Expiring soon', 'expired' => 'Expired', 'archived' => 'Archived'];

    /** Translated labels for TABS (same keys). */
    public static function tabLabels(): array
    {
        return [
            'all' => __('All'),
            'live' => __('Live'),
            'expiring_soon' => __('Expiring soon'),
            'expired' => __('Expired'),
            'archived' => __('Archived'),
        ];
    }

    public function index(Request $request)
    {
        [$base, $storeId, $tab] = $this->filtered($request);

        $counts = [];
        foreach (array_keys(self::TABS) as $key) {
            $counts[$key] = $this->applyTab(clone $base, $key)->count();
        }

        $batches = $this->applyTab(clone $base, $tab)
            ->with(['product.unit', 'variant', 'store'])
            ->orderByRaw('expires_at IS NULL, expires_at ASC')->orderBy('batch_number')
            ->paginate(25)->withQueryString();
        $locations = AvailableStockController::mainLocations($batches->getCollection());

        return view('stock.batches.index', ['batches' => $batches, 'counts' => $counts, 'tab' => $tab, 'storeId' => $storeId, 'locations' => $locations, 'tabs' => self::tabLabels()]);
    }

    /** Only empty batches can be archived (FR-BAT-10). */
    public function archive(Request $request, Batch $batch)
    {
        abort_unless($request->user()->canAccessStore($batch->store_id), 403);
        if ($batch->archived_at) {
            return back()->with('error', __('Batch :number is already archived.', ['number' => $batch->batch_number]));
        }
        if ((float) $batch->on_hand != 0.0) {
            return back()->with('error', __('Batch :number still has :qty on hand; only empty batches can be archived.', ['number' => $batch->batch_number, 'qty' => qty($batch->on_hand)]));
        }
        $batch->update(['archived_at' => now()]);
        Audit::log('archived', $batch, $batch->batch_number, null, null, $batch->store_id);

        return back()->with('success', __('Batch :number archived.', ['number' => $batch->batch_number]));
    }

    public function export(Request $request)
    {
        [$base, , $tab] = $this->filtered($request);
        $batches = $this->applyTab($base, $tab)->with(['product', 'variant', 'store'])->orderByRaw('expires_at IS NULL, expires_at ASC')->get();
        $locations = AvailableStockController::mainLocations($batches);
        $showCost = $request->user()->can('products.update_cost');
        $labels = self::tabLabels();

        $headers = [__('Product'), __('Variant'), __('SKU'), __('Store'), __('Batch number'), __('Manufactured'), __('Expires'), __('Days left'), __('On hand')];
        if ($showCost) {
            $headers[] = __('Purchase price');
        }
        array_push($headers, __('Selling price'), __('MRP'), __('Status'), __('Location'), __('Received'));

        $rows = $batches->map(function (Batch $b) use ($locations, $showCost, $labels) {
            $row = [
                $b->product->name, $b->variant?->name, $b->variant?->sku ?? $b->product->sku, $b->store->name, $b->batch_number,
                $b->manufactured_at?->toDateString(), $b->expires_at?->toDateString(),
                $b->expires_at ? (int) today()->diffInDays($b->expires_at, false) : '', (float) $b->on_hand,
            ];
            if ($showCost) {
                $row[] = $b->purchase_price !== null ? (float) $b->purchase_price : '';
            }
            array_push($row, $b->selling_price !== null ? (float) $b->selling_price : '', $b->mrp !== null ? (float) $b->mrp : '',
                $labels[$b->status()] ?? $b->status(), $locations[$b->product_id.':'.$b->store_id] ?? '', $b->received_at?->format('Y-m-d H:i'));

            return $row;
        });

        return CsvExport::stream('batches-'.$tab, $headers, $rows);
    }

    /** JSON for batch pickers: non-archived batches with stock, FEFO order (BR-EXP-01). */
    public function lookup(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'store_id' => ['required', 'integer'],
        ]);

        $batches = Batch::query()
            ->where('product_id', $data['product_id'])
            ->where('variant_id', $data['variant_id'] ?? null)
            ->where('store_id', $data['store_id'])
            ->whereNull('archived_at')
            ->where('on_hand', '>', 0)
            ->orderByRaw('expires_at IS NULL, expires_at ASC')->orderBy('received_at')
            ->get()
            ->map(fn (Batch $b) => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'expires_at' => $b->expires_at?->toDateString(),
                'on_hand' => (float) $b->on_hand,
                'status' => $b->status(),
            ])->values();

        return response()->json($batches);
    }

    // ---------------------------------------------------------------------------------

    /** @return array{0: Builder, 1: int, 2: string} */
    private function filtered(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $storeId = $request->has('store_id') ? (int) $request->input('store_id') : (int) current_store()?->id;
        if (! in_array($storeId, $scope, true)) {
            $storeId = 0;
        }
        $tab = (string) $request->input('tab', 'all');
        if (! isset(self::TABS[$tab])) {
            $tab = 'all';
        }
        $q = trim((string) $request->input('q'));

        $base = Batch::query()
            ->whereIn('store_id', $storeId ? [$storeId] : $scope)
            ->when($q !== '', fn (Builder $b) => $b->where(function (Builder $w) use ($q) {
                $w->where('batch_number', 'like', "%{$q}%")
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', $q));
            }));

        return [$base, $storeId, $tab];
    }

    private function applyTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'live' => $query->notArchived()->live(),
            'expiring_soon' => $query->notArchived()->expiringSoon(),
            'expired' => $query->notArchived()->expired(),
            'archived' => $query->whereNotNull('archived_at'),
            default => $query,
        };
    }
}
