<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** REST API v1 - products (NFR-10). Read-only; cost prices only with products.update_cost. */
class ProductApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'integer'],
            'updated_since' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $products = Product::query()->with(['variants', 'category', 'unit', 'brand'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim($request->q);
                $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%")->orWhere('barcode', $term)
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$term}%")->orWhere('barcode', $term)));
            })
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('updated_since'), fn ($q) => $q->where('updated_at', '>=', $request->date('updated_since')))
            ->when(! $request->boolean('include_inactive'), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->paginate($request->integer('per_page') ?: 50)->withQueryString();

        $canCost = $request->user()->hasPermission('products.update_cost');

        return response()->json([
            'data' => $products->getCollection()->map(fn ($p) => self::transform($p, $canCost))->values(),
            'meta' => ['current_page' => $products->currentPage(), 'last_page' => $products->lastPage(), 'per_page' => $products->perPage(), 'total' => $products->total()],
        ]);
    }

    public function show(Request $request, Product $product): JsonResponse
    {
        $product->load(['variants', 'category', 'unit', 'brand']);

        return response()->json(['data' => self::transform($product, $request->user()->hasPermission('products.update_cost'))]);
    }

    /** Exact SKU or barcode match on products and variants. */
    public function lookup(Request $request, string $code): JsonResponse
    {
        $code = trim($code);
        $canCost = $request->user()->hasPermission('products.update_cost');

        if ($product = Product::query()->with(['variants', 'category', 'unit', 'brand'])->where('sku', $code)->orWhere('barcode', $code)->first()) {
            return response()->json(['data' => self::transform($product, $canCost), 'matched' => ['type' => 'product', 'variant_id' => null]]);
        }
        if ($variant = ProductVariant::query()->with('product.variants', 'product.category', 'product.unit', 'product.brand')->where('sku', $code)->orWhere('barcode', $code)->first()) {
            return response()->json(['data' => self::transform($variant->product, $canCost), 'matched' => ['type' => 'variant', 'variant_id' => $variant->id]]);
        }

        return response()->json(['message' => __('No product or variant has the SKU or barcode “:code”.', ['code' => $code])], 404);
    }

    public static function transform(Product $p, bool $canCost): array
    {
        return [
            'id' => $p->id,
            'type' => $p->type,
            'name' => $p->name,
            'sku' => $p->sku,
            'barcode' => $p->barcode,
            'category' => $p->category ? ['id' => $p->category->id, 'name' => $p->category->name] : null,
            'brand' => $p->brand?->name,
            'unit' => $p->unit ? ['id' => $p->unit->id, 'code' => $p->unit->code, 'name' => $p->unit->name] : null,
            'selling_price' => (float) $p->selling_price,
            'mrp' => $p->mrp !== null ? (float) $p->mrp : null,
            'cost_price' => $canCost ? (float) $p->cost_price : null,
            'tax_percent' => $p->taxRatePercent(),
            'is_tax_inclusive' => (bool) $p->is_tax_inclusive,
            'available_for_sale' => (bool) $p->available_for_sale,
            'track_stock' => (bool) $p->track_stock,
            'track_batches' => (bool) $p->track_batches,
            'track_expiry' => (bool) $p->track_expiry,
            'sold_by_weight' => (bool) $p->sold_by_weight,
            'reorder_level' => (float) $p->reorder_level,
            'is_active' => (bool) $p->is_active,
            'updated_at' => $p->updated_at?->toIso8601String(),
            'variants' => $p->variants->map(fn ($v) => [
                'id' => $v->id,
                'name' => $v->name,
                'sku' => $v->sku,
                'barcode' => $v->barcode,
                'attribute_values' => $v->attribute_values,
                'selling_price' => $v->selling_price !== null ? (float) $v->selling_price : (float) $p->selling_price,
                'cost_price' => $canCost ? ($v->cost_price !== null ? (float) $v->cost_price : (float) $p->cost_price) : null,
                'is_active' => (bool) $v->is_active,
            ])->values(),
        ];
    }
}
