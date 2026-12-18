<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\Store;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\Documents\DispatchTransfer;
use App\Services\Documents\ReceiveTransfer;
use App\Services\DocumentNumber;
use App\Services\Stock\StockLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** M7 - Stock transfers: Requested -> Draft -> In transit -> Received (FR-TRF-01..09). */
class TransferController extends Controller
{
    /** Translated labels for StockTransfer::STATUSES (same keys). */
    public static function statusLabels(): array
    {
        return [
            'requested' => __('Requested'),
            'draft' => __('Draft'),
            'in_transit' => __('In transit'),
            'received' => __('Received'),
            'cancelled' => __('Cancelled'),
        ];
    }

    public function index(Request $request)
    {
        $scope = $request->user()->accessibleStoreIds();
        $base = StockTransfer::query()->where(fn (Builder $w) => $w->whereIn('from_store_id', $scope)->orWhereIn('to_store_id', $scope));

        $kpis = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all();

        $transfers = $this->filtered($request, clone $base)
            ->with(['fromStore', 'toStore', 'creator', 'dispatcher', 'receiver'])
            ->withCount('lines')
            ->paginate(25)->withQueryString();

        return view('stock.transfers.index', ['transfers' => $transfers, 'kpis' => $kpis, 'statuses' => self::statusLabels() + StockTransfer::STATUSES]);
    }

    public function create(Request $request)
    {
        $transfer = new StockTransfer([
            'from_store_id' => current_store()?->id,
            'transfer_date' => today(),
        ]);

        return view('stock.transfers.form', $this->formData($request, $transfer, []));
    }

    public function store(Request $request)
    {
        [$header, $lines] = $this->validated($request);
        $fromStore = Store::findOrFail($header['from_store_id']);

        // A user without products.transfer_stock can only raise a request for the source to approve (FR-TRF-09).
        $asRequest = $request->boolean('as_request') || ! $request->user()->can('products.transfer_stock');

        $transfer = DB::transaction(function () use ($header, $lines, $fromStore, $request, $asRequest) {
            $transfer = StockTransfer::create($header + [
                'number' => DocumentNumber::next('transfer', $fromStore, Carbon::parse($header['transfer_date'])),
                'status' => $asRequest ? 'requested' : 'draft',
                'created_by' => $request->user()->id,
            ]);
            $transfer->lines()->createMany($lines);
            Audit::log('created', $transfer, $transfer->number, null, ['status' => $transfer->status], $transfer->from_store_id);

            return $transfer;
        });

        return redirect()->route('transfers.show', $transfer)
            ->with('success', $asRequest
                ? __('Transfer request :number sent to :store for approval.', ['number' => $transfer->number, 'store' => $fromStore->name])
                : __('Transfer :number saved as draft.', ['number' => $transfer->number]));
    }

    public function show(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        $transfer->load(['fromStore', 'toStore', 'creator', 'dispatcher', 'receiver', 'lines.product.unit', 'lines.variant']);

        $ledger = app(StockLedger::class);
        $available = [];
        if ($transfer->isEditable()) {
            foreach ($transfer->lines as $line) {
                $available[$line->id] = $ledger->available($line->product_id, $line->variant_id, $transfer->from_store_id);
            }
        }

        return view('stock.transfers.show', ['transfer' => $transfer, 'available' => $available, 'statuses' => self::statusLabels() + StockTransfer::STATUSES]);
    }

    public function edit(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        if (! $transfer->isEditable()) {
            return redirect()->route('transfers.show', $transfer)->with('error', __('Only requested or draft transfers can be edited.'));
        }
        abort_unless($transfer->isEditableBy($request->user()), 403, __('Only users who can transfer stock may change an approved transfer.'));
        $transfer->load('lines.product.unit', 'lines.variant');
        $lines = $transfer->lines->map(fn (StockTransferLine $l) => [
            'product_id' => $l->product_id,
            'variant_id' => $l->variant_id,
            'name' => $l->product->name.($l->variant ? ' - '.$l->variant->name : ''),
            'sku' => $l->variant?->sku ?? $l->product->sku,
            'unit' => $l->product->unit?->code,
            'track_batches' => $l->product->tracksBatches() ? 1 : '',
            'qty' => (float) $l->qty,
            'batch_number' => $l->batch_number,
            'notes' => $l->notes,
        ])->all();

        return view('stock.transfers.form', $this->formData($request, $transfer, $lines));
    }

    public function update(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        if (! $transfer->isEditable()) {
            return redirect()->route('transfers.show', $transfer)->with('error', __('Only requested or draft transfers can be edited.'));
        }
        abort_unless($transfer->isEditableBy($request->user()), 403, __('Only users who can transfer stock may change an approved transfer.'));
        [$header, $lines] = $this->validated($request);

        DB::transaction(function () use ($transfer, $header, $lines) {
            $transfer->update($header);
            $transfer->lines()->delete();
            $transfer->lines()->createMany($lines);
            Audit::log('updated', $transfer, $transfer->number, null, null, $transfer->from_store_id);
        });

        return redirect()->route('transfers.show', $transfer)->with('success', __('Transfer :number updated.', ['number' => $transfer->number]));
    }

    /** Source approves a request: Requested -> Draft (FR-TRF-09). */
    public function approve(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        if ($transfer->status !== 'requested') {
            return back()->with('error', __('Only requested transfers can be approved.'));
        }
        $transfer->update(['status' => 'draft']);
        Audit::log('approved', $transfer, $transfer->number, null, null, $transfer->from_store_id);

        return redirect()->route('transfers.show', $transfer)->with('success', __('Transfer :number approved. It is now a draft ready to dispatch.', ['number' => $transfer->number]));
    }

    public function dispatch(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        app(DispatchTransfer::class)->handle($transfer, $request->user());

        return redirect()->route('transfers.show', $transfer)->with('success', __('Transfer :number dispatched. Stock left :store and is in transit.', ['number' => $transfer->number, 'store' => $transfer->fromStore->name]));
    }

    public function receiveForm(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        if ($transfer->status !== 'in_transit') {
            return redirect()->route('transfers.show', $transfer)->with('error', __('Only in-transit transfers can be received.'));
        }
        $transfer->load(['fromStore', 'toStore', 'lines.product.unit', 'lines.variant']);

        return view('stock.transfers.receive', compact('transfer'));
    }

    public function receive(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.received_qty' => ['required', 'numeric', 'min:0'],
            'lines.*.returned_qty' => ['nullable', 'numeric', 'min:0'],
            'lines.*.written_off_qty' => ['nullable', 'numeric', 'min:0'],
        ]);
        $lines = [];
        foreach ($request->input('lines') as $id => $input) {
            $lines[(int) $id] = [
                'received_qty' => (float) ($input['received_qty'] ?? 0),
                'returned_qty' => (float) ($input['returned_qty'] ?? 0),
                'written_off_qty' => (float) ($input['written_off_qty'] ?? 0),
            ];
        }

        app(ReceiveTransfer::class)->handle($transfer, $request->user(), $lines);

        return redirect()->route('transfers.show', $transfer)->with('success', __('Transfer :number received at :store.', ['number' => $transfer->number, 'store' => $transfer->toStore->name]));
    }

    /** Only requested / draft transfers can be cancelled; in-transit must be received (FR-TRF-05). */
    public function cancel(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        if (! $transfer->isEditable()) {
            return back()->with('error', __('An in-transit transfer cannot be cancelled: receive it or return the goods to the source (FR-TRF-05).'));
        }
        abort_unless($transfer->isEditableBy($request->user()), 403, __('Only users who can transfer stock may change an approved transfer.'));
        $transfer->update(['status' => 'cancelled']);
        Audit::log('cancelled', $transfer, $transfer->number, null, null, $transfer->from_store_id);

        return redirect()->route('transfers.show', $transfer)->with('success', __('Transfer :number cancelled.', ['number' => $transfer->number]));
    }

    public function destroy(Request $request, StockTransfer $transfer)
    {
        $this->authorizeTransfer($request, $transfer);
        if (! $transfer->isEditable()) {
            return back()->with('error', __('Only requested or draft transfers can be deleted.'));
        }
        abort_unless($transfer->isEditableBy($request->user()), 403, __('Only users who can transfer stock may change an approved transfer.'));
        Audit::log('deleted', $transfer, $transfer->number, null, null, $transfer->from_store_id);
        $transfer->delete();

        return redirect()->route('transfers.index')->with('success', __('Transfer :number deleted.', ['number' => $transfer->number]));
    }

    public function export(Request $request)
    {
        $scope = $request->user()->accessibleStoreIds();
        $statuses = self::statusLabels();
        $base = StockTransfer::query()->where(fn (Builder $w) => $w->whereIn('from_store_id', $scope)->orWhereIn('to_store_id', $scope));
        $rows = $this->filtered($request, $base)->with(['fromStore', 'toStore', 'creator', 'dispatcher', 'receiver'])->withCount('lines')->withSum('lines', 'qty')->get()
            ->map(fn (StockTransfer $t) => [
                $t->number, $t->transfer_date->toDateString(), $t->expected_arrival_date?->toDateString(), $t->fromStore->name, $t->toStore->name,
                $t->lines_count, (float) $t->lines_sum_qty, $statuses[$t->status] ?? StockTransfer::STATUSES[$t->status] ?? $t->status,
                $t->creator?->name, $t->dispatcher?->name, $t->dispatched_at?->format('Y-m-d H:i'), $t->receiver?->name, $t->received_at?->format('Y-m-d H:i'),
            ]);

        return CsvExport::stream('transfers', [__('Number'), __('Date'), __('Expected arrival'), __('From'), __('To'), __('Items'), __('Units'), __('Status'), __('Created by'), __('Dispatched by'), __('Dispatched at'), __('Received by'), __('Received at')], $rows);
    }

    // ---------------------------------------------------------------------------------

    private function filtered(Request $request, Builder $query): Builder
    {
        return $query
            ->when($request->filled('from_store_id'), fn (Builder $b) => $b->where('from_store_id', $request->integer('from_store_id')))
            ->when($request->filled('to_store_id'), fn (Builder $b) => $b->where('to_store_id', $request->integer('to_store_id')))
            ->when($request->filled('status') && isset(StockTransfer::STATUSES[$request->input('status')]), fn (Builder $b) => $b->where('status', $request->input('status')))
            ->when($request->filled('from'), fn (Builder $b) => $b->whereDate('transfer_date', '>=', $request->date('from')))
            ->when($request->filled('to'), fn (Builder $b) => $b->whereDate('transfer_date', '<=', $request->date('to')))
            ->when($request->filled('q'), fn (Builder $b) => $b->where('number', 'like', '%'.$request->q.'%'))
            ->orderByDesc('transfer_date')->orderByDesc('id');
    }

    private function formData(Request $request, StockTransfer $transfer, array $lines): array
    {
        $user = $request->user();

        return [
            'transfer' => $transfer,
            'lines' => old('lines', $lines),
            'stores' => Store::active()->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all(),
            'canTransfer' => $user->can('products.transfer_stock'),
        ];
    }

    /** @return array{0: array, 1: array} */
    private function validated(Request $request): array
    {
        $scope = $request->user()->accessibleStoreIds();
        $data = $request->validate([
            'from_store_id' => ['required', 'integer', Rule::exists('stores', 'id')->where('is_active', true)],
            'to_store_id' => ['required', 'integer', 'different:from_store_id', Rule::exists('stores', 'id')->where('is_active', true)],
            'transfer_date' => ['required', 'date'],
            'expected_arrival_date' => ['nullable', 'date', 'after_or_equal:transfer_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.0001'],
            'lines.*.batch_number' => ['nullable', 'string', 'max:60'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ], [
            'to_store_id.different' => __('Source and destination stores must differ.'),
            'lines.required' => __('Add at least one line.'),
        ]);

        if (! in_array((int) $data['from_store_id'], $scope, true) && ! in_array((int) $data['to_store_id'], $scope, true)) {
            throw ValidationException::withMessages(['from_store_id' => __('You must have access to the source or the destination store.')]);
        }

        $products = Product::whereIn('id', collect($data['lines'])->pluck('product_id'))->get()->keyBy('id');
        $errors = [];
        $lines = [];
        foreach (array_values($data['lines']) as $i => $line) {
            $product = $products[$line['product_id']];
            if ($product->tracksBatches() && trim((string) ($line['batch_number'] ?? '')) === '') {
                $errors["lines.{$i}.batch_number"] = __(':product is batch-tracked: choose the batch to transfer.', ['product' => $product->name]);
            }
            if (! empty($line['variant_id'] ?? null) && ProductVariant::whereKey($line['variant_id'])->value('product_id') !== $product->id) {
                $errors["lines.{$i}.variant_id"] = __('The variant does not belong to the product.');
            }
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => ($line['variant_id'] ?? null) ?: null,
                'qty' => round((float) $line['qty'], 4),
                'batch_number' => $product->tracksBatches() ? trim((string) ($line['batch_number'] ?? '')) ?: null : null,
                'notes' => $line['notes'] ?? null,
            ];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $header = [
            'from_store_id' => (int) $data['from_store_id'],
            'to_store_id' => (int) $data['to_store_id'],
            'transfer_date' => $data['transfer_date'],
            'expected_arrival_date' => ($data['expected_arrival_date'] ?? null) ?: null,
            'notes' => $data['notes'] ?? null,
        ];

        return [$header, $lines];
    }

    /** The user must have access to either end of the transfer (FR-SEC-01). */
    private function authorizeTransfer(Request $request, StockTransfer $transfer): void
    {
        $user = $request->user();
        abort_unless($user->canAccessStore($transfer->from_store_id) || $user->canAccessStore($transfer->to_store_id), 403, __('You do not have access to this transfer.'));
    }
}
