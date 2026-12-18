<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\Documents\CompleteSale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * REST API v1 - sales posted by CorePOS24 or any sales channel (FR-SAL-01, FR-SAL-06).
 * Idempotent on (store, external_ref): re-posting the same receipt returns the existing sale with 200.
 */
class SaleApiController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'store_id' => ['required_without:store_code', 'nullable', 'integer'],
            'store_code' => ['required_without:store_id', 'nullable', 'string', 'max:20'],
            'external_ref' => ['nullable', 'string', 'max:80'],
            'sold_at' => ['nullable', 'date'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.sku' => ['nullable', 'string', 'max:60'],
            'lines.*.barcode' => ['nullable', 'string', 'max:60'],
            'lines.*.variant_id' => ['nullable', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.batch_id' => ['nullable', 'integer'],
        ]);

        $store = ! empty($data['store_id']) ? Store::find($data['store_id']) : Store::where('code', $data['store_code'])->first();
        if (! $store) {
            throw ValidationException::withMessages(['store_id' => __('Unknown store.')]);
        }
        abort_unless($user->canAccessStore($store), 403, __('You do not have access to this store.'));
        abort_unless($user->hasPermission('sales.create'), 403, __('Your token does not carry the :permission permission.', ['permission' => 'sales.create']));

        if (! empty($data['external_ref'])) {
            $existing = Sale::where('store_id', $store->id)->where('external_ref', $data['external_ref'])->first();
            if ($existing) {
                return response()->json(['data' => self::transform($existing, $user->hasPermission('products.update_cost')), 'idempotent' => true], 200);
            }
        }

        $lines = array_map(fn ($line) => self::resolveLine($line), array_values($data['lines']));

        $sale = app(CompleteSale::class)->handle($store, $user, $lines, [
            'external_ref' => $data['external_ref'] ?? null,
            'sold_at' => $data['sold_at'] ?? now(),
            'customer_name' => $data['customer_name'] ?? null,
            'notes' => $data['notes'] ?? null,
            'channel' => 'api',
        ]);

        return response()->json(['data' => self::transform($sale, $user->hasPermission('products.update_cost'))], 201);
    }

    public function show(Request $request, Sale $sale): JsonResponse
    {
        abort_unless($request->user()->canAccessStore($sale->store_id), 403, __('You do not have access to this store.'));

        return response()->json(['data' => self::transform($sale, $request->user()->hasPermission('products.update_cost'))]);
    }

    /** Turn {product_id | sku | barcode, variant_id?} into product_id + variant_id for CompleteSale. */
    public static function resolveLine(array $line): array
    {
        $productId = $line['product_id'] ?? null;
        $variantId = $line['variant_id'] ?? null;
        $code = trim((string) ($line['sku'] ?? $line['barcode'] ?? ''));

        if (! $productId && $code !== '') {
            if ($product = Product::where('sku', $code)->orWhere('barcode', $code)->first()) {
                $productId = $product->id;
            } elseif ($variant = ProductVariant::where('sku', $code)->orWhere('barcode', $code)->first()) {
                $productId = $variant->product_id;
                $variantId = $variant->id;
            }
        }
        if (! $productId || ! Product::whereKey($productId)->exists()) {
            throw ValidationException::withMessages(['lines' => __('Unknown product:ref.', ['ref' => $code !== '' ? " “{$code}”" : ($productId ? " #{$productId}" : '')])]);
        }
        if ($variantId && ! ProductVariant::where('id', $variantId)->where('product_id', $productId)->exists()) {
            throw ValidationException::withMessages(['lines' => __('Variant #:variant does not belong to product #:product.', ['variant' => $variantId, 'product' => $productId])]);
        }

        return [
            'product_id' => (int) $productId,
            'variant_id' => $variantId ? (int) $variantId : null,
            'qty' => $line['qty'],
            'unit_price' => $line['unit_price'] ?? null,
            'discount_percent' => $line['discount_percent'] ?? 0,
            'tax_percent' => $line['tax_percent'] ?? null,
            'batch_id' => $line['batch_id'] ?? null,
        ];
    }

    public static function transform(Sale $sale, bool $canCost): array
    {
        $sale->loadMissing(['store', 'lines.product', 'lines.variant', 'lines.batch', 'refunds']);
        $movements = StockMovement::with(['product', 'variant', 'batch', 'user'])->where('reference_type', 'sale')->where('reference_id', $sale->id)->orderBy('id')->get();

        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'store' => ['id' => $sale->store->id, 'code' => $sale->store->code, 'name' => $sale->store->name],
            'sold_at' => $sale->sold_at->toIso8601String(),
            'customer_name' => $sale->customer_name,
            'channel' => $sale->channel,
            'external_ref' => $sale->external_ref,
            'status' => $sale->status,
            'subtotal' => (float) $sale->subtotal,
            'discount' => (float) $sale->discount,
            'tax' => (float) $sale->tax,
            'total' => (float) $sale->total,
            'cost_total' => $canCost ? (float) $sale->cost_total : null,
            'notes' => $sale->notes,
            'lines' => $sale->lines->map(fn ($l) => [
                'id' => $l->id,
                'product_id' => $l->product_id,
                'variant_id' => $l->variant_id,
                'sku' => $l->variant?->sku ?? $l->product->sku,
                'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : ''),
                'batch' => $l->batch ? ['id' => $l->batch->id, 'batch_number' => $l->batch->batch_number] : null,
                'qty' => (float) $l->qty,
                'unit_price' => (float) $l->unit_price,
                'discount_percent' => (float) $l->discount_percent,
                'tax_percent' => (float) $l->tax_percent,
                'line_total' => (float) $l->line_total,
                'unit_cost' => $canCost ? (float) $l->unit_cost : null,
                'refunded_qty' => (float) $l->refunded_qty,
                'movements' => $movements->where('product_id', $l->product_id)->where('variant_id', $l->variant_id)->map(fn ($m) => StockApiController::transformMovement($m, $canCost))->values(),
            ])->values(),
            'movements' => $movements->map(fn ($m) => StockApiController::transformMovement($m, $canCost))->values(),
            'refunds' => $sale->refunds->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'total' => (float) $r->total, 'status' => $r->status])->values(),
        ];
    }
}
