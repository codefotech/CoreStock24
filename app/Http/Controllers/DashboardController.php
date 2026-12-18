<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Services\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Landing page: live KPIs, low-stock list, expiring batches, recent activity (FR-ALR-05). */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $storeIds = $user->accessibleStoreIds();
        $storeId = $request->integer('store_id') ?: null;
        $scope = $storeId && in_array($storeId, $storeIds) ? [$storeId] : $storeIds;

        $levels = StockLevel::query()->whereIn('store_id', $scope);

        $kpis = [
            'products' => Product::active()->count(),
            'units_in_stock' => (clone $levels)->where('on_hand', '>', 0)->sum('on_hand'),
            'stock_value' => (clone $levels)->where('on_hand', '>', 0)->sum(DB::raw('on_hand * avg_cost')),
            'low_stock' => $this->lowStockQuery($scope)->count(),
            'oversold' => (clone $levels)->where('on_hand', '<', 0)->count(),
            'in_transit' => StockTransfer::where('status', 'in_transit')->where(fn ($q) => $q->whereIn('from_store_id', $scope)->orWhereIn('to_store_id', $scope))->count(),
            'open_purchases' => Purchase::whereIn('store_id', $scope)->whereIn('status', ['draft', 'submitted', 'partially_received'])->count(),
            'payables' => Purchase::whereIn('store_id', $scope)->whereIn('status', ['received', 'partially_received', 'partially_paid'])->sum('balance'),
            'expiring' => Batch::whereIn('store_id', $scope)->notArchived()->where('on_hand', '>', 0)->expiringSoon()->count(),
            'expired' => Batch::whereIn('store_id', $scope)->notArchived()->where('on_hand', '>', 0)->expired()->count(),
            'sales_today' => Sale::whereIn('store_id', $scope)->whereDate('sold_at', today())->where('status', 'completed')->sum('total'),
            'sales_count_today' => Sale::whereIn('store_id', $scope)->whereDate('sold_at', today())->where('status', 'completed')->count(),
        ];

        $lowStock = $this->lowStockQuery($scope)->with(['product', 'variant', 'store'])->limit(8)->get();

        $expiring = Batch::with(['product', 'store'])->whereIn('store_id', $scope)->notArchived()->where('on_hand', '>', 0)
            ->whereNotNull('expires_at')->whereDate('expires_at', '<=', today()->addDays(Settings::expiringSoonDays()))
            ->orderBy('expires_at')->limit(6)->get();

        $recent = StockMovement::with(['product', 'variant', 'store', 'user'])->whereIn('store_id', $scope)
            ->orderByDesc('id')->limit(10)->get();

        // 14-day in / out chart
        $from = today()->subDays(13);
        $daily = StockMovement::query()->whereIn('store_id', $scope)->where('occurred_at', '>=', $from)
            ->selectRaw('DATE(occurred_at) as day, SUM(CASE WHEN qty > 0 THEN qty ELSE 0 END) as units_in, SUM(CASE WHEN qty < 0 THEN -qty ELSE 0 END) as units_out')
            ->groupBy('day')->pluck('units_in', 'day')->all();
        $dailyOut = StockMovement::query()->whereIn('store_id', $scope)->where('occurred_at', '>=', $from)
            ->selectRaw('DATE(occurred_at) as day, SUM(CASE WHEN qty < 0 THEN -qty ELSE 0 END) as units_out')
            ->groupBy('day')->pluck('units_out', 'day')->all();
        $chart = ['labels' => [], 'in' => [], 'out' => []];
        for ($d = $from->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->toDateString();
            $chart['labels'][] = $d->translatedFormat('d M');
            $chart['in'][] = (float) ($daily[$key] ?? 0);
            $chart['out'][] = (float) ($dailyOut[$key] ?? 0);
        }

        $salesByDay = Sale::query()->whereIn('store_id', $scope)->where('status', 'completed')->where('sold_at', '>=', $from)
            ->selectRaw('DATE(sold_at) as day, SUM(total) as total')->groupBy('day')->pluck('total', 'day')->all();
        $chart['sales'] = [];
        for ($d = $from->copy(); $d->lte(today()); $d->addDay()) {
            $chart['sales'][] = (float) ($salesByDay[$d->toDateString()] ?? 0);
        }

        $topSuppliers = Supplier::query()->withSum(['purchases as outstanding' => fn ($q) => $q->whereIn('status', ['received', 'partially_received', 'partially_paid'])], 'balance')
            ->orderByDesc('outstanding')->limit(5)->get();

        $inTransit = StockTransfer::with(['fromStore', 'toStore'])->where('status', 'in_transit')
            ->where(fn ($q) => $q->whereIn('from_store_id', $scope)->orWhereIn('to_store_id', $scope))->latest('dispatched_at')->limit(5)->get();

        return view('dashboard.index', compact('kpis', 'lowStock', 'expiring', 'recent', 'chart', 'topSuppliers', 'inTransit', 'storeId'));
    }

    /** JSON counts for the 30-second auto refresh (FR-ALR-05). */
    public function counts(Request $request)
    {
        $scope = $request->user()->accessibleStoreIds();

        return response()->json([
            'low_stock' => $this->lowStockQuery($scope)->count(),
            'oversold' => StockLevel::whereIn('store_id', $scope)->where('on_hand', '<', 0)->count(),
            'in_transit' => StockTransfer::where('status', 'in_transit')->where(fn ($q) => $q->whereIn('from_store_id', $scope)->orWhereIn('to_store_id', $scope))->count(),
            'expiring' => Batch::whereIn('store_id', $scope)->notArchived()->where('on_hand', '>', 0)->expiringSoon()->count(),
        ]);
    }

    /** Global search box: products, documents, suppliers. */
    public function search(Request $request)
    {
        $q = trim((string) $request->get('q'));
        $user = $request->user();
        $stores = $user->accessibleStoreIds();
        $none = collect();
        // Each group only for users with its permission, and documents only from their stores (FR-SEC-01).
        $results = ['products' => $none, 'purchases' => $none, 'transfers' => $none, 'sales' => $none, 'suppliers' => $none];
        if ($q !== '') {
            if ($user->can('products.view')) {
                $results['products'] = Product::where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', $q))->limit(10)->get();
                $results['transfers'] = StockTransfer::where('number', 'like', "%{$q}%")
                    ->where(fn ($w) => $w->whereIn('from_store_id', $stores)->orWhereIn('to_store_id', $stores))->limit(5)->get();
            }
            if ($user->can('purchases.view')) {
                $results['purchases'] = Purchase::whereIn('store_id', $stores)
                    ->where(fn ($w) => $w->where('number', 'like', "%{$q}%")->orWhere('supplier_invoice_number', 'like', "%{$q}%"))->limit(5)->get();
            }
            if ($user->can('sales.view')) {
                $results['sales'] = Sale::whereIn('store_id', $stores)->where('number', 'like', "%{$q}%")->limit(5)->get();
            }
            if ($user->can('suppliers.view')) {
                $results['suppliers'] = Supplier::where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))->limit(5)->get();
            }
        }

        return view('dashboard.search', compact('q', 'results'));
    }

    /** Low stock = on hand <= effective reorder level and reorder level > 0 (BR-REP-02). */
    private function lowStockQuery(array $storeIds)
    {
        return StockLevel::query()
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->whereIn('stock_levels.store_id', $storeIds)
            ->where('products.is_active', true)
            ->whereRaw('COALESCE(stock_levels.reorder_level_override, products.reorder_level) > 0')
            ->whereRaw('stock_levels.on_hand <= COALESCE(stock_levels.reorder_level_override, products.reorder_level)')
            ->select('stock_levels.*')
            ->orderByRaw('(stock_levels.on_hand - COALESCE(stock_levels.reorder_level_override, products.reorder_level)) ASC');
    }
}
