<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\StockTake;
use App\Models\StockTakeLine;
use App\Models\Store;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\Documents\PostStockTake;
use App\Services\Documents\StockTakeBuilder;
use App\Services\DocumentNumber;
use App\Services\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** M6 - Stock takes / reconciliation (FR-STK-01..08). */
class StockTakeController extends Controller
{
    public const SCOPES = ['full' => 'Full store', 'category' => 'One category', 'location' => 'Shelf location'];

    public const POLICIES = ['unchanged' => 'Leave unchanged (warn)', 'zero' => 'Treat as zero'];

    /** Translated labels for SCOPES (same keys). */
    public static function scopeLabels(): array
    {
        return ['full' => __('Full store'), 'category' => __('One category'), 'location' => __('Shelf location')];
    }

    /** Translated labels for POLICIES (same keys). */
    public static function policyLabels(): array
    {
        return ['unchanged' => __('Leave unchanged (warn)'), 'zero' => __('Treat as zero')];
    }

    public function index(Request $request)
    {
        [$query, $storeId] = $this->filtered($request);
        $takes = $query
            ->withCount('lines')
            ->withCount(['lines as counted_count' => fn ($q) => $q->whereNotNull('counted_qty')])
            ->paginate(25)->withQueryString();

        return view('stock.stock-takes.index', compact('takes', 'storeId'));
    }

    public function create()
    {
        $take = new StockTake([
            'store_id' => current_store()?->id,
            'take_date' => today(),
            'scope_type' => 'full',
            'uncounted_policy' => Settings::get('stock_take_uncounted_policy', 'unchanged'),
        ]);

        return view('stock.stock-takes.form', [
            'take' => $take,
            'stores' => Store::active()->whereIn('id', auth()->user()->accessibleStoreIds())->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all(),
            'categories' => collect(Category::tree())->mapWithKeys(fn ($c) => [$c->id => str_repeat('— ', $c->depth).$c->name])->all(),
            'scopes' => self::scopeLabels(),
            'policies' => self::policyLabels(),
        ]);
    }

    /** Starts a count: only one draft per store and scope (FR-STK-01); the sheet is frozen by StockTakeBuilder (FR-STK-02). */
    public function store(Request $request)
    {
        $scope = $request->user()->accessibleStoreIds();
        $data = $request->validate([
            'store_id' => ['required', 'integer', Rule::in($scope), Rule::exists('stores', 'id')->where('is_active', true)],
            'take_date' => ['required', 'date'],
            'name' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'scope_type' => ['required', Rule::in(array_keys(self::SCOPES))],
            'scope_category_id' => ['nullable', 'required_if:scope_type,category', 'exists:categories,id'],
            'scope_location' => ['nullable', 'required_if:scope_type,location', 'string', 'max:60'],
            'uncounted_policy' => ['required', Rule::in(array_keys(self::POLICIES))],
        ]);
        $data['scope_category_id'] = $data['scope_type'] === 'category' ? $data['scope_category_id'] : null;
        $data['scope_location'] = $data['scope_type'] === 'location' ? trim($data['scope_location']) : null;

        $open = StockTake::query()->where('store_id', $data['store_id'])->where('status', 'draft')
            ->where('scope_type', $data['scope_type'])
            ->where('scope_category_id', $data['scope_category_id'])
            ->where('scope_location', $data['scope_location'])
            ->first();
        if ($open) {
            return back()->withInput()->with('error', __('A draft stock take with the same scope is already open at this store (:number). Post or cancel it first (FR-STK-01).', ['number' => $open->number]));
        }

        $store = Store::findOrFail($data['store_id']);
        $take = DB::transaction(function () use ($data, $store, $request) {
            $take = StockTake::create($data + [
                'number' => DocumentNumber::next('stock_take', $store, Carbon::parse($data['take_date'])),
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $count = app(StockTakeBuilder::class)->buildLines($take);
            Audit::log('created', $take, $take->number, null, ['lines' => $count], $take->store_id);

            return $take;
        });

        $n = $take->lines()->count();

        return redirect()->route('stock-takes.show', $take)
            ->with($n ? 'success' : 'warning', $n
                ? __('Stock take :number started with :count line(s). Expected quantities are frozen as of now.', ['number' => $take->number, 'count' => $n])
                : __('Stock take :number started, but no stock levels match the scope.', ['number' => $take->number]));
    }

    /** Draft = the count sheet; posted / cancelled = read-only sheet with variances. */
    public function show(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        $stock_take->load(['store', 'creator', 'poster', 'scopeCategory', 'lines.product.unit', 'lines.variant', 'lines.batch']);
        $stock_take->setRelation('lines', $stock_take->lines->sortBy([['location', 'asc'], [fn ($l) => $l->product->name, 'asc']])->values());

        $blind = $stock_take->isDraft() && Settings::bool('blind_count_sheet') && $request->boolean('blind');
        $kpis = $this->kpis($stock_take);

        return view('stock.stock-takes.show', ['take' => $stock_take, 'kpis' => $kpis, 'blind' => $blind, 'blindAvailable' => Settings::bool('blind_count_sheet')]);
    }

    /** Save progress: counted quantities and notes on a draft (step 3). */
    public function update(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        if (! $stock_take->isDraft()) {
            return redirect()->route('stock-takes.show', $stock_take)->with('error', __('This stock take is no longer a draft.'));
        }
        $data = $request->validate([
            'lines' => ['nullable', 'array'],
            'lines.*.counted_qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $saved = 0;
        DB::transaction(function () use ($stock_take, $data, &$saved) {
            $lines = $stock_take->lines()->get()->keyBy('id');
            foreach ($data['lines'] ?? [] as $id => $input) {
                $line = $lines[$id] ?? null;
                if (! $line) {
                    continue;
                }
                $counted = isset($input['counted_qty']) && $input['counted_qty'] !== null && $input['counted_qty'] !== '' ? round((float) $input['counted_qty'], 4) : null;
                $line->counted_qty = $counted;
                $line->notes = $input['notes'] ?? null;
                if ($line->isDirty()) {
                    $line->save();
                    $saved++;
                }
            }
            Audit::log('updated', $stock_take, $stock_take->number, null, ['lines_changed' => $saved], $stock_take->store_id);
        });

        return redirect()->route('stock-takes.show', $stock_take)->with('success', __('Progress saved (:count line(s) changed). The take stays in draft until you post it.', ['count' => $saved]));
    }

    public function post(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        $result = app(PostStockTake::class)->handle($stock_take, $request->user());

        $redirect = redirect()->route('stock-takes.show', $stock_take)
            ->with('success', __('Stock take :number posted: :count variance movement(s) created.', ['number' => $stock_take->number, 'count' => $result['posted']]));
        if ($result['skipped'] > 0) {
            $redirect->with('warning', __(':count uncounted line(s) were left unchanged (FR-STK-03).', ['count' => $result['skipped']]));
        }

        return $redirect;
    }

    public function cancel(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        if (! $stock_take->isDraft()) {
            return back()->with('error', __('Only draft stock takes can be cancelled.'));
        }
        $stock_take->update(['status' => 'cancelled']);
        Audit::log('cancelled', $stock_take, $stock_take->number, null, null, $stock_take->store_id);

        return redirect()->route('stock-takes.show', $stock_take)->with('success', __('Stock take :number cancelled. No stock was changed.', ['number' => $stock_take->number]));
    }

    public function destroy(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        if (! $stock_take->isDraft()) {
            return back()->with('error', __('Only draft stock takes can be deleted.'));
        }
        Audit::log('deleted', $stock_take, $stock_take->number, null, null, $stock_take->store_id);
        $stock_take->delete();

        return redirect()->route('stock-takes.index')->with('success', __('Draft stock take :number deleted.', ['number' => $stock_take->number]));
    }

    /** Printable count sheet; ?blind=1 hides expected quantities (step 4). */
    public function print(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        $stock_take->load(['store', 'lines.product.unit', 'lines.variant', 'lines.batch']);
        $stock_take->setRelation('lines', $stock_take->lines->sortBy([['location', 'asc'], [fn ($l) => $l->product->name, 'asc']])->values());
        $blind = $request->boolean('blind');

        return view('stock.stock-takes.print', ['take' => $stock_take, 'blind' => $blind]);
    }

    /** Export the sheet as CSV so it can be counted offline and imported back (FR-STK-05). */
    public function exportSheet(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        $stock_take->load(['lines.product', 'lines.variant', 'lines.batch']);
        $blind = $request->boolean('blind');

        // Machine column names: the same file is imported back by importCounts(), so they are not translated.
        $headers = ['sku_or_barcode', 'product', 'variant', 'batch_number', 'location'];
        if (! $blind) {
            $headers[] = 'expected_qty';
        }
        array_push($headers, 'counted_qty', 'variance', 'notes');

        $rows = $stock_take->lines->map(function (StockTakeLine $l) use ($blind) {
            $row = [$l->variant?->sku ?? $l->product->sku, $l->product->name, $l->variant?->name, $l->batch?->batch_number, $l->location];
            if (! $blind) {
                $row[] = (float) $l->expected_qty;
            }
            array_push($row, $l->counted_qty !== null ? (float) $l->counted_qty : '', $l->variance() ?? '', $l->notes);

            return $row;
        });

        return CsvExport::stream('count-sheet-'.$stock_take->number, $headers, $rows);
    }

    /** Import counted quantities by SKU or barcode (+ batch number for batch lines) (FR-STK-05). */
    public function importCounts(Request $request, StockTake $stock_take)
    {
        $this->authorizeStore($request, $stock_take->store_id);
        if (! $stock_take->isDraft()) {
            return back()->with('error', __('Counts can only be imported into a draft stock take.'));
        }
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $rows = $this->readCsv($request->file('file')->getRealPath());
        if (empty($rows)) {
            return back()->with('error', __('The file has no data rows.'));
        }

        $stock_take->load(['lines.product', 'lines.variant', 'lines.batch']);
        $lines = $stock_take->lines;
        $updated = 0;
        $problems = [];

        DB::transaction(function () use ($rows, $lines, &$updated, &$problems) {
            foreach ($rows as $i => $row) {
                $n = $i + 2;
                $code = trim((string) ($row['sku_or_barcode'] ?? $row['sku'] ?? $row['barcode'] ?? ''));
                $qty = trim((string) ($row['counted_qty'] ?? ''));
                $batch = trim((string) ($row['batch_number'] ?? ''));
                if ($code === '') {
                    $problems[] = __('Row :row: sku_or_barcode is empty.', ['row' => $n]);

                    continue;
                }
                if (! is_numeric($qty) || (float) $qty < 0) {
                    $problems[] = __('Row :row: counted_qty must be a number >= 0.', ['row' => $n]);

                    continue;
                }
                $matches = $lines->filter(function (StockTakeLine $l) use ($code) {
                    $codes = array_filter([$l->product->sku, $l->product->barcode, $l->variant?->sku, $l->variant?->barcode]);

                    return in_array(strtolower($code), array_map('strtolower', $codes), true);
                });
                if ($batch !== '') {
                    $matches = $matches->filter(fn (StockTakeLine $l) => strcasecmp((string) $l->batch?->batch_number, $batch) === 0);
                }
                if ($matches->isEmpty()) {
                    $problems[] = $batch !== ''
                        ? __('Row :row: no sheet line matches “:code” / batch “:batch”.', ['row' => $n, 'code' => $code, 'batch' => $batch])
                        : __('Row :row: no sheet line matches “:code”.', ['row' => $n, 'code' => $code]);

                    continue;
                }
                if ($matches->count() > 1) {
                    $problems[] = __('Row :row: “:code” matches :count lines; add batch_number to pick one.', ['row' => $n, 'code' => $code, 'count' => $matches->count()]);

                    continue;
                }
                $line = $matches->first();
                $line->counted_qty = round((float) $qty, 4);
                if (! empty($row['notes'])) {
                    $line->notes = trim((string) $row['notes']);
                }
                $line->save();
                $updated++;
            }
        });
        Audit::log('imported', $stock_take, $stock_take->number, null, ['lines_updated' => $updated], $stock_take->store_id);

        $redirect = redirect()->route('stock-takes.show', $stock_take)->with('success', $updated === 1
            ? __(':count counted quantity imported.', ['count' => $updated])
            : __(':count counted quantities imported.', ['count' => $updated]));
        if ($problems) {
            $redirect->with('warning', __(':count row(s) skipped: :problems', ['count' => count($problems), 'problems' => implode(' ', array_slice($problems, 0, 10)).(count($problems) > 10 ? ' …' : '')]));
        }

        return $redirect;
    }

    public function export(Request $request)
    {
        [$query] = $this->filtered($request);
        $scopes = self::scopeLabels();
        $statusLabels = ['draft' => __('Draft'), 'posted' => __('Posted'), 'cancelled' => __('Cancelled')];
        $rows = $query->withCount('lines')->withCount(['lines as counted_count' => fn ($q) => $q->whereNotNull('counted_qty')])->get()
            ->map(fn (StockTake $t) => [
                $t->number, $t->name, $t->take_date->toDateString(), $t->store->name, $scopes[$t->scope_type] ?? $t->scope_type,
                $t->scope_type === 'category' ? $t->scopeCategory?->name : $t->scope_location,
                $t->lines_count, $t->counted_count, $statusLabels[$t->status] ?? ucfirst($t->status), $t->creator?->name, $t->poster?->name, $t->posted_at?->format('Y-m-d H:i'),
            ]);

        return CsvExport::stream('stock-takes', [__('Number'), __('Name'), __('Date'), __('Store'), __('Scope'), __('Scope detail'), __('Items'), __('Counted'), __('Status'), __('Created by'), __('Posted by'), __('Posted at')], $rows);
    }

    // ---------------------------------------------------------------------------------

    private function filtered(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $storeId = $request->has('store_id') ? (int) $request->input('store_id') : (int) current_store()?->id;
        if (! in_array($storeId, $scope, true)) {
            $storeId = 0;
        }

        $query = StockTake::query()
            ->with(['store', 'creator', 'poster', 'scopeCategory'])
            ->whereIn('store_id', $storeId ? [$storeId] : $scope)
            ->when(in_array($request->input('status'), ['draft', 'posted', 'cancelled'], true), fn (Builder $b) => $b->where('status', $request->input('status')))
            ->when($request->filled('from'), fn (Builder $b) => $b->whereDate('take_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $b) => $b->whereDate('take_date', '<=', $request->date('to')))
            ->when($request->filled('q'), fn (Builder $b) => $b->where(fn (Builder $w) => $w->where('number', 'like', '%'.$request->q.'%')->orWhere('name', 'like', '%'.$request->q.'%')))
            ->orderByDesc('take_date')->orderByDesc('id');

        return [$query, $storeId];
    }

    private function kpis(StockTake $take): array
    {
        $lines = $take->lines;
        $counted = $lines->whereNotNull('counted_qty');
        $withVariance = $counted->filter(fn ($l) => abs($l->variance()) > 0.00005);

        return [
            'lines' => $lines->count(),
            'counted' => $counted->count(),
            'with_variance' => $withVariance->count(),
            'net_qty' => round($withVariance->sum(fn ($l) => $l->variance()), 4),
            'net_value' => round($withVariance->sum(fn ($l) => $l->variance() * (float) $l->unit_cost), 2),
        ];
    }

    private function authorizeStore(Request $request, int $storeId): void
    {
        abort_unless($request->user()->canAccessStore($storeId), 403, __('You do not have access to this store.'));
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $headers = null;
        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($headers === null) {
                $headers = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $row);

                continue;
            }
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($headers, array_pad(array_slice($row, 0, count($headers)), count($headers), null));
        }
        fclose($handle);

        return $rows;
    }
}
