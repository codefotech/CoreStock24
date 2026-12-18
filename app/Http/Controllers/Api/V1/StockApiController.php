<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REST API v1 - stock levels, movements and batches (NFR-10). Scoped to the token user's stores (FR-SEC-01). */
class StockApiController extends Controller
{
    public function levels(Request $request): JsonResponse
    {
        $request->validate(['store_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer'], 'sku' => ['nullable', 'string', 'max:60'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $scope = $this->scope($request);
        $canCost = $request->user()->hasPermission('products.update_cost');

        $levels = StockLevel::query()->with(['product', 'variant', 'store'])->whereIn('store_id', $scope)
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('sku'), fn ($q) => $this->whereSku($q, trim($request->sku)))
            ->orderBy('product_id')->orderBy('variant_id')->orderBy('store_id')
            ->paginate($request->integer('per_page') ?: 100)->withQueryString();

        return response()->json([
            'data' => $levels->getCollection()->map(fn ($l) => [
                'product_id' => $l->product_id,
                'variant_id' => $l->variant_id,
                'sku' => $l->variant?->sku ?? $l->product->sku,
                'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : ''),
                'store' => ['id' => $l->store->id, 'code' => $l->store->code, 'name' => $l->store->name],
                'on_hand' => (float) $l->on_hand,
                'reserved' => (float) $l->reserved,
                'available' => $l->available,
                'reorder_level' => $l->effectiveReorderLevel(),
                'is_low' => $l->isLow(),
                'avg_cost' => $canCost ? (float) $l->avg_cost : null,
                'last_movement_at' => $l->last_movement_at?->toIso8601String(),
            ])->values(),
            'meta' => $this->meta($levels),
        ]);
    }

    public function movements(Request $request): JsonResponse
    {
        $request->validate(['store_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer'], 'since' => ['nullable', 'date'], 'type' => ['nullable', 'string', 'in:'.implode(',', array_keys(StockMovement::TYPES))], 'per_page' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $scope = $this->scope($request);
        $canCost = $request->user()->hasPermission('products.update_cost');

        $movements = StockMovement::query()->with(['product', 'variant', 'store', 'batch', 'user'])->whereIn('store_id', $scope)
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('since'), fn ($q) => $q->where('occurred_at', '>=', $request->date('since')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page') ?: 100)->withQueryString();

        return response()->json([
            'data' => $movements->getCollection()->map(fn ($m) => self::transformMovement($m, $canCost))->values(),
            'meta' => $this->meta($movements),
        ]);
    }

    /** Non-archived batches with stock, earliest expiry first (FEFO, BR-EXP-01). */
    public function batches(Request $request): JsonResponse
    {
        $request->validate(['store_id' => ['nullable', 'integer'], 'product_id' => ['nullable', 'integer'], 'variant_id' => ['nullable', 'integer']]);
        $scope = $this->scope($request);
        $canCost = $request->user()->hasPermission('products.update_cost');

        $batches = Batch::query()->with(['product', 'variant', 'store'])->notArchived()->where('on_hand', '>', 0)->whereIn('store_id', $scope)
            ->when($request->filled('product_id'), fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('variant_id'), fn ($q) => $q->where('variant_id', $request->integer('variant_id')))
            ->orderByRaw('expires_at IS NULL, expires_at ASC')->orderBy('received_at')->limit(500)->get();

        return response()->json([
            'data' => $batches->map(fn ($b) => [
                'id' => $b->id,
                'batch_number' => $b->batch_number,
                'product_id' => $b->product_id,
                'variant_id' => $b->variant_id,
                'sku' => $b->variant?->sku ?? $b->product->sku,
                'store' => ['id' => $b->store->id, 'code' => $b->store->code],
                'on_hand' => (float) $b->on_hand,
                'manufactured_at' => $b->manufactured_at?->toDateString(),
                'expires_at' => $b->expires_at?->toDateString(),
                'status' => $b->status(),
                'selling_price' => $b->selling_price !== null ? (float) $b->selling_price : null,
                'mrp' => $b->mrp !== null ? (float) $b->mrp : null,
                'purchase_price' => $canCost && $b->purchase_price !== null ? (float) $b->purchase_price : null,
            ])->values(),
        ]);
    }

    public static function transformMovement(StockMovement $m, bool $canCost): array
    {
        return [
            'id' => $m->id,
            'occurred_at' => $m->occurred_at->toIso8601String(),
            'type' => $m->type,
            'product_id' => $m->product_id,
            'variant_id' => $m->variant_id,
            'sku' => $m->variant?->sku ?? $m->product?->sku,
            'store_id' => $m->store_id,
            'batch' => $m->batch ? ['id' => $m->batch->id, 'batch_number' => $m->batch->batch_number] : null,
            'qty' => (float) $m->qty,
            'balance_after' => (float) $m->balance_after,
            'unit_cost' => $canCost ? (float) $m->unit_cost : null,
            'reference' => ['type' => $m->reference_type, 'id' => $m->reference_id, 'number' => $m->reference_number],
            'reason' => $m->reason,
            'user' => $m->user?->name,
        ];
    }

    // ---------------------------------------------------------------------------------

    /** Store ids the request may read: a requested store must be accessible (403 otherwise). */
    private function scope(Request $request): array
    {
        $user = $request->user();
        $ids = $user->accessibleStoreIds();
        if ($request->filled('store_id')) {
            abort_unless(in_array($request->integer('store_id'), $ids, true), 403, __('You do not have access to this store.'));

            return [$request->integer('store_id')];
        }

        return $ids;
    }

    private function whereSku($query, string $sku)
    {
        $variantIds = ProductVariant::where('sku', $sku)->pluck('id');

        return $query->where(fn ($w) => $w->whereHas('product', fn ($p) => $p->where('sku', $sku))->orWhereIn('variant_id', $variantIds));
    }

    private function meta($paginator): array
    {
        return ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()];
    }
}
