<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\ProductVariant;
use App\Services\PriceResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M4 - Print labels (FR-LBL-01). */
class LabelController extends Controller
{
    public const SHEETS = [
        '24' => ['label' => '24 per A4 sheet (3 x 8, 70 x 37 mm)', 'cols' => 3, 'rows' => 8],
        '30' => ['label' => '30 per A4 sheet (3 x 10, 70 x 29.7 mm)', 'cols' => 3, 'rows' => 10],
        '40' => ['label' => '40 per A4 sheet (4 x 10, 52.5 x 29.7 mm)', 'cols' => 4, 'rows' => 10],
    ];

    public const ROLLS = [
        '30x20' => [30, 20],
        '40x30' => [40, 30],
        '50x30' => [50, 30],
        '58x40' => [58, 40],
        '100x50' => [100, 50],
    ];

    public const FIELDS = ['name' => 'Product name', 'sku' => 'SKU', 'price' => 'Price', 'barcode' => 'Barcode', 'location' => 'Shelf location'];

    public function index(Request $request)
    {
        $store = current_store();
        $preselected = [];
        if ($request->filled('product_id') && ($product = Product::with('variants')->find($request->product_id))) {
            if ($product->type === 'variant' && $product->variants->isNotEmpty()) {
                foreach ($product->variants->where('is_active', true) as $variant) {
                    $preselected[] = $this->item($product, $variant, $store, 1);
                }
            } else {
                $preselected[] = $this->item($product, null, $store, 1);
            }
        }

        return view('catalog.labels.index', [
            'store' => $store,
            'preselected' => $preselected,
            'sheets' => array_map(fn ($s) => ['label' => __($s['label'])] + $s, self::SHEETS),
            'rolls' => self::ROLLS,
            'fields' => array_map(fn ($label) => __($label), self::FIELDS),

        ]);
    }

    /** Builds the print-ready page: a standalone view (no app layout) with @media print CSS. */
    public function print(Request $request)
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:500'],
            'layout' => ['required', Rule::in(['sheet', 'roll'])],
            'sheet' => ['required_if:layout,sheet', 'nullable', Rule::in(array_keys(self::SHEETS))],
            'roll' => ['required_if:layout,roll', 'nullable', Rule::in(array_merge(array_keys(self::ROLLS), ['custom']))],
            'custom_width' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'custom_height' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'fields' => ['nullable', 'array'],
            'fields.*' => [Rule::in(array_keys(self::FIELDS))],
        ]);

        $store = current_store();
        $fields = array_values($data['fields'] ?? ['name', 'sku', 'price', 'barcode']);
        $labels = [];
        foreach ($data['items'] as $row) {
            $product = Product::find($row['product_id']);
            $variant = filled($row['variant_id'] ?? null) ? ProductVariant::where('product_id', $product->id)->find($row['variant_id']) : null;
            $item = $this->item($product, $variant, $store, (int) $row['qty']);
            for ($i = 0; $i < $item['qty']; $i++) {
                $labels[] = $item;
            }
        }
        if (count($labels) > 2000) {
            $labels = array_slice($labels, 0, 2000);
        }

        if ($data['layout'] === 'sheet') {
            $sheet = self::SHEETS[$data['sheet']];
            $perPage = $sheet['cols'] * $sheet['rows'];
            $pages = array_chunk($labels, $perPage);
            $size = ['cols' => $sheet['cols'], 'rows' => $sheet['rows'], 'width' => 210 / $sheet['cols'], 'height' => 297 / $sheet['rows']];
        } else {
            [$w, $h] = $data['roll'] === 'custom'
                ? [(float) ($data['custom_width'] ?? 50), (float) ($data['custom_height'] ?? 30)]
                : self::ROLLS[$data['roll']];
            $pages = array_map(fn ($l) => [$l], $labels);
            $size = ['cols' => 1, 'rows' => 1, 'width' => $w, 'height' => $h];
        }

        return view('catalog.labels.print', [
            'layout' => $data['layout'],
            'pages' => $pages,
            'size' => $size,
            'fields' => $fields,
            'company' => (string) setting('company_name', 'CoreStock24'),
            'total' => count($labels),
        ]);
    }

    /** One label definition: name, sku, barcode (+ format), price at the current store, main shelf location. */
    private function item(Product $product, ?ProductVariant $variant, $store, int $qty): array
    {
        $code = $variant ? ($variant->barcode ?: $variant->sku) : ($product->barcode ?: $product->sku);
        $location = $store ? ProductLocation::where('product_id', $product->id)->where('store_id', $store->id)->where('type', 'main')->first() : null;

        return [
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'name' => $variant ? "{$product->name} - {$variant->name}" : $product->name,
            'sku' => $variant?->sku ?? $product->sku,
            'barcode' => (string) $code,
            'format' => self::isEan13((string) $code) ? 'EAN13' : 'CODE128',
            'price' => $store ? PriceResolver::sellingPrice($product, $variant, $store) : (float) ($variant?->selling_price ?? $product->selling_price),
            'location' => $location?->label ?? '',
            'qty' => $qty,
        ];
    }

    /** 13 digits with a valid check digit; anything else is printed as CODE128. */
    public static function isEan13(string $code): bool
    {
        if (! preg_match('/^\d{13}$/', $code)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $code[$i] * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10 === (int) $code[12];
    }
}
