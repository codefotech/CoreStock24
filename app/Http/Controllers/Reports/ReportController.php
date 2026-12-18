<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\SaleLine;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTake;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\CsvExport;
use App\Services\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * M16 - Reports (FR-RPT-01, FR-RPT-03). Every report is one private method that returns
 * filters, KPIs, columns and rows; render() turns that into the generic page or a CSV (?export=1).
 * Store scoping: "All stores" only with reports.cross_store, otherwise the current store.
 * Cost / value columns are dropped unless the user can products.update_cost (FR-SEC-02).
 */
class ReportController extends Controller
{
    public const REPORTS = [
        'valuation' => ['title' => 'Stock valuation', 'description' => 'On hand, reserved, average cost and value by store and category.', 'icon' => 'currency', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'low-stock' => ['title' => 'Low stock', 'description' => 'Items at or below their reorder level, with the deficit to order.', 'icon' => 'bell-alert', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'oversold' => ['title' => 'Oversold items', 'description' => 'Negative stock that needs a count or a receipt to clear.', 'icon' => 'exclamation', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'stock-activity' => ['title' => 'Stock activity', 'description' => 'Every ledger movement by type, product, store and date with in/out totals.', 'icon' => 'list', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'batches' => ['title' => 'Batches & expiry', 'description' => 'Live, expiring-soon and expired batches with their stock value.', 'icon' => 'beaker', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'stock-take-variance' => ['title' => 'Stock-take variance', 'description' => 'Counted vs expected on posted stock takes, by quantity and value.', 'icon' => 'clipboard-check', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'transfer-ageing' => ['title' => 'Transfer ageing', 'description' => 'Transfers still in transit and how long they have been on the road.', 'icon' => 'truck', 'group' => 'Inventory', 'permission' => 'reports.view_inventory'],
        'top-suppliers' => ['title' => 'Top suppliers', 'description' => 'Purchased, returned and paid per supplier, with the balance owed.', 'icon' => 'building-storefront', 'group' => 'Purchasing', 'permission' => 'reports.view_suppliers'],
        'supplier-statement' => ['title' => 'Supplier statement', 'description' => 'Running payable balance: receipts credit, returns and payments debit.', 'icon' => 'document-text', 'group' => 'Purchasing', 'permission' => 'reports.view_suppliers'],
        'sales-by-product' => ['title' => 'Sales by product', 'description' => 'Quantity, revenue, cost and margin per product for a period.', 'icon' => 'receipt', 'group' => 'Sales', 'permission' => 'reports.view_inventory'],
        'sales-by-category' => ['title' => 'Sales by category', 'description' => 'Revenue and margin rolled up by product category.', 'icon' => 'tag', 'group' => 'Sales', 'permission' => 'reports.view_inventory'],
        'abc-analysis' => ['title' => 'ABC analysis', 'description' => 'Products ranked by revenue: A = top 70 %, B = next 20 %, C = the rest.', 'icon' => 'chart-bar', 'group' => 'Analysis', 'permission' => 'reports.view_inventory'],
        'stock-ageing' => ['title' => 'Stock ageing', 'description' => 'Days since stock last came in, bucketed 0-30 / 31-60 / 61-90 / 90+.', 'icon' => 'clock', 'group' => 'Analysis', 'permission' => 'reports.view_inventory'],
        'dead-stock' => ['title' => 'Dead stock', 'description' => 'Stock on hand with no sale in the last N days (default 60).', 'icon' => 'archive-box', 'group' => 'Analysis', 'permission' => 'reports.view_inventory'],
        'inventory-turnover' => ['title' => 'Inventory turnover', 'description' => 'Annualised COGS ÷ inventory value per product, and days of cover.', 'icon' => 'arrow-path', 'group' => 'Analysis', 'permission' => 'reports.view_inventory'],
        'shrinkage' => ['title' => 'Shrinkage', 'description' => 'Stock written off as damaged, expired, theft, sample or internal use, by reason.', 'icon' => 'trash', 'group' => 'Analysis', 'permission' => 'reports.view_inventory'],
    ];

    private const SHRINKAGE_REASONS = ['damaged', 'expired', 'theft', 'sample', 'internal_use'];

    public function index(Request $request)
    {
        $user = $request->user();
        $reports = collect(self::REPORTS)->filter(fn ($r) => $user->hasPermission($r['permission']));
        abort_if($reports->isEmpty(), 403);

        return view('reports.index', ['groups' => $reports->groupBy('group')]);
    }

    public function show(Request $request, string $report)
    {
        $def = self::REPORTS[$report] ?? abort(404);
        abort_unless($request->user()->hasPermission($def['permission']), 403);

        return $this->render($request, $report, $this->{Str::camel($report)}($request));
    }

    // ---- Inventory --------------------------------------------------------------------

    private function valuation(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$categoryId, $categoryFilter] = $this->categoryFilter($request);

        $rows = StockLevel::query()->with(['product.category', 'variant', 'store'])
            ->whereIn('store_id', $scope)
            ->when($categoryId, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
            ->where(fn ($q) => $q->where('on_hand', '!=', 0)->orWhere('reserved', '!=', 0))
            ->get()
            ->map(fn ($l) => [
                'category' => $l->product->category?->name ?? __('Uncategorized'),
                'product' => $this->productLabel($l), 'product_url' => route('products.show', $l->product_id),
                'sku' => $l->variant?->sku ?? $l->product->sku, 'store' => $l->store->name,
                'on_hand' => (float) $l->on_hand, 'reserved' => (float) $l->reserved, 'available' => $l->available,
                'avg_cost' => (float) $l->avg_cost, 'value' => (float) $l->on_hand * (float) $l->avg_cost,
            ])
            ->sortBy([['category', 'asc'], ['product', 'asc'], ['store', 'asc']])->values();

        return [
            'filters' => [$storeFilter, $categoryFilter],
            'kpis' => [
                ['label' => __('Units on hand'), 'value' => qty($rows->sum('on_hand')), 'icon' => 'archive-box'],
                ['label' => __('Stock value (at cost)'), 'value' => money($rows->sum('value')), 'icon' => 'currency', 'tone' => 'success', 'cost' => true],
                ['label' => __('Stock lines'), 'value' => number_format($rows->count()), 'hint' => __(':count SKUs', ['count' => $rows->pluck('sku')->unique()->count()]), 'icon' => 'cube', 'tone' => 'info'],
                ['label' => __('Reserved'), 'value' => qty($rows->sum('reserved')), 'icon' => 'lock', 'tone' => 'warning'],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'store', 'label' => __('Store')],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'], ['key' => 'reserved', 'label' => __('Reserved'), 'type' => 'qty'], ['key' => 'available', 'label' => __('Available'), 'type' => 'qty'],
                ['key' => 'avg_cost', 'label' => __('Avg cost'), 'type' => 'money', 'cost' => true], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'groupBy' => 'category', 'totals' => ['on_hand', 'reserved', 'available', 'value'],
        ];
    }

    private function lowStock(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$categoryId, $categoryFilter] = $this->categoryFilter($request);

        $rows = StockLevel::query()->with(['product.category', 'variant', 'store'])
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->whereIn('stock_levels.store_id', $scope)->where('products.is_active', true)
            ->when($categoryId, fn ($q) => $q->where('products.category_id', $categoryId))
            ->whereRaw('COALESCE(stock_levels.reorder_level_override, products.reorder_level) > 0')
            ->whereRaw('stock_levels.on_hand <= COALESCE(stock_levels.reorder_level_override, products.reorder_level)')
            ->select('stock_levels.*')
            ->orderByRaw('(stock_levels.on_hand - COALESCE(stock_levels.reorder_level_override, products.reorder_level)) ASC')
            ->get()
            ->map(fn ($l) => [
                'product' => $this->productLabel($l), 'product_url' => route('products.show', $l->product_id),
                'sku' => $l->variant?->sku ?? $l->product->sku, 'category' => $l->product->category?->name, 'store' => $l->store->name,
                'on_hand' => (float) $l->on_hand, 'reorder_level' => $l->effectiveReorderLevel(),
                'deficit' => $l->effectiveReorderLevel() - (float) $l->on_hand, 'reorder_qty' => (float) $l->product->reorder_quantity,
                'status' => $l->on_hand <= 0 ? __('Out of stock') : __('Low'), 'status_tone' => $l->on_hand <= 0 ? 'danger' : 'warning',
                'value' => (float) $l->on_hand * (float) $l->avg_cost,
            ]);

        return [
            'filters' => [$storeFilter, $categoryFilter],
            'kpis' => [
                ['label' => __('Low-stock lines'), 'value' => number_format($rows->count()), 'icon' => 'bell-alert', 'tone' => 'warning'],
                ['label' => __('Out of stock'), 'value' => number_format($rows->where('on_hand', '<=', 0)->count()), 'icon' => 'exclamation', 'tone' => 'danger'],
                ['label' => __('Units to reorder'), 'value' => qty($rows->sum(fn ($r) => max($r['deficit'], $r['reorder_qty']))), 'hint' => __('max(deficit, reorder quantity)'), 'icon' => 'shopping-cart', 'tone' => 'info'],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'category', 'label' => __('Category')], ['key' => 'store', 'label' => __('Store')],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'], ['key' => 'reorder_level', 'label' => __('Reorder at'), 'type' => 'qty'], ['key' => 'deficit', 'label' => __('Deficit'), 'type' => 'qty'],
                ['key' => 'reorder_qty', 'label' => __('Reorder qty'), 'type' => 'qty'], ['key' => 'status', 'label' => __('Status'), 'type' => 'badge'], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'totals' => ['on_hand', 'deficit', 'value'],
        ];
    }

    private function oversold(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);

        $rows = StockLevel::query()->with(['product', 'variant', 'store'])
            ->whereIn('store_id', $scope)->where('on_hand', '<', 0)->orderBy('on_hand')->get()
            ->map(fn ($l) => [
                'product' => $this->productLabel($l), 'product_url' => route('products.show', $l->product_id),
                'sku' => $l->variant?->sku ?? $l->product->sku, 'store' => $l->store->name,
                'on_hand' => (float) $l->on_hand, 'oversold_by' => -(float) $l->on_hand, 'last_movement' => $l->last_movement_at,
                'avg_cost' => (float) $l->avg_cost, 'cost_impact' => -(float) $l->on_hand * (float) $l->avg_cost,
            ]);

        return [
            'filters' => [$storeFilter],
            'kpis' => [
                ['label' => __('Oversold lines'), 'value' => number_format($rows->count()), 'icon' => 'exclamation', 'tone' => 'danger'],
                ['label' => __('Units oversold'), 'value' => qty($rows->sum('oversold_by')), 'icon' => 'arrow-down', 'tone' => 'warning'],
                ['label' => __('Cost impact'), 'value' => money($rows->sum('cost_impact')), 'icon' => 'currency', 'tone' => 'slate', 'cost' => true],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'store', 'label' => __('Store')],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'], ['key' => 'oversold_by', 'label' => __('Oversold by'), 'type' => 'qty'], ['key' => 'last_movement', 'label' => __('Last movement'), 'type' => 'datetime'],
                ['key' => 'avg_cost', 'label' => __('Avg cost'), 'type' => 'money', 'cost' => true], ['key' => 'cost_impact', 'label' => __('Cost impact'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'totals' => ['oversold_by', 'cost_impact'],
            'empty' => __('No negative stock. Nothing to clear.'),
        ];
    }

    private function stockActivity(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 30);
        $type = $request->input('type');
        $q = trim((string) $request->input('q'));

        $movements = StockMovement::query()->with(['product', 'variant', 'store', 'batch', 'user'])
            ->whereIn('store_id', $scope)->whereBetween('occurred_at', [$from, $to])
            ->when($type, fn ($qq) => $qq->where('type', $type))
            ->when($q !== '', fn ($qq) => $qq->whereHas('product', fn ($p) => $p->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', $q))))
            ->orderByDesc('occurred_at')->orderByDesc('id')->limit(2000)->get();

        $rows = $movements->map(fn ($m) => [
            'occurred_at' => $m->occurred_at, 'type' => $m->typeLabel(), 'type_tone' => $m->qty > 0 ? 'success' : 'danger',
            'product' => $m->product->name.($m->variant ? ' · '.$m->variant->name : ''), 'product_url' => route('products.show', $m->product_id),
            'sku' => $m->variant?->sku ?? $m->product->sku, 'store' => $m->store->name, 'batch' => $m->batch?->batch_number,
            'in' => $m->qty > 0 ? (float) $m->qty : 0.0, 'out' => $m->qty < 0 ? -(float) $m->qty : 0.0, 'balance_after' => (float) $m->balance_after,
            'unit_cost' => (float) $m->unit_cost, 'value' => (float) $m->qty * (float) $m->unit_cost,
            'reference' => $m->reference_number ?? '', 'reference_url' => $m->referenceUrl(), 'reason' => $m->reason, 'user' => $m->user?->name,
        ]);

        return [
            'filters' => [$storeFilter, ...$periodFilters,
                ['name' => 'type', 'label' => __('Type'), 'type' => 'select', 'options' => StockMovement::typeLabels(), 'placeholder' => __('All types'), 'value' => $type],
                ['name' => 'q', 'label' => __('Product'), 'type' => 'text', 'placeholder' => __('Name, SKU or barcode'), 'value' => $q],
            ],
            'kpis' => [
                ['label' => __('Movements'), 'value' => number_format($rows->count()), 'icon' => 'list'],
                ['label' => __('Units in'), 'value' => qty($rows->sum('in')), 'icon' => 'arrow-down', 'tone' => 'success'],
                ['label' => __('Units out'), 'value' => qty($rows->sum('out')), 'icon' => 'arrow-up', 'tone' => 'danger'],
                ['label' => __('Net value'), 'value' => money($rows->sum('value')), 'icon' => 'currency', 'tone' => 'info', 'cost' => true],
            ],
            'columns' => [
                ['key' => 'occurred_at', 'label' => __('When'), 'type' => 'datetime'], ['key' => 'type', 'label' => __('Type'), 'type' => 'badge'], ['key' => 'product', 'label' => __('Product'), 'type' => 'link'],
                ['key' => 'sku', 'label' => __('SKU')], ['key' => 'store', 'label' => __('Store')], ['key' => 'batch', 'label' => __('Batch')],
                ['key' => 'in', 'label' => __('In'), 'type' => 'qty'], ['key' => 'out', 'label' => __('Out'), 'type' => 'qty'], ['key' => 'balance_after', 'label' => __('Balance'), 'type' => 'qty'],
                ['key' => 'unit_cost', 'label' => __('Unit cost'), 'type' => 'money', 'cost' => true], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
                ['key' => 'reference', 'label' => __('Reference'), 'type' => 'link'], ['key' => 'reason', 'label' => __('Reason')], ['key' => 'user', 'label' => __('By')],
            ],
            'rows' => $rows, 'totals' => ['in', 'out', 'value'],
            'note' => $rows->count() === 2000 ? __('Showing the latest 2,000 movements. Narrow the filters or export for the full list.') : null,
        ];
    }

    private function batches(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        $status = (string) $request->input('status', '');

        $rows = Batch::query()->with(['product', 'variant', 'store'])->notArchived()->where('on_hand', '>', 0)->whereIn('store_id', $scope)
            ->when($status === 'live', fn ($q) => $q->live())
            ->when($status === 'expiring_soon', fn ($q) => $q->expiringSoon())
            ->when($status === 'expired', fn ($q) => $q->expired())
            ->orderByRaw('expires_at IS NULL, expires_at ASC')->get()
            ->map(fn ($b) => [
                'product' => $b->product->name.($b->variant ? ' · '.$b->variant->name : ''), 'product_url' => route('products.show', $b->product_id),
                'sku' => $b->variant?->sku ?? $b->product->sku, 'store' => $b->store->name, 'batch_number' => $b->batch_number,
                'expires_at' => $b->expires_at, 'days_left' => $b->expires_at ? (int) today()->diffInDays($b->expires_at, false) : null,
                'status' => __(Str::headline($b->status())), 'status_tone' => ['live' => 'success', 'expiring_soon' => 'warning', 'expired' => 'danger'][$b->status()] ?? 'slate',
                'on_hand' => (float) $b->on_hand, 'purchase_price' => (float) $b->purchase_price, 'value' => (float) $b->on_hand * (float) $b->purchase_price,
            ]);

        return [
            'filters' => [$storeFilter, ['name' => 'status', 'label' => __('Status'), 'type' => 'select', 'placeholder' => __('All batches'), 'value' => $status,
                'options' => ['live' => __('Live'), 'expiring_soon' => __('Expiring within :days days', ['days' => Settings::expiringSoonDays()]), 'expired' => __('Expired')]]],
            'kpis' => [
                ['label' => __('Live'), 'value' => number_format($rows->where('status', __('Live'))->count()), 'hint' => money($rows->where('status', __('Live'))->sum('value')), 'icon' => 'check-circle', 'tone' => 'success'],
                ['label' => __('Expiring soon'), 'value' => number_format($rows->where('status', __('Expiring Soon'))->count()), 'hint' => money($rows->where('status', __('Expiring Soon'))->sum('value')), 'icon' => 'clock', 'tone' => 'warning'],
                ['label' => __('Expired'), 'value' => number_format($rows->where('status', __('Expired'))->count()), 'hint' => money($rows->where('status', __('Expired'))->sum('value')), 'icon' => 'exclamation', 'tone' => 'danger'],
                ['label' => __('Batch value'), 'value' => money($rows->sum('value')), 'icon' => 'currency', 'tone' => 'info', 'cost' => true],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'store', 'label' => __('Store')], ['key' => 'batch_number', 'label' => __('Batch')],
                ['key' => 'expires_at', 'label' => __('Expires'), 'type' => 'date'], ['key' => 'days_left', 'label' => __('Days left'), 'type' => 'int'], ['key' => 'status', 'label' => __('Status'), 'type' => 'badge'],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'], ['key' => 'purchase_price', 'label' => __('Purchase price'), 'type' => 'money', 'cost' => true], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'totals' => ['on_hand', 'value'],
        ];
    }

    private function stockTakeVariance(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 90);

        $takes = StockTake::query()->with(['store', 'lines.product', 'lines.variant'])->where('status', 'posted')
            ->whereIn('store_id', $scope)->whereBetween('take_date', [$from->toDateString(), $to->toDateString()])->orderByDesc('take_date')->get();

        $rows = collect();
        foreach ($takes as $take) {
            foreach ($take->lines as $line) {
                $variance = $line->variance();
                if ($variance === null || abs($variance) < 0.00005) {
                    continue;
                }
                $rows->push([
                    'take' => $take->number.' · '.$take->take_date->format('d M Y').' · '.$take->store->name,
                    'product' => $line->product->name.($line->variant ? ' · '.$line->variant->name : ''), 'product_url' => route('products.show', $line->product_id),
                    'sku' => $line->variant?->sku ?? $line->product->sku, 'location' => $line->location,
                    'expected' => (float) $line->expected_qty, 'counted' => (float) $line->counted_qty, 'variance' => $variance,
                    'unit_cost' => (float) $line->unit_cost, 'variance_value' => $variance * (float) $line->unit_cost,
                ]);
            }
        }

        return [
            'filters' => [$storeFilter, ...$periodFilters],
            'kpis' => [
                ['label' => __('Posted stock takes'), 'value' => number_format($takes->count()), 'icon' => 'clipboard-check'],
                ['label' => __('Lines with variance'), 'value' => number_format($rows->count()), 'icon' => 'list', 'tone' => 'warning'],
                ['label' => __('Net variance (units)'), 'value' => qty($rows->sum('variance')), 'icon' => 'scale', 'tone' => 'info'],
                ['label' => __('Net variance value'), 'value' => money($rows->sum('variance_value')), 'icon' => 'currency', 'tone' => 'danger', 'cost' => true],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'location', 'label' => __('Location')],
                ['key' => 'expected', 'label' => __('Expected'), 'type' => 'qty'], ['key' => 'counted', 'label' => __('Counted'), 'type' => 'qty'], ['key' => 'variance', 'label' => __('Variance'), 'type' => 'qty'],
                ['key' => 'unit_cost', 'label' => __('Unit cost'), 'type' => 'money', 'cost' => true], ['key' => 'variance_value', 'label' => __('Variance value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'groupBy' => 'take', 'totals' => ['variance', 'variance_value'],
            'empty' => __('No posted stock takes with variances in this period.'),
        ];
    }

    private function transferAgeing(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);

        $rows = StockTransfer::query()->with(['fromStore', 'toStore', 'lines'])->where('status', 'in_transit')
            ->where(fn ($q) => $q->whereIn('from_store_id', $scope)->orWhereIn('to_store_id', $scope))
            ->orderBy('dispatched_at')->get()
            ->map(function ($t) {
                $days = $t->dispatched_at ? (int) $t->dispatched_at->diffInDays(now()) : 0;
                $overdue = $t->expected_arrival_date && $t->expected_arrival_date->isPast();

                return [
                    'number' => $t->number, 'number_url' => route('transfers.show', $t), 'from' => $t->fromStore->name, 'to' => $t->toStore->name,
                    'dispatched_at' => $t->dispatched_at, 'expected' => $t->expected_arrival_date, 'days' => $days,
                    'status' => $overdue ? __('Overdue') : __('In transit'), 'status_tone' => $overdue ? 'danger' : 'warning',
                    'lines' => $t->lines->count(), 'qty' => (float) $t->lines->sum('qty'), 'value' => (float) $t->lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_cost),
                ];
            });

        return [
            'filters' => [$storeFilter],
            'kpis' => [
                ['label' => __('In transit'), 'value' => number_format($rows->count()), 'icon' => 'truck', 'tone' => 'warning'],
                ['label' => __('Overdue'), 'value' => number_format($rows->where('status', __('Overdue'))->count()), 'hint' => __('Past expected arrival'), 'icon' => 'exclamation', 'tone' => 'danger'],
                ['label' => __('Average days in transit'), 'value' => $rows->count() ? number_format($rows->avg('days'), 1) : '0', 'icon' => 'clock', 'tone' => 'info'],
                ['label' => __('Value on the road'), 'value' => money($rows->sum('value')), 'icon' => 'currency', 'tone' => 'success', 'cost' => true],
            ],
            'columns' => [
                ['key' => 'number', 'label' => __('Transfer'), 'type' => 'link'], ['key' => 'from', 'label' => __('From')], ['key' => 'to', 'label' => __('To')],
                ['key' => 'dispatched_at', 'label' => __('Dispatched'), 'type' => 'datetime'], ['key' => 'expected', 'label' => __('Expected'), 'type' => 'date'], ['key' => 'days', 'label' => __('Days in transit'), 'type' => 'int'],
                ['key' => 'status', 'label' => __('Status'), 'type' => 'badge'], ['key' => 'lines', 'label' => __('Lines'), 'type' => 'int'], ['key' => 'qty', 'label' => __('Units'), 'type' => 'qty'], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'totals' => ['qty', 'value'],
            'empty' => __('No transfers are in transit.'),
        ];
    }

    // ---- Purchasing -------------------------------------------------------------------

    private function topSuppliers(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 365);
        $range = [$from->toDateString(), $to->toDateString()];

        $rows = Supplier::query()
            ->addSelect(['purchased' => Purchase::selectRaw('COALESCE(SUM(total), 0)')->whereColumn('supplier_id', 'suppliers.id')
                ->whereNotIn('status', ['draft', 'submitted', 'cancelled'])->whereIn('store_id', $scope)->whereBetween('purchase_date', $range)])
            ->addSelect(['orders' => Purchase::selectRaw('COUNT(*)')->whereColumn('supplier_id', 'suppliers.id')
                ->whereNotIn('status', ['draft', 'submitted', 'cancelled'])->whereIn('store_id', $scope)->whereBetween('purchase_date', $range)])
            ->addSelect(['returned' => PurchaseReturn::selectRaw('COALESCE(SUM(total), 0)')->whereColumn('supplier_id', 'suppliers.id')
                ->where('status', 'posted')->whereIn('store_id', $scope)->whereBetween('return_date', $range)])
            ->addSelect(['paid' => SupplierPayment::selectRaw('COALESCE(SUM(amount), 0)')->whereColumn('supplier_id', 'suppliers.id')
                ->whereNull('voided_at')->whereIn('store_id', $scope)->whereBetween('payment_date', $range)])
            ->addSelect(['balance' => Purchase::selectRaw('COALESCE(SUM(balance), 0)')->whereColumn('supplier_id', 'suppliers.id')
                ->whereIn('status', ['received', 'partially_received', 'partially_paid'])->whereIn('store_id', $scope)])
            ->orderByDesc('purchased')->orderBy('name')->get()
            ->filter(fn ($s) => $s->purchased > 0 || $s->returned > 0 || $s->paid > 0 || $s->balance != 0)
            ->values()
            ->map(fn ($s, $i) => [
                'rank' => $i + 1, 'supplier' => $s->name, 'supplier_url' => route('suppliers.show', $s), 'code' => $s->code, 'orders' => (int) $s->orders,
                'purchased' => (float) $s->purchased, 'returned' => (float) $s->returned, 'net' => (float) $s->purchased - (float) $s->returned,
                'paid' => (float) $s->paid, 'balance' => (float) $s->balance,
            ]);

        return [
            'filters' => [$storeFilter, ...$periodFilters],
            'kpis' => [
                ['label' => __('Active suppliers'), 'value' => number_format($rows->count()), 'icon' => 'building-storefront'],
                ['label' => __('Purchased'), 'value' => money($rows->sum('purchased')), 'hint' => __(':count orders', ['count' => $rows->sum('orders')]), 'icon' => 'shopping-cart', 'tone' => 'info'],
                ['label' => __('Paid'), 'value' => money($rows->sum('paid')), 'icon' => 'banknotes', 'tone' => 'success'],
                ['label' => __('Balance owed'), 'value' => money($rows->sum('balance')), 'icon' => 'currency', 'tone' => 'danger'],
            ],
            'columns' => [
                ['key' => 'rank', 'label' => __('#'), 'type' => 'int'], ['key' => 'supplier', 'label' => __('Supplier'), 'type' => 'link'], ['key' => 'code', 'label' => __('Code')], ['key' => 'orders', 'label' => __('Orders'), 'type' => 'int'],
                ['key' => 'purchased', 'label' => __('Purchased'), 'type' => 'money'], ['key' => 'returned', 'label' => __('Returned'), 'type' => 'money'], ['key' => 'net', 'label' => __('Net'), 'type' => 'money'],
                ['key' => 'paid', 'label' => __('Paid'), 'type' => 'money'], ['key' => 'balance', 'label' => __('Balance owed'), 'type' => 'money'],
            ],
            'rows' => $rows, 'totals' => ['purchased', 'returned', 'net', 'paid', 'balance'],
        ];
    }

    private function supplierStatement(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 90);
        $suppliers = Supplier::query()->orderBy('name')->pluck('name', 'id')->all();
        $supplierId = $request->integer('supplier_id') ?: null;
        $supplier = $supplierId ? Supplier::find($supplierId) : null;

        $tx = collect();
        if ($supplier) {
            Purchase::query()->where('supplier_id', $supplier->id)->whereIn('store_id', $scope)
                ->whereIn('status', ['received', 'partially_received', 'partially_paid', 'paid'])->get()
                ->each(fn ($p) => $tx->push(['date' => ($p->received_at ?? $p->purchase_date)->copy(), 'type' => __('Purchase received'), 'type_tone' => 'info',
                    'number' => $p->number, 'number_url' => route('purchases.show', $p), 'reference' => $p->supplier_invoice_number, 'credit' => (float) $p->total, 'debit' => 0.0]));
            PurchaseReturn::query()->where('supplier_id', $supplier->id)->whereIn('store_id', $scope)->where('status', 'posted')->get()
                ->each(fn ($r) => $tx->push(['date' => ($r->posted_at ?? $r->return_date)->copy(), 'type' => __('Return'), 'type_tone' => 'warning',
                    'number' => $r->number, 'number_url' => route('purchase-returns.show', $r), 'reference' => null, 'credit' => 0.0, 'debit' => (float) $r->total]));
            SupplierPayment::query()->where('supplier_id', $supplier->id)->whereIn('store_id', $scope)->whereNull('voided_at')->get()
                ->each(fn ($p) => $tx->push(['date' => $p->payment_date->copy(), 'type' => __('Payment'), 'type_tone' => 'success',
                    'number' => $p->number, 'number_url' => route('supplier-payments.show', $p), 'reference' => trim((SupplierPayment::METHODS[$p->method] ?? $p->method).' '.$p->reference), 'credit' => 0.0, 'debit' => (float) $p->amount]));
        }
        $tx = $tx->sortBy('date')->values();
        $opening = $tx->filter(fn ($t) => $t['date']->lt($from))->sum(fn ($t) => $t['credit'] - $t['debit']);
        $balance = $opening;
        $rows = $tx->filter(fn ($t) => $t['date']->between($from, $to))->values()->map(function ($t) use (&$balance) {
            $balance += $t['credit'] - $t['debit'];

            return $t + ['balance' => $balance];
        });

        return [
            'filters' => [
                ['name' => 'supplier_id', 'label' => __('Supplier'), 'type' => 'select', 'options' => $suppliers, 'placeholder' => __('— Choose a supplier —'), 'value' => $supplierId, 'width' => 'w-64'],
                $storeFilter, ...$periodFilters,
            ],
            'kpis' => [
                ['label' => __('Opening balance'), 'value' => money($opening), 'hint' => __('Owed on :date', ['date' => $from->format('d M Y')]), 'icon' => 'clock', 'tone' => 'slate'],
                ['label' => __('Received (credit)'), 'value' => money($rows->sum('credit')), 'icon' => 'shopping-cart', 'tone' => 'info'],
                ['label' => __('Returns & payments (debit)'), 'value' => money($rows->sum('debit')), 'icon' => 'banknotes', 'tone' => 'success'],
                ['label' => __('Closing balance'), 'value' => money($balance), 'hint' => $supplier ? __('Owed to :name', ['name' => $supplier->name]) : __('Pick a supplier'), 'icon' => 'currency', 'tone' => 'danger'],
            ],
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'], ['key' => 'type', 'label' => __('Type'), 'type' => 'badge'], ['key' => 'number', 'label' => __('Document'), 'type' => 'link'], ['key' => 'reference', 'label' => __('Reference')],
                ['key' => 'credit', 'label' => __('Credit'), 'type' => 'money'], ['key' => 'debit', 'label' => __('Debit'), 'type' => 'money'], ['key' => 'balance', 'label' => __('Balance'), 'type' => 'money'],
            ],
            'rows' => $rows, 'totals' => ['credit', 'debit'],
            'empty' => $supplier ? __('No transactions for this supplier in the period.') : __('Choose a supplier to see the statement.'),
            'subtitle' => $supplier ? $supplier->name.' · '.$from->format('d M Y').' – '.$to->format('d M Y') : null,
        ];
    }

    // ---- Sales ------------------------------------------------------------------------

    private function salesByProduct(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 30);
        [$categoryId, $categoryFilter] = $this->categoryFilter($request);

        $rows = $this->salesAggregate($scope, $from, $to, $categoryId)
            ->selectRaw('products.id as product_id, products.name as product, products.sku, product_variants.name as variant, product_variants.sku as variant_sku, categories.name as category')
            ->groupBy('products.id', 'products.name', 'products.sku', 'product_variants.name', 'product_variants.sku', 'categories.name')
            ->orderByDesc('revenue')->get()
            ->map(fn ($r) => $this->salesRow($r) + [
                'product' => $r->product.($r->variant ? ' · '.$r->variant : ''), 'product_url' => route('products.show', $r->product_id),
                'sku' => $r->variant_sku ?: $r->sku, 'category' => $r->category ?? __('Uncategorized'),
            ]);

        return [
            'filters' => [$storeFilter, ...$periodFilters, $categoryFilter],
            'kpis' => $this->salesKpis($rows),
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'category', 'label' => __('Category')],
                ...$this->salesColumns(),
            ],
            'rows' => $rows, 'totals' => ['qty', 'refunded', 'revenue', 'cost', 'margin'],
        ];
    }

    private function salesByCategory(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 30);

        $rows = $this->salesAggregate($scope, $from, $to, null)
            ->selectRaw('categories.name as category, COUNT(DISTINCT products.id) as products')
            ->groupBy('categories.name')->orderByDesc('revenue')->get()
            ->map(fn ($r) => $this->salesRow($r) + ['category' => $r->category ?? __('Uncategorized'), 'products' => (int) $r->products]);

        return [
            'filters' => [$storeFilter, ...$periodFilters],
            'kpis' => $this->salesKpis($rows),
            'columns' => [['key' => 'category', 'label' => __('Category')], ['key' => 'products', 'label' => __('Products'), 'type' => 'int'], ...$this->salesColumns()],
            'rows' => $rows, 'totals' => ['qty', 'refunded', 'revenue', 'cost', 'margin'],
        ];
    }

    // ---- Analysis ---------------------------------------------------------------------

    private function abcAnalysis(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 90);

        $items = $this->salesAggregate($scope, $from, $to, null)
            ->selectRaw('products.id as product_id, products.name as product, products.sku, product_variants.name as variant, product_variants.sku as variant_sku')
            ->groupBy('products.id', 'products.name', 'products.sku', 'product_variants.name', 'product_variants.sku')
            ->orderByDesc('revenue')->get();
        $grand = (float) $items->sum('revenue');
        $running = 0.0;
        $rows = $items->values()->map(function ($r, $i) use (&$running, $grand) {
            $running += (float) $r->revenue;
            $cumulative = $grand > 0 ? $running / $grand * 100 : 0;
            $class = $cumulative <= 70 ? 'A' : ($cumulative <= 90 ? 'B' : 'C');

            return [
                'rank' => $i + 1, 'product' => $r->product.($r->variant ? ' · '.$r->variant : ''), 'product_url' => route('products.show', $r->product_id),
                'sku' => $r->variant_sku ?: $r->sku, 'qty' => (float) $r->qty, 'revenue' => (float) $r->revenue,
                'share' => $grand > 0 ? (float) $r->revenue / $grand * 100 : 0, 'cumulative' => $cumulative,
                'class' => __($class), 'class_tone' => ['A' => 'success', 'B' => 'warning', 'C' => 'slate'][$class],
            ];
        });

        $kpi = fn ($c) => ['label' => __('Class :class', ['class' => __($c)]), 'value' => __(':count products', ['count' => number_format($rows->where('class', __($c))->count())]),
            'hint' => money($rows->where('class', __($c))->sum('revenue')), 'icon' => 'chart-bar', 'tone' => ['A' => 'success', 'B' => 'warning', 'C' => 'slate'][$c]];

        return [
            'filters' => [$storeFilter, ...$periodFilters],
            'kpis' => [['label' => __('Revenue in period'), 'value' => money($grand), 'hint' => __(':count products sold', ['count' => $rows->count()]), 'icon' => 'receipt'], $kpi('A'), $kpi('B'), $kpi('C')],
            'columns' => [
                ['key' => 'rank', 'label' => __('#'), 'type' => 'int'], ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')],
                ['key' => 'qty', 'label' => __('Qty sold'), 'type' => 'qty'], ['key' => 'revenue', 'label' => __('Revenue'), 'type' => 'money'],
                ['key' => 'share', 'label' => __('Share'), 'type' => 'pct'], ['key' => 'cumulative', 'label' => __('Cumulative'), 'type' => 'pct'], ['key' => 'class', 'label' => __('Class'), 'type' => 'badge'],
            ],
            'rows' => $rows, 'totals' => ['qty', 'revenue'],
        ];
    }

    private function stockAgeing(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$categoryId, $categoryFilter] = $this->categoryFilter($request);

        $lastIn = StockMovement::query()->whereIn('store_id', $scope)->where('qty', '>', 0)
            ->selectRaw('product_id, variant_id, store_id, MAX(occurred_at) as last_in')->groupBy('product_id', 'variant_id', 'store_id')->get()
            ->keyBy(fn ($r) => "{$r->product_id}-{$r->variant_id}-{$r->store_id}");

        $rows = StockLevel::query()->with(['product.category', 'variant', 'store'])->whereIn('store_id', $scope)->where('on_hand', '>', 0)
            ->when($categoryId, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
            ->get()
            ->map(function ($l) use ($lastIn) {
                $last = $lastIn->get("{$l->product_id}-{$l->variant_id}-{$l->store_id}")?->last_in;
                $last = $last ? Carbon::parse($last) : null;
                $days = $last ? (int) $last->diffInDays(now()) : null;

                return [
                    'product' => $this->productLabel($l), 'product_url' => route('products.show', $l->product_id),
                    'sku' => $l->variant?->sku ?? $l->product->sku, 'category' => $l->product->category?->name, 'store' => $l->store->name,
                    'on_hand' => (float) $l->on_hand, 'last_in' => $last, 'days' => $days,
                    'bucket' => $this->ageBucket($days), 'bucket_tone' => $this->ageTone($days), 'value' => (float) $l->on_hand * (float) $l->avg_cost,
                ];
            })->sortByDesc('days')->values();

        $bucketKpi = fn ($name, $tone) => ['label' => __(':bucket days', ['bucket' => __($name)]), 'value' => __(':count lines', ['count' => number_format($rows->where('bucket', __($name))->count())]),
            'hint' => __(':amount at cost', ['amount' => money($rows->where('bucket', __($name))->sum('value'))]), 'icon' => 'clock', 'tone' => $tone];

        return [
            'filters' => [$storeFilter, $categoryFilter],
            'kpis' => [$bucketKpi('0-30', 'success'), $bucketKpi('31-60', 'info'), $bucketKpi('61-90', 'warning'), $bucketKpi('90+', 'danger')],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'category', 'label' => __('Category')], ['key' => 'store', 'label' => __('Store')],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'], ['key' => 'last_in', 'label' => __('Last received'), 'type' => 'date'], ['key' => 'days', 'label' => __('Days'), 'type' => 'int'],
                ['key' => 'bucket', 'label' => __('Bucket'), 'type' => 'badge'], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'totals' => ['on_hand', 'value'],
        ];
    }

    private function deadStock(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$categoryId, $categoryFilter] = $this->categoryFilter($request);
        $days = max(1, $request->integer('days') ?: 60);
        $cutoff = now()->subDays($days);

        $lastSale = StockMovement::query()->whereIn('store_id', $scope)->where('type', 'sale')
            ->selectRaw('product_id, variant_id, store_id, MAX(occurred_at) as last_sale')->groupBy('product_id', 'variant_id', 'store_id')->get()
            ->keyBy(fn ($r) => "{$r->product_id}-{$r->variant_id}-{$r->store_id}");

        $rows = StockLevel::query()->with(['product.category', 'variant', 'store'])->whereIn('store_id', $scope)->where('on_hand', '>', 0)
            ->when($categoryId, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $categoryId)))
            ->get()
            ->map(function ($l) use ($lastSale) {
                $last = $lastSale->get("{$l->product_id}-{$l->variant_id}-{$l->store_id}")?->last_sale;

                return ['level' => $l, 'last' => $last ? Carbon::parse($last) : null];
            })
            ->filter(fn ($x) => $x['last'] === null || $x['last']->lt($cutoff))
            ->map(fn ($x) => [
                'product' => $this->productLabel($x['level']), 'product_url' => route('products.show', $x['level']->product_id),
                'sku' => $x['level']->variant?->sku ?? $x['level']->product->sku, 'category' => $x['level']->product->category?->name, 'store' => $x['level']->store->name,
                'on_hand' => (float) $x['level']->on_hand, 'last_sale' => $x['last'], 'days' => $x['last'] ? (int) $x['last']->diffInDays(now()) : null,
                'value' => (float) $x['level']->on_hand * (float) $x['level']->avg_cost,
            ])->sortByDesc(fn ($r) => $r['days'] ?? PHP_INT_MAX)->values();

        return [
            'filters' => [$storeFilter, $categoryFilter, ['name' => 'days', 'label' => __('No sale in (days)'), 'type' => 'number', 'value' => $days, 'width' => 'w-36']],
            'kpis' => [
                ['label' => __('Dead-stock lines'), 'value' => number_format($rows->count()), 'hint' => __('No sale in :days days', ['days' => $days]), 'icon' => 'archive-box', 'tone' => 'warning'],
                ['label' => __('Never sold'), 'value' => number_format($rows->whereNull('last_sale')->count()), 'icon' => 'exclamation', 'tone' => 'danger'],
                ['label' => __('Units tied up'), 'value' => qty($rows->sum('on_hand')), 'icon' => 'cube', 'tone' => 'info'],
                ['label' => __('Value tied up'), 'value' => money($rows->sum('value')), 'icon' => 'currency', 'tone' => 'slate', 'cost' => true],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')], ['key' => 'category', 'label' => __('Category')], ['key' => 'store', 'label' => __('Store')],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'], ['key' => 'last_sale', 'label' => __('Last sale'), 'type' => 'date'], ['key' => 'days', 'label' => __('Days since'), 'type' => 'int'],
                ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'totals' => ['on_hand', 'value'],
            'note' => __('"Last sale" is blank when the product has never sold at that store.'),
        ];
    }

    private function inventoryTurnover(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 365);
        $periodDays = max(1, (int) $from->diffInDays($to) + 1);

        $cogs = $this->salesAggregate($scope, $from, $to, null)
            ->selectRaw('products.id as product_id, product_variants.id as variant_id')
            ->groupBy('products.id', 'product_variants.id')->get()->keyBy(fn ($r) => "{$r->product_id}-{$r->variant_id}");
        $stock = StockLevel::query()->whereIn('store_id', $scope)
            ->selectRaw('product_id, variant_id, SUM(on_hand) as on_hand, SUM(on_hand * avg_cost) as value')->groupBy('product_id', 'variant_id')->get()
            ->keyBy(fn ($r) => "{$r->product_id}-{$r->variant_id}");
        $products = Product::query()->with('variants')->whereIn('id', $stock->pluck('product_id')->merge($cogs->pluck('product_id'))->unique())->get()->keyBy('id');

        $rows = $stock->keys()->merge($cogs->keys())->unique()->map(function ($key) use ($cogs, $stock, $products, $periodDays) {
            $s = $stock->get($key);
            $c = $cogs->get($key);
            $productId = (int) ($s ? $s->product_id : $c->product_id);
            $variantId = $s ? $s->variant_id : $c->variant_id;
            $product = $products->get($productId);
            $variant = $variantId ? $product?->variants->firstWhere('id', $variantId) : null;
            $value = (float) ($s->value ?? 0);
            $cogsPeriod = (float) ($c->cogs ?? 0);
            $turnover = $value > 0 ? ($cogsPeriod * 365 / $periodDays) / $value : null;

            return [
                'product' => ($product?->name ?? __('Product #:id', ['id' => $productId])).($variant ? ' · '.$variant->name : ''), 'product_url' => route('products.show', $productId),
                'sku' => $variant?->sku ?? $product?->sku, 'qty_sold' => (float) ($c->qty ?? 0), 'on_hand' => (float) ($s->on_hand ?? 0),
                'cogs' => $cogsPeriod, 'value' => $value, 'turnover' => $turnover,
                'days_cover' => $turnover && $turnover > 0 ? 365 / $turnover : null,
            ];
        })->filter(fn ($r) => $r['cogs'] > 0 || $r['value'] > 0)->sortByDesc('turnover')->values();

        $totalValue = $rows->sum('value');
        $totalAnnual = $rows->sum('cogs') * 365 / $periodDays;

        return [
            'filters' => [$storeFilter, ...$periodFilters],
            'kpis' => [
                ['label' => __('COGS in period'), 'value' => money($rows->sum('cogs')), 'hint' => __(':days days', ['days' => $periodDays]), 'icon' => 'receipt', 'tone' => 'info', 'cost' => true],
                ['label' => __('Inventory value'), 'value' => money($totalValue), 'hint' => __('Current value used as the average'), 'icon' => 'currency', 'tone' => 'success', 'cost' => true],
                ['label' => __('Overall turnover'), 'value' => $totalValue > 0 ? number_format($totalAnnual / $totalValue, 2).'×' : __('—'), 'hint' => __('Annualised'), 'icon' => 'arrow-path'],
                ['label' => __('Days of cover'), 'value' => $totalAnnual > 0 ? number_format(365 * $totalValue / $totalAnnual, 0) : __('—'), 'icon' => 'clock', 'tone' => 'warning'],
            ],
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'link'], ['key' => 'sku', 'label' => __('SKU')],
                ['key' => 'qty_sold', 'label' => __('Qty sold'), 'type' => 'qty'], ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'qty'],
                ['key' => 'cogs', 'label' => __('COGS'), 'type' => 'money', 'cost' => true], ['key' => 'value', 'label' => __('Inventory value'), 'type' => 'money', 'cost' => true],
                ['key' => 'turnover', 'label' => __('Turnover (annual)'), 'type' => 'ratio'], ['key' => 'days_cover', 'label' => __('Days of cover'), 'type' => 'int'],
            ],
            'rows' => $rows, 'totals' => ['qty_sold', 'on_hand', 'cogs', 'value'],
            'note' => __('Turnover = COGS in the period, annualised, ÷ current inventory value (used as the average). Days of cover = 365 ÷ turnover.'),
        ];
    }

    private function shrinkage(Request $request): array
    {
        [$scope, $storeFilter] = $this->storeFilter($request);
        [$from, $to, $periodFilters] = $this->periodFilter($request, 90);

        $rows = StockMovement::query()
            ->join('stock_adjustments', 'stock_adjustments.id', '=', 'stock_movements.reference_id')
            ->join('adjustment_reasons', 'adjustment_reasons.id', '=', 'stock_adjustments.reason_id')
            ->join('stores', 'stores.id', '=', 'stock_movements.store_id')
            ->where('stock_movements.reference_type', 'stock_adjustment')->where('stock_movements.type', 'adjustment')->where('stock_movements.qty', '<', 0)
            ->whereIn('adjustment_reasons.code', self::SHRINKAGE_REASONS)
            ->whereIn('stock_movements.store_id', $scope)->whereBetween('stock_movements.occurred_at', [$from, $to])
            ->selectRaw('adjustment_reasons.name as reason, stores.name as store, COUNT(*) as `lines`, SUM(-stock_movements.qty) as qty, SUM(-stock_movements.qty * stock_movements.unit_cost) as value')
            ->groupBy('adjustment_reasons.name', 'stores.name')->orderByDesc('value')->get()
            ->map(fn ($r) => ['reason' => $r->reason, 'store' => $r->store, 'lines' => (int) $r->lines, 'qty' => (float) $r->qty, 'value' => (float) $r->value]);

        $byReason = $rows->groupBy('reason')->map(fn ($g) => $g->sum('value'))->sortDesc();

        return [
            'filters' => [$storeFilter, ...$periodFilters],
            'kpis' => [
                ['label' => __('Write-off lines'), 'value' => number_format($rows->sum('lines')), 'icon' => 'trash', 'tone' => 'danger'],
                ['label' => __('Units written off'), 'value' => qty($rows->sum('qty')), 'icon' => 'arrow-down', 'tone' => 'warning'],
                ['label' => __('Shrinkage value'), 'value' => money($rows->sum('value')), 'icon' => 'currency', 'tone' => 'danger', 'cost' => true],
                ['label' => __('Top reason'), 'value' => $byReason->keys()->first() ?? __('—'), 'hint' => $byReason->isNotEmpty() ? money($byReason->first()) : null, 'icon' => 'exclamation', 'tone' => 'slate'],
            ],
            'columns' => [
                ['key' => 'store', 'label' => __('Store')], ['key' => 'lines', 'label' => __('Lines'), 'type' => 'int'], ['key' => 'qty', 'label' => __('Units'), 'type' => 'qty'], ['key' => 'value', 'label' => __('Value'), 'type' => 'money', 'cost' => true],
            ],
            'rows' => $rows, 'groupBy' => 'reason', 'totals' => ['lines', 'qty', 'value'],
            'note' => __('Counts posted adjustments whose reason is Damaged, Expired, Theft, Sample or Internal use. Stock-take corrections are not shrinkage.'),
        ];
    }

    // ---- Shared helpers ---------------------------------------------------------------

    /** Sale lines of completed sales in the period, joined to products and categories, with the common aggregates. */
    private function salesAggregate(array $scope, Carbon $from, Carbon $to, ?int $categoryId)
    {
        return SaleLine::query()
            ->join('sales', 'sales.id', '=', 'sale_lines.sale_id')
            ->join('products', 'products.id', '=', 'sale_lines.product_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'sale_lines.variant_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales.status', 'completed')->whereIn('sales.store_id', $scope)->whereBetween('sales.sold_at', [$from, $to])
            ->when($categoryId, fn ($q) => $q->where('products.category_id', $categoryId))
            ->selectRaw('SUM(sale_lines.qty) as qty, SUM(sale_lines.refunded_qty) as refunded, SUM(sale_lines.line_total) as revenue, SUM(sale_lines.qty * sale_lines.unit_cost) as cogs');
    }

    private function salesRow($r): array
    {
        $revenue = (float) $r->revenue;
        $cost = (float) $r->cogs;

        return ['qty' => (float) $r->qty, 'refunded' => (float) $r->refunded, 'revenue' => $revenue, 'cost' => $cost,
            'margin' => $revenue - $cost, 'margin_pct' => $revenue > 0 ? ($revenue - $cost) / $revenue * 100 : null];
    }

    private function salesColumns(): array
    {
        return [
            ['key' => 'qty', 'label' => __('Qty sold'), 'type' => 'qty'], ['key' => 'refunded', 'label' => __('Refunded'), 'type' => 'qty'], ['key' => 'revenue', 'label' => __('Revenue'), 'type' => 'money'],
            ['key' => 'cost', 'label' => __('Cost'), 'type' => 'money', 'cost' => true], ['key' => 'margin', 'label' => __('Margin'), 'type' => 'money', 'cost' => true], ['key' => 'margin_pct', 'label' => __('Margin %'), 'type' => 'pct', 'cost' => true],
        ];
    }

    private function salesKpis(Collection $rows): array
    {
        $revenue = $rows->sum('revenue');
        $margin = $rows->sum('margin');

        return [
            ['label' => __('Revenue'), 'value' => money($revenue), 'hint' => __(':count units', ['count' => qty($rows->sum('qty'))]), 'icon' => 'receipt'],
            ['label' => __('Cost of goods'), 'value' => money($rows->sum('cost')), 'icon' => 'currency', 'tone' => 'slate', 'cost' => true],
            ['label' => __('Gross margin'), 'value' => money($margin), 'hint' => $revenue > 0 ? number_format($margin / $revenue * 100, 1).'%' : null, 'icon' => 'chart-bar', 'tone' => 'success', 'cost' => true],
            ['label' => __('Refunded units'), 'value' => qty($rows->sum('refunded')), 'icon' => 'arrow-path', 'tone' => 'warning'],
        ];
    }

    private function productLabel(StockLevel $level): string
    {
        return ($level->product?->name ?? __('Product #:id', ['id' => $level->product_id])).($level->variant ? ' · '.$level->variant->name : '');
    }

    private function ageBucket(?int $days): string
    {
        return match (true) { $days === null => __('Unknown'), $days <= 30 => __('0-30'), $days <= 60 => __('31-60'), $days <= 90 => __('61-90'), default => __('90+') };
    }

    private function ageTone(?int $days): string
    {
        return match (true) { $days === null => 'slate', $days <= 30 => 'success', $days <= 60 => 'info', $days <= 90 => 'warning', default => 'danger' };
    }

    /** [store ids in scope, filter definition]. All stores only with reports.cross_store (FR-RPT-03). */
    private function storeFilter(Request $request): array
    {
        $user = $request->user();
        $stores = accessible_stores();
        $cross = $user->hasPermission('reports.cross_store');
        $selected = $request->integer('store_id') ?: null;
        if ($selected && $stores->contains('id', $selected)) {
            $scope = [$selected];
        } elseif ($cross) {
            $scope = $stores->pluck('id')->all();
            $selected = null;
        } else {
            $selected = current_store()?->id;
            $scope = $selected ? [$selected] : [];
        }

        return [$scope, [
            'name' => 'store_id', 'label' => __('Store'), 'type' => 'select', 'options' => $stores->pluck('name', 'id')->all(),
            'placeholder' => $cross ? __('All stores') : null, 'value' => $selected, 'width' => 'w-56',
        ]];
    }

    /** [from, to, two date filter definitions]; defaults to the last $days days. */
    private function periodFilter(Request $request, int $days): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : today()->subDays($days - 1);
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : today()->endOfDay();

        return [$from, $to, [
            ['name' => 'from', 'label' => __('From'), 'type' => 'date', 'value' => $from->toDateString(), 'width' => 'w-40'],
            ['name' => 'to', 'label' => __('To'), 'type' => 'date', 'value' => $to->toDateString(), 'width' => 'w-40'],
        ]];
    }

    private function categoryFilter(Request $request): array
    {
        $options = [];
        foreach (Category::tree() as $c) {
            $options[$c->id] = str_repeat('— ', $c->depth).$c->name;
        }
        $id = $request->integer('category_id') ?: null;

        return [$id, ['name' => 'category_id', 'label' => __('Category'), 'type' => 'select', 'options' => $options, 'placeholder' => __('All categories'), 'value' => $id, 'width' => 'w-56']];
    }

    /** Page or CSV from a report definition; drops cost columns without products.update_cost. */
    private function render(Request $request, string $slug, array $data)
    {
        $canCost = $request->user()->hasPermission('products.update_cost');
        $data = array_merge(['filters' => [], 'kpis' => [], 'columns' => [], 'rows' => collect(), 'totals' => [], 'groupBy' => null, 'note' => null, 'empty' => null, 'subtitle' => null], $data);
        $data['columns'] = array_values(array_filter($data['columns'], fn ($c) => $canCost || empty($c['cost'])));
        $data['kpis'] = array_values(array_filter($data['kpis'], fn ($k) => $canCost || empty($k['cost'])));
        $keys = array_column($data['columns'], 'key');
        $data['totals'] = array_values(array_intersect($data['totals'], $keys));
        $data['sums'] = collect($data['totals'])->mapWithKeys(fn ($k) => [$k => $data['rows']->sum($k)])->all();

        if ($request->boolean('export')) {
            abort_unless($request->user()->hasPermission('reports.export'), 403);
            $headers = array_merge($data['groupBy'] ? [__(Str::headline($data['groupBy']))] : [], array_column($data['columns'], 'label'));
            $rows = $data['rows']->map(fn ($row) => array_merge(
                $data['groupBy'] ? [$row[$data['groupBy']] ?? ''] : [],
                array_map(fn ($c) => $this->csvCell($row[$c['key']] ?? null, $c['type'] ?? 'text'), $data['columns'])
            ));

            return CsvExport::stream('report-'.$slug, $headers, $rows);
        }

        return view('reports.show', $data + ['slug' => $slug, 'report' => self::REPORTS[$slug]]);
    }

    private function csvCell(mixed $v, string $type): mixed
    {
        if ($v === null) {
            return '';
        }

        return match ($type) {
            'money' => number_format((float) $v, 2, '.', ''),
            'qty' => qty($v),
            'pct', 'ratio' => number_format((float) $v, 2, '.', ''),
            'date' => $v instanceof Carbon ? $v->toDateString() : (string) $v,
            'datetime' => $v instanceof Carbon ? $v->format('Y-m-d H:i') : (string) $v,
            default => $v,
        };
    }
}
