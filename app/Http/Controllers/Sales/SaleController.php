<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\CsvExport;
use App\Services\Documents\CompleteSale;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M15 - Sales (FR-SAL-01..07). The counter screen and the list; the POS posts through the API. */
class SaleController extends Controller
{
    public const CHANNELS = ['counter' => 'Counter', 'api' => 'API / POS', 'online' => 'Online'];

    public function index(Request $request)
    {
        $scope = $this->scope($request);
        $sales = $this->filtered($request, $scope)->with(['store', 'user'])->withCount('lines')
            ->orderByDesc('sold_at')->orderByDesc('id')->paginate(25)->withQueryString();

        $today = Sale::query()->whereIn('store_id', $scope)->where('status', 'completed')->whereDate('sold_at', today());
        $period = $this->filtered($request, $scope)->where('status', 'completed');
        $kpis = [
            'today_total' => (clone $today)->sum('total'),
            'today_count' => (clone $today)->count(),
            'period_total' => (clone $period)->sum('total'),
            'period_count' => (clone $period)->count(),
            'period_margin' => (clone $period)->selectRaw('COALESCE(SUM(total - cost_total), 0) as m')->value('m'),
        ];

        return view('sales.sales.index', ['sales' => $sales, 'kpis' => $kpis, 'channels' => array_map(fn ($label) => __($label), self::CHANNELS)]);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request, $this->scope($request))->with(['store', 'user'])->withCount('lines')
            ->orderByDesc('sold_at')->get()
            ->map(fn ($s) => [$s->number, $s->sold_at->format('Y-m-d H:i'), $s->store->name, $s->customer_name, isset(self::CHANNELS[$s->channel]) ? __(self::CHANNELS[$s->channel]) : $s->channel,
                $s->lines_count, number_format($s->subtotal, 2, '.', ''), number_format($s->discount, 2, '.', ''), number_format($s->tax, 2, '.', ''),
                number_format($s->total, 2, '.', ''), $s->status, $s->user?->name]);

        return CsvExport::stream('sales', [__('Number'), __('Sold at'), __('Store'), __('Customer'), __('Channel'), __('Items'), __('Subtotal'), __('Discount'), __('Tax'), __('Total'), __('Status'), __('Cashier')], $rows);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->hasPermission('sales.create'), 403);
        $stores = accessible_stores()->where('is_active', true);
        $storeId = $request->integer('store_id') ?: null;
        $store = ($storeId && $stores->firstWhere('id', $storeId)) ? $stores->firstWhere('id', $storeId) : current_store();

        return view('sales.sales.create', [
            'stores' => $stores,
            'store' => $store,
            'oldLines' => array_values(old('lines', [])),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPermission('sales.create'), 403);

        $data = $request->validate([
            'store_id' => ['required', 'exists:stores,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'sold_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'exists:product_variants,id'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.tax_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.batch_id' => ['nullable', 'exists:batches,id'],
        ], [], ['lines.*.qty' => __('quantity'), 'lines.*.unit_price' => __('unit price')]);

        $store = Store::findOrFail($data['store_id']);
        abort_unless($user->canAccessStore($store), 403, __('You do not have access to this store.'));

        $sale = app(CompleteSale::class)->handle($store, $user, array_values($data['lines']), [
            'customer_name' => $data['customer_name'] ?? null,
            'sold_at' => $data['sold_at'] ?? now(),
            'notes' => $data['notes'] ?? null,
            'channel' => 'counter',
        ]);

        return redirect()->route('sales.show', $sale)->with('success', __('Sale :number completed.', ['number' => $sale->number]));
    }

    public function show(Request $request, Sale $sale)
    {
        abort_unless($request->user()->canAccessStore($sale->store_id), 403);
        $sale->load(['store', 'user', 'lines.product', 'lines.variant', 'lines.batch', 'refunds.reason', 'refunds.user']);
        $movements = StockMovement::with(['product', 'variant', 'batch'])
            ->where('reference_type', 'sale')->where('reference_id', $sale->id)->orderBy('id')->get();
        $refundable = $sale->lines->sum(fn ($l) => $l->refundableQty()) > 0 && $sale->status === 'completed';

        return view('sales.sales.show', compact('sale', 'movements', 'refundable'));
    }

    // ---------------------------------------------------------------------------------

    /** Store ids the list may show: the chosen store if accessible, else every accessible store (FR-SEC-01). */
    private function scope(Request $request): array
    {
        $ids = $request->user()->accessibleStoreIds();
        $storeId = $request->integer('store_id');

        return $storeId && in_array($storeId, $ids, true) ? [$storeId] : $ids;
    }

    private function filtered(Request $request, array $scope)
    {
        return Sale::query()
            ->whereIn('store_id', $scope)
            ->when($request->filled('from'), fn ($q) => $q->whereDate('sold_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('sold_at', '<=', $request->to))
            ->when($request->filled('channel'), fn ($q) => $q->where('channel', $request->channel))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim($request->q).'%';
                $q->where(fn ($w) => $w->where('number', 'like', $term)->orWhere('customer_name', 'like', $term)->orWhere('external_ref', 'like', $term));
            });
    }
}
