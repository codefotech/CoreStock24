<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StorePrice;

/**
 * Price resolution at a store (FR-PRD-04):
 * batch price (batch-wise pricing) -> variant store override -> product store override
 * -> variant default -> product default -> default store's price.
 */
class PriceResolver
{
    public static function sellingPrice(Product $product, ?ProductVariant $variant, Store $store, ?Batch $batch = null): float
    {
        return self::resolve('selling_price', $product, $variant, $store, $batch);
    }

    public static function costPrice(Product $product, ?ProductVariant $variant, Store $store, ?Batch $batch = null): float
    {
        return self::resolve('cost_price', $product, $variant, $store, $batch);
    }

    private static function resolve(string $field, Product $product, ?ProductVariant $variant, Store $store, ?Batch $batch): float
    {
        if ($batch && Settings::pricingMethod() === 'batch') {
            $batchField = $field === 'cost_price' ? 'purchase_price' : $field;
            if ($batch->{$batchField} !== null && (float) $batch->{$batchField} > 0) {
                return (float) $batch->{$batchField};
            }
        }

        $override = StorePrice::query()
            ->where('product_id', $product->id)
            ->where('variant_id', $variant?->id)
            ->where('store_id', $store->id)
            ->value($field);
        if ($override !== null) {
            return (float) $override;
        }

        if ($variant && $variant->{$field} !== null) {
            return (float) $variant->{$field};
        }

        if ($product->{$field} !== null && (float) $product->{$field} > 0) {
            return (float) $product->{$field};
        }

        $default = Store::default();
        if ($default && $default->id !== $store->id) {
            $fallback = StorePrice::query()
                ->where('product_id', $product->id)
                ->where('variant_id', $variant?->id)
                ->where('store_id', $default->id)
                ->value($field);
            if ($fallback !== null) {
                return (float) $fallback;
            }
        }

        return (float) ($product->{$field} ?? 0);
    }
}
