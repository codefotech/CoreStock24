<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\KitComponent;
use App\Models\NumberSequence;
use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StorePrice;
use App\Models\Supplier;
use App\Models\TaxRule;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\DocumentNumber;
use App\Services\PriceResolver;
use App\Services\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** M2 - Products (FR-PRD-01 .. FR-PRD-11), per-store prices (FR-PRD-04) and shelf locations (FR-LOC-02). */
class ProductController extends Controller
{
    private const BULK_ACTIONS = ['set_location', 'clear_location', 'deactivate', 'activate', 'delete'];

    private const IMPORT_COLUMNS = ['name', 'sku', 'barcode', 'category', 'brand', 'unit', 'selling_price', 'cost_price', 'reorder_level', 'reorder_quantity', 'track_stock'];

    // ------------------------------------------------------------------ list / export

    public function index(Request $request)
    {
        $store = current_store();
        $products = $this->filtered($request, $store)->paginate(25)->withQueryString();

        return view('catalog.products.index', [
            'products' => $products,
            'view' => $request->get('view') === 'grid' ? 'grid' : 'table',
            'store' => $store,
            'categories' => Category::tree(),
            'brands' => Brand::orderBy('name')->pluck('name', 'id')->all(),
            'stores' => accessible_stores(),
            'locationFields' => Settings::locationFields(),
        ]);
    }

    public function export(Request $request)
    {
        $canCost = $request->user()->can('products.update_cost');
        $headers = [__('Name'), __('SKU'), __('Barcode'), __('Type'), __('Category'), __('Brand'), __('Unit'), __('Selling price')];
        if ($canCost) {
            $headers[] = __('Cost price');
        }
        array_push($headers, __('Reorder level'), __('Active'));

        $rows = $this->filtered($request, current_store())->get()->map(function (Product $p) use ($canCost) {
            $row = [$p->name, $p->sku, $p->barcode, Product::TYPES[$p->type] ?? $p->type, $p->category?->name, $p->brand?->name,
                $p->unit?->code, number_format((float) $p->selling_price, 2, '.', '')];
            if ($canCost) {
                $row[] = number_format((float) $p->cost_price, 2, '.', '');
            }
            $row[] = qty($p->reorder_level);
            $row[] = (bool) $p->is_active;

            return $row;
        });

        return CsvExport::stream('products', $headers, $rows);
    }

    /** The filtered list query shared by index and export (FR-PRD-09). */
    private function filtered(Request $request, ?Store $store)
    {
        $storeId = $store?->id ?? 0;

        return Product::query()
            ->with(['category', 'brand', 'unit'])
            ->withSum(['stockLevels as on_hand' => fn ($q) => $q->where('store_id', $storeId)], 'on_hand')
            ->when($request->filled('category_id'), function ($q) use ($request) {
                $root = (int) $request->category_id;
                $ids = array_merge([$root], array_map(fn ($c) => $c->id, Category::tree($root)));
                $q->whereIn('category_id', $ids);
            })
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->brand_id))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->type))
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->featured === '1', fn ($q) => $q->where('is_featured', true))
            ->when($request->has_location === 'yes', fn ($q) => $q->whereHas('locations', fn ($l) => $l->where('store_id', $storeId)->where('type', 'main')))
            ->when($request->has_location === 'no', fn ($q) => $q->whereDoesntHave('locations', fn ($l) => $l->where('store_id', $storeId)->where('type', 'main')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', "%{$term}%")
                        ->orWhere('sku', 'like', "%{$term}%")
                        ->orWhere('barcode', 'like', "%{$term}%")
                        ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%"));
                });
            })
            ->orderBy('name');
    }

    /** Bulk actions from the list: set/clear main location at a store, deactivate, delete (FR-PRD-09). */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(self::BULK_ACTIONS)],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:products,id'],
            'store_id' => ['nullable', 'integer', 'exists:stores,id'],
            'aisle' => ['nullable', 'string', 'max:30'],
            'rack' => ['nullable', 'string', 'max:30'],
            'shelf' => ['nullable', 'string', 'max:30'],
            'bin' => ['nullable', 'string', 'max:30'],
        ]);

        abort_if($data['action'] === 'delete' && ! $request->user()->can('products.delete'), 403);

        $storeId = (int) ($data['store_id'] ?? current_store()?->id);
        if (in_array($data['action'], ['set_location', 'clear_location']) && ! $request->user()->canAccessStore($storeId)) {
            abort(403, __('You cannot edit locations at that store.'));
        }

        $products = Product::whereIn('id', $data['ids'])->get();
        $count = $products->count();
        $deactivated = 0;

        DB::transaction(function () use ($data, $products, $storeId, &$deactivated) {
            foreach ($products as $product) {
                switch ($data['action']) {
                    case 'set_location':
                        ProductLocation::updateOrCreate(
                            ['product_id' => $product->id, 'store_id' => $storeId, 'type' => 'main'],
                            ['aisle' => $data['aisle'] ?? null, 'rack' => $data['rack'] ?? null, 'shelf' => $data['shelf'] ?? null, 'bin' => $data['bin'] ?? null]
                        );
                        break;
                    case 'clear_location':
                        ProductLocation::where('product_id', $product->id)->where('store_id', $storeId)->where('type', 'main')->delete();
                        break;
                    case 'deactivate':
                        $product->update(['is_active' => false]);
                        Audit::log('deactivated', $product);
                        break;
                    case 'activate':
                        $product->update(['is_active' => true]);
                        Audit::log('activated', $product);
                        break;
                    case 'delete':
                        if (! $this->hardDelete($product)) {
                            $deactivated++;
                        }
                        break;
                }
            }
        });

        $message = match ($data['action']) {
            'set_location' => __('Shelf location set on :count products.', ['count' => $count]),
            'clear_location' => __('Shelf location cleared on :count products.', ['count' => $count]),
            'deactivate' => __(':count products deactivated.', ['count' => $count]),
            'activate' => __(':count products activated.', ['count' => $count]),
            'delete' => $deactivated
                ? __(':deleted products deleted, :deactivated with stock or history were deactivated instead.', ['deleted' => $count - $deactivated, 'deactivated' => $deactivated])
                : __(':deleted products deleted.', ['deleted' => $count - $deactivated]),
        };

        // Back to the list (filters live in the referer) or to the show page the action came from.
        return redirect()->to(url()->previous() ?: route('products.index'))->with('success', $message);
    }

    // ------------------------------------------------------------------ create / edit

    public function create()
    {
        $product = new Product([
            'type' => 'simple', 'track_stock' => true, 'available_for_sale' => true, 'is_active' => true,
            'selling_price' => 0, 'cost_price' => 0, 'reorder_level' => 0, 'reorder_quantity' => 0,
        ]);

        return view('catalog.products.form', $this->formData($product));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $product = DB::transaction(function () use ($request, $data) {
            $attrs = $data['attrs'];
            if (blank($attrs['sku'] ?? null)) {
                $attrs['sku'] = $this->nextSku();   // FR-PRD-01
            }
            $product = Product::create($attrs);
            $this->syncRelated($request, $product, $data);

            return $product;
        });
        Audit::log('created', $product);

        return redirect()->route('products.show', $product)->with('success', __('Product “:name” created.', ['name' => $product->name]));
    }

    public function edit(Product $product)
    {
        return view('catalog.products.form', $this->formData($product));
    }

    public function update(Request $request, Product $product)
    {
        $before = $product->toArray();
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($request, $product, $data) {
            $attrs = $data['attrs'];
            if (blank($attrs['sku'] ?? null)) {
                unset($attrs['sku']);   // a typed SKU is kept exactly; blank keeps the current one
            }
            $product->update($attrs);
            $this->syncRelated($request, $product, $data);
        });
        Audit::log('updated', $product, null, $before, $product->fresh()->toArray());

        return redirect()->route('products.show', $product)->with('success', __('Product “:name” updated.', ['name' => $product->name]));
    }

    /** Everything the form needs. */
    private function formData(Product $product): array
    {
        $stores = accessible_stores();
        $store = current_store();
        if ($product->exists) {
            $product->load(['variants', 'kitComponents.component', 'kitComponents.componentVariant', 'storePrices', 'locations']);
        }

        $units = Unit::with('category')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $product->unit_id ?? 0)->orWhere('id', $product->purchase_unit_id ?? 0))
            ->orderBy('unit_category_id')->orderByDesc('is_base')->orderBy('name')->get();

        $variants = $product->exists ? $product->variants->map(fn ($v) => [
            'id' => $v->id, 'name' => $v->name, 'sku' => $v->sku, 'barcode' => $v->barcode,
            'selling_price' => $v->selling_price, 'cost_price' => $v->cost_price, 'mrp' => $v->mrp, 'is_active' => (bool) $v->is_active,
        ])->values()->all() : [];

        $components = $product->exists ? $product->kitComponents->map(function (KitComponent $c) use ($store) {
            $p = $c->component;
            $v = $c->componentVariant;

            return [
                'component_product_id' => $c->component_product_id,
                'component_variant_id' => $c->component_variant_id,
                'name' => $p ? ($v ? "{$p->name} - {$v->name}" : $p->name) : '#'.$c->component_product_id,
                'sku' => $v?->sku ?? $p?->sku,
                'qty' => (float) $c->qty,
                'selling_price' => ($p && $store) ? PriceResolver::sellingPrice($p, $v, $store) : (float) ($v?->selling_price ?? $p?->selling_price ?? 0),
            ];
        })->values()->all() : [];

        return [
            'product' => $product,
            'store' => $store,
            'stores' => $stores,
            'categories' => Category::tree(),
            'brands' => Brand::orderBy('name')->pluck('name', 'id')->all(),
            'units' => $units,
            'unitCategories' => UnitCategory::orderBy('name')->get(),
            'taxRules' => TaxRule::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'suppliers' => Supplier::active()->orderBy('name')->pluck('name', 'id')->all(),
            'locationFields' => Settings::locationFields(),
            'storePrices' => $product->exists ? $product->storePrices->whereNull('variant_id')->keyBy('store_id') : collect(),
            'locations' => $product->exists ? $product->locations->where('type', 'main')->keyBy('store_id') : collect(),
            'variants' => old('variants', $variants),
            'components' => old('components', $components),
            'barcodePrefix' => (string) Settings::get('instore_barcode_prefix', '20'),
            'skuFormat' => (string) Settings::get('sku_format', 'SKU-{seq:05}'),
        ];
    }

    /**
     * Validate the product form. Returns ['attrs' => product columns, 'variants', 'components', 'store_prices', 'locations'].
     */
    private function validated(Request $request, ?Product $product = null): array
    {
        $canCost = $request->user()->can('products.update_cost');
        $type = (string) $request->input('type');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('products', 'sku')->ignore($product?->id), Rule::unique('product_variants', 'sku')],
            'barcode' => ['nullable', 'string', 'max:60', Rule::unique('products', 'barcode')->ignore($product?->id), Rule::unique('product_variants', 'barcode')],
            'short_description' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'purchase_unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'purchase_unit_factor' => ['nullable', 'numeric', 'gt:0'],
            'image' => ['nullable', 'image', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:500', 'url', 'starts_with:https://'],
            'remove_image' => ['nullable', 'boolean'],
            'available_for_sale' => ['nullable', 'boolean'],
            'is_featured' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'selling_price' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'mrp' => ['nullable', 'numeric', 'min:0'],
            'markup_percent' => ['nullable', 'numeric', 'min:0'],
            'tax_rule_id' => ['nullable', 'integer', 'exists:tax_rules,id'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'track_stock' => ['nullable', 'boolean'],
            'sold_by_weight' => ['nullable', 'boolean'],
            'scale_plu' => ['nullable', 'string', 'max:20'],
            'track_batches' => ['nullable', 'boolean'],
            'track_expiry' => ['nullable', 'boolean'],
            'default_expiry_date' => ['nullable', 'date'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'reorder_quantity' => ['nullable', 'numeric', 'min:0'],
            'preferred_supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'supplier_sku' => ['nullable', 'string', 'max:60'],
            'hsn_code' => ['nullable', 'string', 'max:30'],
            'pharmacy_schedule' => ['nullable', 'string', 'max:30'],
            'generic_name' => ['nullable', 'string', 'max:255'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'store_prices' => ['nullable', 'array'],
            'store_prices.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'store_prices.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'store_prices.*.mrp' => ['nullable', 'numeric', 'min:0'],
            'locations' => ['nullable', 'array'],
            'locations.*.aisle' => ['nullable', 'string', 'max:30'],
            'locations.*.rack' => ['nullable', 'string', 'max:30'],
            'locations.*.shelf' => ['nullable', 'string', 'max:30'],
            'locations.*.bin' => ['nullable', 'string', 'max:30'],
        ];
        if ($type === 'variant') {
            $rules += [
                'variants' => ['required', 'array', 'min:1'],
                'variants.*.id' => ['nullable', 'integer'],
                'variants.*.name' => ['required', 'string', 'max:255'],
                'variants.*.sku' => ['required', 'string', 'max:60', 'distinct'],
                'variants.*.barcode' => ['nullable', 'string', 'max:60', 'distinct'],
                'variants.*.selling_price' => ['nullable', 'numeric', 'min:0'],
                'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
                'variants.*.mrp' => ['nullable', 'numeric', 'min:0'],
                'variants.*.is_active' => ['nullable', 'boolean'],
            ];
        }
        if ($type === 'kit') {
            $rules += [
                'components' => ['required', 'array', 'min:1'],
                'components.*.component_product_id' => ['required', 'integer', 'exists:products,id', Rule::notIn([$product?->id ?? 0])],
                'components.*.component_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
                'components.*.qty' => ['required', 'numeric', 'gt:0'],
            ];
        }

        $validator = Validator::make($request->all(), $rules, [
            'variants.required' => __('Add at least one variant, or change the product type.'),
            'components.required' => __('Add at least one kit component, or change the product type.'),
            'components.*.component_product_id.not_in' => __('A kit cannot contain itself.'),
        ], [
            'variants.*.name' => __('variant name'), 'variants.*.sku' => __('variant SKU'), 'variants.*.barcode' => __('variant barcode'),
            'variants.*.selling_price' => __('variant selling price'), 'variants.*.cost_price' => __('variant cost price'), 'variants.*.mrp' => __('variant MRP'),
            'components.*.component_product_id' => __('component'), 'components.*.qty' => __('component quantity'),
            'store_prices.*.selling_price' => __('store selling price'), 'store_prices.*.cost_price' => __('store cost price'), 'store_prices.*.mrp' => __('store MRP'),
        ]);

        $validator->after(function ($v) use ($request, $product, $type) {
            // FR-UOM-03: purchase unit must share the stock unit's measurement category.
            if ($request->filled('purchase_unit_id') && $request->filled('unit_id')) {
                $stock = Unit::find($request->unit_id);
                $purchase = Unit::find($request->purchase_unit_id);
                if ($stock && $purchase && $stock->unit_category_id !== $purchase->unit_category_id) {
                    $v->errors()->add('purchase_unit_id', __('The purchase unit must be in the same measurement category as the stock unit.'));
                }
            }
            if ($type === 'variant') {
                $productSku = trim((string) $request->input('sku'));
                foreach ((array) $request->input('variants', []) as $i => $row) {
                    $id = (int) ($row['id'] ?? 0);
                    $sku = trim((string) ($row['sku'] ?? ''));
                    $barcode = trim((string) ($row['barcode'] ?? ''));
                    if ($id && ! ProductVariant::where('id', $id)->where('product_id', $product?->id ?? 0)->exists()) {
                        $v->errors()->add("variants.{$i}.id", __('Unknown variant.'));
                    }
                    if ($sku !== '') {
                        $taken = ($productSku !== '' && strcasecmp($sku, $productSku) === 0)
                            || Product::where('sku', $sku)->exists()
                            || ProductVariant::where('sku', $sku)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
                        if ($taken) {
                            $v->errors()->add("variants.{$i}.sku", __('Variant SKU “:sku” is already in use.', ['sku' => $sku]));
                        }
                    }
                    if ($barcode !== '') {
                        $taken = Product::where('barcode', $barcode)->exists()
                            || ProductVariant::where('barcode', $barcode)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
                        if ($taken) {
                            $v->errors()->add("variants.{$i}.barcode", __('Variant barcode “:barcode” is already in use.', ['barcode' => $barcode]));
                        }
                    }
                }
            }
        });

        $data = $validator->validate();

        $attrs = collect($data)->except(['image', 'image_url', 'remove_image', 'store_prices', 'locations', 'variants', 'components'])->all();
        foreach (['available_for_sale', 'is_featured', 'is_active', 'is_tax_inclusive', 'track_stock', 'sold_by_weight', 'track_batches', 'track_expiry'] as $flag) {
            $attrs[$flag] = (bool) ($attrs[$flag] ?? false);
        }
        foreach (['selling_price', 'cost_price', 'reorder_level', 'reorder_quantity'] as $num) {
            $attrs[$num] = $attrs[$num] ?? 0;
        }
        foreach (['sku', 'barcode', 'scale_plu', 'supplier_sku'] as $str) {
            $attrs[$str] = filled($attrs[$str] ?? null) ? trim($attrs[$str]) : null;
        }
        if (! $canCost) {
            unset($attrs['cost_price']);   // FR-SEC-02
        }
        if ($request->hasFile('image')) {
            $attrs['image_path'] = $request->file('image')->store('products', 'public');
        } elseif (filled($data['image_url'] ?? null)) {
            $attrs['image_path'] = $data['image_url'];
        } elseif (! empty($data['remove_image'])) {
            $attrs['image_path'] = null;
        }

        return [
            'attrs' => $attrs,
            'variants' => $type === 'variant' ? ($data['variants'] ?? []) : [],
            'components' => $type === 'kit' ? ($data['components'] ?? []) : [],
            'store_prices' => $data['store_prices'] ?? [],
            'locations' => $data['locations'] ?? [],
            'can_cost' => $canCost,
        ];
    }

    private function syncRelated(Request $request, Product $product, array $data): void
    {
        $this->syncVariants($product, $data['variants'], $data['can_cost']);
        $this->syncComponents($product, $data['components']);
        $this->syncStorePrices($request, $product, $data['store_prices'], $data['can_cost']);
        $this->syncLocations($request, $product, $data['locations']);
    }

    /** Variants not in the submitted list are removed (deactivated if they have stock history). */
    private function syncVariants(Product $product, array $rows, bool $canCost): void
    {
        $keep = [];
        if ($product->type === 'variant') {
            foreach ($rows as $row) {
                $attrs = [
                    'name' => trim($row['name']),
                    'sku' => trim($row['sku']),
                    'barcode' => filled($row['barcode'] ?? null) ? trim($row['barcode']) : null,
                    'selling_price' => filled($row['selling_price'] ?? null) ? $row['selling_price'] : null,
                    'mrp' => filled($row['mrp'] ?? null) ? $row['mrp'] : null,
                    'is_active' => (bool) ($row['is_active'] ?? true),
                ];
                if ($canCost) {
                    $attrs['cost_price'] = filled($row['cost_price'] ?? null) ? $row['cost_price'] : null;
                }
                $variant = ! empty($row['id']) ? $product->variants()->find($row['id']) : null;
                if ($variant) {
                    $variant->update($attrs);
                } else {
                    $variant = $product->variants()->create($attrs);
                }
                $keep[] = $variant->id;
            }
        }
        foreach ($product->variants()->whereNotIn('id', $keep)->get() as $variant) {
            $this->removeVariant($variant);
        }
    }

    private function removeVariant(ProductVariant $variant): void
    {
        $hasHistory = StockMovement::where('variant_id', $variant->id)->exists()
            || StockLevel::where('variant_id', $variant->id)->where('on_hand', '!=', 0)->exists()
            || Batch::where('variant_id', $variant->id)->exists();
        if ($hasHistory) {
            $variant->update(['is_active' => false]);

            return;
        }
        try {
            StockLevel::where('variant_id', $variant->id)->delete();
            StorePrice::where('variant_id', $variant->id)->delete();
            $variant->delete();
        } catch (QueryException) {
            $variant->update(['is_active' => false]);
        }
    }

    private function syncComponents(Product $product, array $rows): void
    {
        $product->kitComponents()->delete();
        if ($product->type !== 'kit') {
            return;
        }
        foreach ($rows as $row) {
            $product->kitComponents()->create([
                'component_product_id' => $row['component_product_id'],
                'component_variant_id' => filled($row['component_variant_id'] ?? null) ? $row['component_variant_id'] : null,
                'qty' => $row['qty'],
            ]);
        }
    }

    /** One override row per accessible store; all fields blank = inherit (row removed). FR-PRD-04 */
    private function syncStorePrices(Request $request, Product $product, array $rows, bool $canCost): void
    {
        $allowed = $request->user()->accessibleStoreIds();
        foreach ($rows as $storeId => $row) {
            if (! in_array((int) $storeId, $allowed, true)) {
                continue;
            }
            $values = [
                'selling_price' => filled($row['selling_price'] ?? null) ? $row['selling_price'] : null,
                'mrp' => filled($row['mrp'] ?? null) ? $row['mrp'] : null,
            ];
            if ($canCost) {
                $values['cost_price'] = filled($row['cost_price'] ?? null) ? $row['cost_price'] : null;
            }
            $existing = StorePrice::where('product_id', $product->id)->whereNull('variant_id')->where('store_id', $storeId)->first();
            $merged = array_merge(['cost_price' => $existing?->cost_price], $values);
            if (array_filter($merged, fn ($v) => $v !== null) === []) {
                $existing?->delete();

                continue;
            }
            if ($existing) {
                $existing->update($values);
            } else {
                StorePrice::create(['product_id' => $product->id, 'variant_id' => null, 'store_id' => $storeId] + $values);
            }
        }
    }

    /** One 'main' shelf location per store (FR-LOC-02); only enabled coordinates are stored. */
    private function syncLocations(Request $request, Product $product, array $rows): void
    {
        $allowed = $request->user()->accessibleStoreIds();
        $fields = array_keys(Settings::locationFields());
        foreach ($rows as $storeId => $row) {
            if (! in_array((int) $storeId, $allowed, true)) {
                continue;
            }
            $coords = [];
            foreach (['aisle', 'rack', 'shelf', 'bin'] as $f) {
                $coords[$f] = in_array($f, $fields, true) && filled($row[$f] ?? null) ? trim($row[$f]) : null;
            }
            $existing = ProductLocation::where('product_id', $product->id)->where('store_id', $storeId)->where('type', 'main')->first();
            if (array_filter($coords) === []) {
                $existing?->delete();

                continue;
            }
            if ($existing) {
                $existing->update($coords);
            } else {
                ProductLocation::create(['product_id' => $product->id, 'store_id' => $storeId, 'type' => 'main'] + $coords);
            }
        }
    }

    /**
     * Next SKU from the "sku_format" setting (FR-PRD-01). DocumentNumber::next() reads "numbering_{type}",
     * so unless a "numbering_sku" setting exists we run the same sequence logic against sku_format.
     */
    private function nextSku(): string
    {
        $store = current_store();
        if (Settings::get('numbering_sku')) {
            return DocumentNumber::next('sku', $store);
        }
        $format = (string) Settings::get('sku_format', 'SKU-{seq:05}');
        if (! preg_match('/\{seq(?::\d+)?\}/', $format)) {
            $format .= '{seq:05}';
        }
        $usesStore = str_contains($format, '{store}');

        return DB::transaction(function () use ($format, $store, $usesStore) {
            $sequence = NumberSequence::query()
                ->where('document_type', 'sku')
                ->where('store_id', $usesStore ? $store?->id : null)
                ->where('period_key', '')
                ->lockForUpdate()->first()
                ?? NumberSequence::create(['document_type' => 'sku', 'store_id' => $usesStore ? $store?->id : null, 'period_key' => '', 'last_seq' => 0]);
            do {
                $sequence->last_seq++;
                $candidate = DocumentNumber::render($format, $store, now(), $sequence->last_seq);
            } while (Product::where('sku', $candidate)->exists() || ProductVariant::where('sku', $candidate)->exists());
            $sequence->save();

            return $candidate;
        });
    }

    // ------------------------------------------------------------------ show / destroy

    public function show(Product $product)
    {
        $stores = accessible_stores();
        $storeIds = $stores->pluck('id')->all();
        $product->load(['category.taxRule', 'brand', 'unit', 'purchaseUnit', 'taxRule', 'preferredSupplier', 'variants',
            'kitComponents.component', 'kitComponents.componentVariant']);

        $levels = StockLevel::where('product_id', $product->id)->whereIn('store_id', $storeIds)->get();
        $mainLocations = ProductLocation::where('product_id', $product->id)->whereIn('store_id', $storeIds)->where('type', 'main')->get()->keyBy('store_id');
        $storePrices = StorePrice::where('product_id', $product->id)->whereNull('variant_id')->whereIn('store_id', $storeIds)->get()->keyBy('store_id');

        $stockRows = $stores->map(function (Store $store) use ($levels, $product, $mainLocations) {
            $rows = $levels->where('store_id', $store->id);
            $onHand = (float) $rows->sum('on_hand');
            $reserved = (float) $rows->sum('reserved');
            $avgCost = $onHand > 0 ? $rows->sum(fn ($r) => (float) $r->on_hand * (float) $r->avg_cost) / $onHand : (float) ($rows->first()?->avg_cost ?? 0);
            $productLevel = $rows->whereNull('variant_id')->first();

            return [
                'store' => $store,
                'on_hand' => $onHand,
                'reserved' => $reserved,
                'available' => $onHand - $reserved,
                'avg_cost' => $avgCost,
                'reorder_level' => $productLevel ? $productLevel->effectiveReorderLevel() : (float) $product->reorder_level,
                'location' => $mainLocations->get($store->id),
            ];
        });

        $pricing = $stores->map(fn (Store $store) => [
            'store' => $store,
            'selling' => PriceResolver::sellingPrice($product, null, $store),
            'cost' => PriceResolver::costPrice($product, null, $store),
            'mrp' => $storePrices->get($store->id)?->mrp ?? $product->mrp,
            'override' => $storePrices->get($store->id),
        ]);

        $variantStock = $levels->whereNotNull('variant_id')->groupBy('variant_id')->map(fn ($g) => $g->keyBy('store_id'));

        $batches = Batch::with(['store', 'variant'])->where('product_id', $product->id)->whereIn('store_id', $storeIds)
            ->notArchived()->orderByRaw('expires_at IS NULL')->orderBy('expires_at')->get();

        $movements = StockMovement::with(['store', 'user', 'variant'])->where('product_id', $product->id)->whereIn('store_id', $storeIds)
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(20)->get();

        return view('catalog.products.show', [
            'product' => $product,
            'stores' => $stores,
            'stockRows' => $stockRows,
            'pricing' => $pricing,
            'storePrices' => $storePrices,
            'variantStock' => $variantStock,
            'mainLocations' => $mainLocations,
            'batches' => $batches,
            'movements' => $movements,
            'locationFields' => Settings::locationFields(),
        ]);
    }

    /** FR-PRD-11: a product with stock or ledger history is deactivated instead of deleted. */
    public function destroy(Product $product)
    {
        if ($this->hardDelete($product)) {
            Audit::log('deleted', $product);

            return redirect()->route('products.index')->with('success', __('Product “:name” deleted.', ['name' => $product->name]));
        }
        Audit::log('deactivated', $product);

        return redirect()->route('products.show', $product)
            ->with('warning', __('“:name” has stock or ledger history, so it was deactivated instead of deleted.', ['name' => $product->name]));
    }

    /** Delete when safe, otherwise deactivate. Returns true when the product was deleted. */
    private function hardDelete(Product $product): bool
    {
        $blocked = $product->hasHistory()
            || $product->stockLevels()->where('on_hand', '!=', 0)->exists()
            || $product->batches()->exists()
            || KitComponent::where('component_product_id', $product->id)->exists();
        if (! $blocked) {
            try {
                DB::transaction(function () use ($product) {
                    $product->stockLevels()->delete();
                    $product->delete();
                });

                return true;
            } catch (QueryException) {
                // referenced by a document line: fall through and deactivate
            }
        }
        $product->update(['is_active' => false]);

        return false;
    }

    // ------------------------------------------------------------------ edit-in-place from the show page

    public function saveLocations(Request $request, Product $product)
    {
        $data = $request->validate([
            'locations' => ['required', 'array'],
            'locations.*.aisle' => ['nullable', 'string', 'max:30'],
            'locations.*.rack' => ['nullable', 'string', 'max:30'],
            'locations.*.shelf' => ['nullable', 'string', 'max:30'],
            'locations.*.bin' => ['nullable', 'string', 'max:30'],
        ]);
        $this->syncLocations($request, $product, $data['locations']);
        Audit::log('locations', $product);

        return redirect()->route('products.show', $product)->with('success', __('Shelf locations saved.'));
    }

    public function saveStorePrices(Request $request, Product $product)
    {
        $data = $request->validate([
            'store_prices' => ['required', 'array'],
            'store_prices.*.selling_price' => ['nullable', 'numeric', 'min:0'],
            'store_prices.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'store_prices.*.mrp' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->syncStorePrices($request, $product, $data['store_prices'], $request->user()->can('products.update_cost'));
        Audit::log('store_prices', $product);

        return redirect()->route('products.show', $product)->with('success', __('Store prices saved.'));
    }

    // ------------------------------------------------------------------ import

    public function importForm()
    {
        return view('catalog.products.import', [
            'preview' => session('product_import'),
            'columns' => self::IMPORT_COLUMNS,
        ]);
    }

    /** Step 1 (upload) validates every row and shows a preview; step 2 (confirm) writes the products. FR-PRD-10 */
    public function import(Request $request)
    {
        if ($request->input('step') === 'confirm') {
            $preview = session('product_import');
            $token = (string) $request->input('token');
            $path = "imports/products-{$token}.csv";
            if (! $preview || $preview['token'] !== $token || ! Storage::disk('local')->exists($path)) {
                return redirect()->route('products.import')->with('error', __('The uploaded file is no longer available. Please upload it again.'));
            }
            [$rows, $errors] = $this->parseImport(Storage::disk('local')->path($path));
            if ($errors) {
                session(['product_import' => $this->previewPayload($token, $rows, $errors)]);

                return redirect()->route('products.import')->with('error', __('Fix the errors below and upload the file again.'));
            }
            $canCost = $request->user()->can('products.update_cost');
            $created = 0;
            DB::transaction(function () use ($rows, $canCost, &$created) {
                foreach ($rows as $row) {
                    $attrs = $row['attrs'];
                    if (blank($attrs['sku'])) {
                        $attrs['sku'] = $this->nextSku();
                    }
                    if (! $canCost) {
                        unset($attrs['cost_price']);
                    }
                    Product::create($attrs);
                    $created++;
                }
            });
            Storage::disk('local')->delete($path);
            session()->forget('product_import');
            Audit::log('imported', null, "{$created} products imported from CSV");

            return redirect()->route('products.index')->with('success', __(':count products imported.', ['count' => $created]));
        }

        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $token = Str::random(24);
        $request->file('file')->storeAs('imports', "products-{$token}.csv", 'local');
        [$rows, $errors] = $this->parseImport(Storage::disk('local')->path("imports/products-{$token}.csv"));
        session(['product_import' => $this->previewPayload($token, $rows, $errors)]);

        return redirect()->route('products.import');
    }

    private function previewPayload(string $token, array $rows, array $errors): array
    {
        return [
            'token' => $token,
            'count' => count($rows),
            'errors' => $errors,
            'rows' => array_slice(array_map(fn ($r) => $r['display'], $rows), 0, 50),
        ];
    }

    /** @return array{0: array, 1: array} [rows, errors] */
    private function parseImport(string $path): array
    {
        $rows = [];
        $errors = [];
        $handle = @fopen($path, 'r');
        if (! $handle) {
            return [[], [__('The file could not be read.')]];
        }
        $header = fgetcsv($handle, null, ",", "\"", "");
        if (! $header) {
            fclose($handle);

            return [[], [__('The file is empty.')]];
        }
        $header = array_map(fn ($h) => Str::snake(strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $h)))), $header);
        if (! in_array('name', $header, true)) {
            fclose($handle);

            return [[], [__('The header row must contain at least a "name" column. Expected: :columns.', ['columns' => implode(', ', self::IMPORT_COLUMNS)])]];
        }

        $categories = Category::all()->keyBy(fn ($c) => mb_strtolower($c->name));
        $brands = Brand::all()->keyBy(fn ($b) => mb_strtolower($b->name));
        $units = Unit::all();
        $unitsByCode = $units->keyBy(fn ($u) => mb_strtolower($u->code));
        $unitsByName = $units->keyBy(fn ($u) => mb_strtolower($u->name));
        $defaultUnit = $unitsByCode->get('pc') ?? $units->firstWhere('is_base', true) ?? $units->first();
        $seenSkus = [];
        $seenBarcodes = [];
        $line = 1;

        while (($raw = fgetcsv($handle, null, ",", "\"", "")) !== false) {
            $line++;
            if (count(array_filter($raw, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $r = [];
            foreach ($header as $i => $col) {
                $r[$col] = trim((string) ($raw[$i] ?? ''));
            }
            $rowErrors = [];
            if (($r['name'] ?? '') === '') {
                $rowErrors[] = __('name is required');
            }
            $sku = $r['sku'] ?? '';
            if ($sku !== '') {
                if (isset($seenSkus[mb_strtolower($sku)])) {
                    $rowErrors[] = __('SKU :sku is repeated in the file', ['sku' => $sku]);
                } elseif (Product::where('sku', $sku)->exists() || ProductVariant::where('sku', $sku)->exists()) {
                    $rowErrors[] = __('SKU :sku already exists', ['sku' => $sku]);
                }
                $seenSkus[mb_strtolower($sku)] = true;
            }
            $barcode = $r['barcode'] ?? '';
            if ($barcode !== '') {
                if (isset($seenBarcodes[$barcode])) {
                    $rowErrors[] = __('barcode :barcode is repeated in the file', ['barcode' => $barcode]);
                } elseif (Product::where('barcode', $barcode)->exists() || ProductVariant::where('barcode', $barcode)->exists()) {
                    $rowErrors[] = __('barcode :barcode already exists', ['barcode' => $barcode]);
                }
                $seenBarcodes[$barcode] = true;
            }
            $category = null;
            if (($r['category'] ?? '') !== '') {
                $category = $categories->get(mb_strtolower($r['category']));
                if (! $category) {
                    $rowErrors[] = __('unknown category “:name”', ['name' => $r['category']]);
                }
            }
            $brand = null;
            if (($r['brand'] ?? '') !== '') {
                $brand = $brands->get(mb_strtolower($r['brand']));
                if (! $brand) {
                    $rowErrors[] = __('unknown brand “:name”', ['name' => $r['brand']]);
                }
            }
            $unit = $defaultUnit;
            if (($r['unit'] ?? '') !== '') {
                $unit = $unitsByCode->get(mb_strtolower($r['unit'])) ?? $unitsByName->get(mb_strtolower($r['unit']));
                if (! $unit) {
                    $rowErrors[] = __('unknown unit “:name”', ['name' => $r['unit']]);
                }
            } elseif (! $unit) {
                $rowErrors[] = __('unit is required');
            }
            $numbers = [];
            foreach (['selling_price', 'cost_price', 'reorder_level', 'reorder_quantity'] as $num) {
                $val = $r[$num] ?? '';
                if ($val === '') {
                    $numbers[$num] = 0;
                } elseif (! is_numeric($val) || (float) $val < 0) {
                    $rowErrors[] = __(':field must be a non-negative number', ['field' => $num]);
                } else {
                    $numbers[$num] = (float) $val;
                }
            }
            $track = ($r['track_stock'] ?? '') === '' ? true : in_array(mb_strtolower($r['track_stock']), ['1', 'yes', 'true', 'y'], true);

            if ($rowErrors) {
                $errors[] = __('Row :line: :errors', ['line' => $line, 'errors' => implode('; ', $rowErrors)]);
            }
            $rows[] = [
                'attrs' => [
                    'type' => 'simple',
                    'name' => $r['name'] ?? '',
                    'sku' => $sku !== '' ? $sku : null,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'category_id' => $category?->id,
                    'brand_id' => $brand?->id,
                    'unit_id' => $unit?->id,
                    'selling_price' => $numbers['selling_price'] ?? 0,
                    'cost_price' => $numbers['cost_price'] ?? 0,
                    'reorder_level' => $numbers['reorder_level'] ?? 0,
                    'reorder_quantity' => $numbers['reorder_quantity'] ?? 0,
                    'track_stock' => $track,
                    'is_active' => true,
                ],
                'display' => [
                    'line' => $line, 'name' => $r['name'] ?? '', 'sku' => $sku !== '' ? $sku : __('(auto)'), 'barcode' => $barcode,
                    'category' => $category?->name ?? ($r['category'] ?? ''), 'brand' => $brand?->name ?? ($r['brand'] ?? ''),
                    'unit' => $unit?->code ?? ($r['unit'] ?? ''), 'selling_price' => $r['selling_price'] ?? '',
                    'cost_price' => $r['cost_price'] ?? '', 'reorder_level' => $r['reorder_level'] ?? '',
                    'track_stock' => $track ? __('Yes') : __('No'), 'errors' => implode('; ', $rowErrors),
                ],
            ];
        }
        fclose($handle);
        if (! $rows && ! $errors) {
            $errors[] = __('No data rows found below the header.');

        }

        return [$rows, $errors];
    }

    // ------------------------------------------------------------------ JSON lookup for <x-product-picker>

    public function lookup(Request $request)
    {
        $q = trim((string) $request->get('q'));
        if ($q === '') {
            return response()->json([]);
        }
        $storeId = (int) $request->get('store_id') ?: current_store()?->id;
        // Stock and store prices only for a store the user may see (FR-SEC-01).
        $store = $storeId && $request->user()->canAccessStore($storeId) ? Store::find($storeId) : null;
        // Cost only with products.update_cost (FR-SEC-02). Buyers also get it: the purchase form fills the unit cost from it,
        // and purchase documents already show them the prices paid.
        $canCost = $request->user()->can('products.update_cost') || $request->user()->can('purchases.create');

        $products = Product::active()
            ->with(['unit', 'variants' => fn ($v) => $v->where('is_active', true)->orderBy('name')])
            ->where(function ($w) use ($q) {
                $w->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%")
                    ->orWhere('barcode', $q)
                    ->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where(fn ($x) => $x->where('sku', 'like', "%{$q}%")->orWhere('barcode', $q)));
            })
            ->orderBy('name')->limit(15)->get();

        $rows = [];
        foreach ($products as $product) {
            if ($product->type === 'variant' && $product->variants->isNotEmpty()) {
                $matching = $product->variants->filter(fn ($v) => stripos((string) $v->sku, $q) !== false || strcasecmp((string) $v->barcode, $q) === 0);
                foreach ($matching->isNotEmpty() ? $matching : $product->variants as $variant) {
                    $rows[] = $this->lookupRow($product, $variant, $store, $q, $canCost);
                }
            } else {
                $rows[] = $this->lookupRow($product, null, $store, $q, $canCost);
            }
            if (count($rows) >= 15) {
                break;
            }
        }

        return response()->json(array_slice($rows, 0, 15));
    }

    /** One search result. cost_price is null for users who may not see cost (see lookup()). */
    private function lookupRow(Product $product, ?ProductVariant $variant, ?Store $store, string $q, bool $canCost): array
    {
        $sku = $variant?->sku ?? $product->sku;
        $barcode = $variant ? $variant->barcode : $product->barcode;
        $onHand = null;
        if ($store && $product->holdsStock()) {
            $onHand = (float) (StockLevel::where('product_id', $product->id)->where('variant_id', $variant?->id)->where('store_id', $store->id)->value('on_hand') ?? 0);
        }

        return [
            'key' => $variant ? "v{$variant->id}" : "p{$product->id}",
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'name' => $variant ? "{$product->name} - {$variant->name}" : $product->name,
            'sku' => $sku,
            'barcode' => $barcode,
            'unit' => $product->unit?->code,
            'cost_price' => ! $canCost ? null : ($store ? PriceResolver::costPrice($product, $variant, $store) : (float) ($variant?->cost_price ?? $product->cost_price)),
            'selling_price' => $store ? PriceResolver::sellingPrice($product, $variant, $store) : (float) ($variant?->selling_price ?? $product->selling_price),
            'track_batches' => $product->tracksBatches(),
            'type' => $product->type,
            'on_hand' => $onHand,
            'exact' => strcasecmp($q, (string) $sku) === 0 || ($barcode !== null && $barcode !== '' && strcasecmp($q, $barcode) === 0),
        ];
    }
}
