<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentReason;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\Documents\PostAdjustment;
use App\Services\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** M5 - Stock adjustments (FR-ADJ-01..09). Drafts are editable; posting goes through PostAdjustment. */
class AdjustmentController extends Controller
{
    public function index(Request $request)
    {
        [$query, $storeId] = $this->filtered($request);

        $adjustments = $query
            ->withCount('lines')
            ->withSum(['lines as total_in' => fn ($q) => $q->where('direction', 'in')], 'qty')
            ->withSum(['lines as total_out' => fn ($q) => $q->where('direction', 'out')], 'qty')
            ->paginate(25)->withQueryString();

        return view('stock.adjustments.index', compact('adjustments', 'storeId'));
    }

    public function create()
    {
        $adjustment = new StockAdjustment([
            'store_id' => current_store()?->id,
            'adjustment_date' => today(),
        ]);

        return view('stock.adjustments.form', $this->formData($adjustment, []));
    }

    public function store(Request $request)
    {
        [$header, $lines] = $this->validated($request);
        $store = Store::findOrFail($header['store_id']);

        $adjustment = DB::transaction(function () use ($header, $lines, $store, $request) {
            $adjustment = StockAdjustment::create($header + [
                'number' => DocumentNumber::next('adjustment', $store, Carbon::parse($header['adjustment_date'])),
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);
            $adjustment->lines()->createMany($lines);
            Audit::log('created', $adjustment, $adjustment->number, null, null, $adjustment->store_id);

            return $adjustment;
        });

        return redirect()->route('adjustments.show', $adjustment)->with('success', __('Adjustment :number saved as draft.', ['number' => $adjustment->number]));
    }

    public function show(Request $request, StockAdjustment $adjustment)
    {
        $this->authorizeStore($request, $adjustment->store_id);
        $adjustment->load(['store', 'reason', 'creator', 'poster', 'lines.product.unit', 'lines.variant']);
        $movements = $adjustment->status === 'posted'
            ? StockMovement::with(['product', 'variant', 'batch'])->where('reference_type', 'stock_adjustment')->where('reference_id', $adjustment->id)->orderBy('id')->get()
            : collect();

        return view('stock.adjustments.show', compact('adjustment', 'movements'));
    }

    public function edit(Request $request, StockAdjustment $adjustment)
    {
        $this->authorizeStore($request, $adjustment->store_id);
        if (! $adjustment->isDraft()) {
            return redirect()->route('adjustments.show', $adjustment)->with('error', __('Posted adjustments are read-only (FR-ADJ-07). Create a new adjustment to correct stock.'));
        }
        $adjustment->load('lines.product.unit', 'lines.variant');
        $lines = $adjustment->lines->map(fn (StockAdjustmentLine $l) => [
            'product_id' => $l->product_id,
            'variant_id' => $l->variant_id,
            'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : ''),
            'sku' => $l->variant?->sku ?? $l->product->sku,
            'unit' => $l->product->unit?->code,
            'track_batches' => $l->product->tracksBatches() ? 1 : '',
            'direction' => $l->direction,
            'qty' => (float) $l->qty,
            'unit_cost' => $l->unit_cost !== null ? (float) $l->unit_cost : '',
            'batch_number' => $l->batch_number,
            'expires_at' => $l->expires_at?->toDateString(),
            'notes' => $l->notes,
        ])->all();

        return view('stock.adjustments.form', $this->formData($adjustment, $lines));
    }

    public function update(Request $request, StockAdjustment $adjustment)
    {
        $this->authorizeStore($request, $adjustment->store_id);
        if (! $adjustment->isDraft()) {
            return redirect()->route('adjustments.show', $adjustment)->with('error', __('Posted adjustments are read-only.'));
        }
        [$header, $lines] = $this->validated($request);

        DB::transaction(function () use ($adjustment, $header, $lines) {
            $adjustment->update($header);
            $adjustment->lines()->delete();
            $adjustment->lines()->createMany($lines);
            Audit::log('updated', $adjustment, $adjustment->number, null, null, $adjustment->store_id);
        });

        return redirect()->route('adjustments.show', $adjustment)->with('success', __('Adjustment :number updated.', ['number' => $adjustment->number]));
    }

    public function post(Request $request, StockAdjustment $adjustment)
    {
        $this->authorizeStore($request, $adjustment->store_id);
        app(PostAdjustment::class)->handle($adjustment, $request->user());

        return redirect()->route('adjustments.show', $adjustment)->with('success', __('Adjustment :number posted: stock has been updated.', ['number' => $adjustment->number]));
    }

    public function destroy(Request $request, StockAdjustment $adjustment)
    {
        $this->authorizeStore($request, $adjustment->store_id);
        if (! $adjustment->isDraft()) {
            return back()->with('error', __('Only draft adjustments can be deleted.'));
        }
        Audit::log('deleted', $adjustment, $adjustment->number, null, null, $adjustment->store_id);
        $adjustment->delete();

        return redirect()->route('adjustments.index')->with('success', __('Draft adjustment :number deleted.', ['number' => $adjustment->number]));
    }

    /** One row per line over the filtered list (FR-ADJ-09). */
    public function export(Request $request)
    {
        [$query] = $this->filtered($request);
        $showCost = $request->user()->can('products.update_cost');
        $headers = [__('Number'), __('Date'), __('Store'), __('Reason'), __('Reason text'), __('Status'), __('Product'), __('Variant'), __('SKU'), __('Direction'), __('Qty')];
        if ($showCost) {
            $headers[] = __('Unit cost');
        }
        array_push($headers, __('Batch'), __('Expires'), __('Line notes'), __('Posted by'), __('Posted at'));

        $statusLabels = ['draft' => __('Draft'), 'posted' => __('Posted')];
        $directionLabels = ['in' => __('In'), 'out' => __('Out')];

        $rows = [];
        foreach ($query->with('lines.product', 'lines.variant')->lazy() as $a) {
            foreach ($a->lines as $l) {
                $row = [
                    $a->number, $a->adjustment_date->toDateString(), $a->store->name, $a->reason?->name, $a->reason_text, $statusLabels[$a->status] ?? ucfirst($a->status),
                    $l->product->name, $l->variant?->name, $l->variant?->sku ?? $l->product->sku, $directionLabels[$l->direction] ?? ucfirst($l->direction), (float) $l->qty,
                ];
                if ($showCost) {
                    $row[] = $l->unit_cost !== null ? (float) $l->unit_cost : '';
                }
                array_push($row, $l->batch_number, $l->expires_at?->toDateString(), $l->notes, $a->poster?->name, $a->posted_at?->format('Y-m-d H:i'));
                $rows[] = $row;
            }
        }

        return CsvExport::stream('adjustments', $headers, $rows);
    }

    public function importForm()
    {
        return view('stock.adjustments.import');
    }

    /**
     * CSV import: store_code,date,reason_code,sku,direction,qty,unit_cost,batch_number,expires_at.
     * Every row is validated first; one draft adjustment is created per store + date + reason (FR-ADJ-09).
     */
    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $rows = $this->readCsv($request->file('file')->getRealPath());
        if (empty($rows)) {
            return back()->with('error', __('The file has no data rows.'));
        }

        $scope = $request->user()->accessibleStoreIds();
        $stores = Store::whereIn('id', $scope)->get()->keyBy(fn ($s) => strtoupper($s->code));
        $reasons = AdjustmentReason::all()->keyBy(fn ($r) => strtolower($r->code));
        $errors = [];
        $groups = [];

        foreach ($rows as $i => $row) {
            $n = $i + 2;   // header is line 1
            $storeCode = strtoupper(trim((string) ($row['store_code'] ?? '')));
            $store = $stores[$storeCode] ?? null;
            if (! $store) {
                $errors[] = __('Row :row: unknown or inaccessible store code “:code”.', ['row' => $n, 'code' => $storeCode]);
            }
            try {
                $date = Carbon::parse(trim((string) ($row['date'] ?? '')))->toDateString();
            } catch (\Throwable) {
                $errors[] = __('Row :row: invalid date “:date”.', ['row' => $n, 'date' => $row['date'] ?? '']);
                $date = null;
            }
            $reasonCode = strtolower(trim((string) ($row['reason_code'] ?? '')));
            $reason = $reasonCode !== '' ? ($reasons[$reasonCode] ?? null) : null;
            if ($reasonCode !== '' && ! $reason) {
                $errors[] = __('Row :row: unknown reason code “:code”.', ['row' => $n, 'code' => $reasonCode]);
            }
            $sku = trim((string) ($row['sku'] ?? ''));
            $product = null;
            $variant = null;
            if ($sku === '') {
                $errors[] = __('Row :row: sku is required.', ['row' => $n]);
            } else {
                $product = Product::where('sku', $sku)->orWhere('barcode', $sku)->first();
                if (! $product) {
                    $variant = ProductVariant::with('product')->where('sku', $sku)->orWhere('barcode', $sku)->first();
                    $product = $variant?->product;
                }
                if (! $product) {
                    $errors[] = __('Row :row: no product or variant with SKU/barcode “:sku”.', ['row' => $n, 'sku' => $sku]);
                }
            }
            $direction = strtolower(trim((string) ($row['direction'] ?? '')));
            if (! in_array($direction, ['in', 'out'], true)) {
                $errors[] = __('Row :row: direction must be “in” or “out”.', ['row' => $n]);
            }
            $qty = trim((string) ($row['qty'] ?? ''));
            if (! is_numeric($qty) || (float) $qty <= 0) {
                $errors[] = __('Row :row: qty must be a positive number.', ['row' => $n]);
            }
            $unitCost = trim((string) ($row['unit_cost'] ?? ''));
            if ($unitCost !== '' && (! is_numeric($unitCost) || (float) $unitCost < 0)) {
                $errors[] = __('Row :row: unit_cost must be a number.', ['row' => $n]);
            }
            $batch = trim((string) ($row['batch_number'] ?? ''));
            if ($product && $product->tracksBatches() && $batch === '') {
                $errors[] = __('Row :row: :product is batch-tracked, batch_number is required.', ['row' => $n, 'product' => $product->name]);
            }
            $expires = trim((string) ($row['expires_at'] ?? ''));
            if ($expires !== '') {
                try {
                    $expires = Carbon::parse($expires)->toDateString();
                } catch (\Throwable) {
                    $errors[] = __('Row :row: invalid expires_at “:date”.', ['row' => $n, 'date' => $expires]);
                }
            }
            if ($store && $date && $product) {
                $key = $store->id.'|'.$date.'|'.($reason?->id ?? 0);
                $groups[$key]['store'] = $store;
                $groups[$key]['date'] = $date;
                $groups[$key]['reason'] = $reason;
                $groups[$key]['lines'][] = [
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'direction' => $direction,
                    'qty' => round((float) $qty, 4),
                    'unit_cost' => $direction === 'in' && $unitCost !== '' ? round((float) $unitCost, 4) : null,
                    'batch_number' => $batch !== '' ? $batch : null,
                    'expires_at' => $expires !== '' ? $expires : null,
                    'notes' => trim((string) ($row['notes'] ?? '')) ?: null,
                ];
            }
        }

        if ($errors) {
            return back()->withErrors(array_slice($errors, 0, 50))->with('error', __(':count problem(s) found; nothing was imported.', ['count' => count($errors)]));
        }

        $numbers = [];
        DB::transaction(function () use ($groups, $request, &$numbers) {
            foreach ($groups as $g) {
                $adjustment = StockAdjustment::create([
                    'number' => DocumentNumber::next('adjustment', $g['store'], Carbon::parse($g['date'])),
                    'store_id' => $g['store']->id,
                    'adjustment_date' => $g['date'],
                    'reason_id' => $g['reason']?->id,
                    'notes' => __('Imported from CSV by :name on :time', ['name' => $request->user()->name, 'time' => now()->format('Y-m-d H:i')]),
                    'status' => 'draft',
                    'created_by' => $request->user()->id,
                ]);
                $adjustment->lines()->createMany($g['lines']);
                Audit::log('imported', $adjustment, $adjustment->number, null, ['lines' => count($g['lines'])], $adjustment->store_id);
                $numbers[] = $adjustment->number;
            }
        });

        return redirect()->route('adjustments.index')->with('success', __(':rows rows imported into :count draft adjustment(s): :numbers. Review and post them.', ['rows' => count($rows), 'count' => count($numbers), 'numbers' => implode(', ', $numbers)]));
    }

    // ---------------------------------------------------------------------------------

    private function filtered(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $storeId = $request->has('store_id') ? (int) $request->input('store_id') : (int) current_store()?->id;
        if (! in_array($storeId, $scope, true)) {
            $storeId = 0;
        }
        $q = trim((string) $request->input('q'));

        $query = StockAdjustment::query()
            ->with(['store', 'reason', 'poster', 'creator'])
            ->whereIn('store_id', $storeId ? [$storeId] : $scope)
            ->when(in_array($request->input('status'), ['draft', 'posted'], true), fn (Builder $b) => $b->where('status', $request->input('status')))
            ->when($request->filled('from'), fn (Builder $b) => $b->whereDate('adjustment_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $b) => $b->whereDate('adjustment_date', '<=', $request->date('to')))
            ->when($q !== '', fn (Builder $b) => $b->where(function (Builder $w) use ($q) {
                $w->where('number', 'like', "%{$q}%")
                    ->orWhere('reason_text', 'like', "%{$q}%")
                    ->orWhere('notes', 'like', "%{$q}%")
                    ->orWhereHas('lines.product', fn (Builder $p) => $p->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%"));
            }))
            ->orderByDesc('adjustment_date')->orderByDesc('id');

        return [$query, $storeId];
    }

    private function formData(StockAdjustment $adjustment, array $lines): array
    {
        return [
            'adjustment' => $adjustment,
            'lines' => old('lines', $lines),
            'stores' => Store::active()->whereIn('id', auth()->user()->accessibleStoreIds())->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all(),
            'reasons' => AdjustmentReason::active()->pluck('name', 'id')->all(),
        ];
    }

    /** @return array{0: array, 1: array} header attributes and line attributes */
    private function validated(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $data = $request->validate([
            'store_id' => ['required', 'integer', Rule::in($scope), Rule::exists('stores', 'id')->where('is_active', true)],
            'adjustment_date' => ['required', 'date'],
            'reason_id' => ['nullable', 'exists:adjustment_reasons,id'],
            'reason_text' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.direction' => ['required', 'in:in,out'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.0001'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:60'],
            'lines.*.expires_at' => ['nullable', 'date'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'lines.required' => __('Add at least one line.'),
            'lines.*.qty.min' => __('Quantities must be positive; use the direction field for stock out (FR-ADJ-02).'),
        ]);

        $products = Product::whereIn('id', collect($data['lines'])->pluck('product_id'))->get()->keyBy('id');
        $errors = [];
        $lines = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $product = $products[$line['product_id']];
            if ($product->tracksBatches() && trim((string) ($line['batch_number'] ?? '')) === '') {
                $errors["lines.{$i}.batch_number"] = __(':product is batch-tracked: a batch number is required.', ['product' => $product->name]);
            }
            if (! empty($line['variant_id'] ?? null) && ProductVariant::whereKey($line['variant_id'])->value('product_id') !== $product->id) {
                $errors["lines.{$i}.variant_id"] = __('The variant does not belong to the product.');
            }
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => ($line['variant_id'] ?? null) ?: null,
                'direction' => $line['direction'],
                'qty' => round((float) $line['qty'], 4),
                'unit_cost' => $line['direction'] === 'in' && isset($line['unit_cost']) && $line['unit_cost'] !== null && $line['unit_cost'] !== '' ? round((float) $line['unit_cost'], 4) : null,
                'batch_number' => $product->tracksBatches() ? trim((string) ($line['batch_number'] ?? '')) ?: null : null,
                'expires_at' => $product->tracksBatches() ? (($line['expires_at'] ?? null) ?: null) : null,
                'notes' => $line['notes'] ?? null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $header = [
            'store_id' => (int) $data['store_id'],
            'adjustment_date' => $data['adjustment_date'],
            'reason_id' => $data['reason_id'] ?: null,
            'reason_text' => $data['reason_text'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        return [$header, $lines];
    }

    private function authorizeStore(Request $request, int $storeId): void
    {
        abort_unless($request->user()->canAccessStore($storeId), 403, __('You do not have access to this store.'));
    }

    /** Reads a CSV file into associative rows keyed by the lower-cased header names. */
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
            $row = array_pad(array_slice($row, 0, count($headers)), count($headers), null);
            $rows[] = array_combine($headers, $row);
        }
        fclose($handle);

        return $rows;
    }
}
