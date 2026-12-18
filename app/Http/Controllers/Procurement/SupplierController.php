<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Audit;
use App\Services\CsvExport;
use App\Services\DocumentNumber;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** M11 - Suppliers (FR-SUP-01..04). */
class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $query = $this->filtered($request);

        $ids = (clone $query)->pluck('id');
        $kpi = [
            'count' => $ids->count(),
            'payable' => (float) Purchase::whereIn('supplier_id', $ids)->whereIn('status', ['received', 'partially_received', 'partially_paid'])->sum('balance')
                - (float) SupplierPayment::whereIn('supplier_id', $ids)->whereNull('voided_at')->sum('unallocated'),
        ];

        $suppliers = $query->orderBy('name')->paginate(25)->withQueryString();

        return view('procurement.suppliers.index', compact('suppliers', 'kpi'));
    }

    public function create()
    {
        return view('procurement.suppliers.form', ['supplier' => new Supplier(['country_code' => 'BD', 'default_currency_code' => config('corestock.base_currency'), 'payment_terms_days' => 0, 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['code'] = DocumentNumber::next('supplier');   // BR-DOC-01: number assigned at save
        $supplier = Supplier::create($data);
        Audit::log('created', $supplier);

        return redirect()->route('suppliers.show', $supplier)->with('success', __('Supplier “:name” created as :code.', ['name' => $supplier->name, 'code' => $supplier->code]));
    }

    public function show(Request $request, Supplier $supplier)
    {
        $storeIds = $request->user()->accessibleStoreIds();

        $purchases = $supplier->purchases()->with('store')->whereIn('store_id', $storeIds)->orderByDesc('purchase_date')->orderByDesc('id')->limit(100)->get();
        $returns = $supplier->returns()->with(['purchase', 'store'])->whereIn('store_id', $storeIds)->orderByDesc('return_date')->orderByDesc('id')->limit(100)->get();
        $payments = $supplier->payments()->with('store')->whereIn('store_id', $storeIds)->orderByDesc('payment_date')->orderByDesc('id')->limit(100)->get();

        $overview = [
            'lifetime_spend' => $supplier->lifetimeSpend(),
            'outstanding' => $supplier->outstanding(),
            'last_order' => $supplier->purchases()->whereNotIn('status', ['cancelled'])->max('purchase_date'),
            'open_purchases' => $supplier->purchases()->whereIn('status', ['received', 'partially_received', 'partially_paid'])->where('balance', '>', 0)->count(),
            'overdue' => $supplier->purchases()->whereIn('status', ['received', 'partially_received', 'partially_paid'])->where('balance', '>', 0)->whereDate('due_date', '<', today())->sum('balance'),
        ];

        [$from, $to] = $this->range($request);
        $statement = $this->buildStatement($supplier, $from, $to);

        return view('procurement.suppliers.show', compact('supplier', 'purchases', 'returns', 'payments', 'overview', 'statement', 'from', 'to'));
    }

    public function edit(Supplier $supplier)
    {
        return view('procurement.suppliers.form', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $before = $supplier->toArray();
        $supplier->update($this->validated($request, $supplier));
        Audit::log('updated', $supplier, null, $before, $supplier->toArray());

        return redirect()->route('suppliers.show', $supplier)->with('success', __('Supplier “:name” updated.', ['name' => $supplier->name]));
    }

    /** FR-SUP-03: a supplier with purchases is deactivated instead of deleted. */
    public function destroy(Supplier $supplier)
    {
        if ($supplier->purchases()->exists() || $supplier->payments()->exists()) {
            $supplier->update(['is_active' => false]);
            Audit::log('deactivated', $supplier);

            return redirect()->route('suppliers.index')->with('warning', __('“:name” has purchases, so it was deactivated instead of deleted.', ['name' => $supplier->name]));
        }
        Audit::log('deleted', $supplier);
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', __('Supplier deleted.'));
    }

    /** FR-SUP-02: statement of account for a date range, printable, with ?export=1 for CSV. */
    public function statement(Request $request, Supplier $supplier)
    {
        [$from, $to] = $this->range($request);
        $statement = $this->buildStatement($supplier, $from, $to);

        if ($request->boolean('export')) {
            $rows = [[$from->toDateString(), __('Opening balance'), '', '', '', '', money($statement['opening'], false)]];
            foreach ($statement['rows'] as $row) {
                $rows[] = [$row['date']->toDateString(), __($row['type']), $row['number'], $row['description'], $row['credit'] ? money($row['credit'], false) : '', $row['debit'] ? money($row['debit'], false) : '', money($row['balance'], false)];
            }
            $rows[] = [$to->toDateString(), __('Closing balance'), '', '', money($statement['credits'], false), money($statement['debits'], false), money($statement['closing'], false)];

            return CsvExport::stream("statement-{$supplier->code}", [__('Date'), __('Type'), __('Number'), __('Description'), __('Credit (purchases)'), __('Debit (payments/returns)'), __('Balance')], $rows);
        }

        return view('procurement.suppliers.statement', compact('supplier', 'statement', 'from', 'to'));
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->orderBy('name')->get()->map(fn (Supplier $s) => [
            $s->code, $s->name, $s->business_name, $s->contact_person, $s->phone, $s->email, $s->city, $s->state, $s->country_code,
            $s->default_currency_code, $s->payment_terms_days, money($s->outstanding(), false), $s->is_active ? __('Active') : __('Inactive'),
        ]);

        return CsvExport::stream('suppliers', [__('Code'), __('Name'), __('Business name'), __('Contact'), __('Phone'), __('Email'), __('City'), __('State'), __('Country'), __('Currency'), __('Terms (days)'), __('Outstanding'), __('Status')], $rows);
    }

    // ---------------------------------------------------------------------------------

    private function filtered(Request $request)
    {
        return Supplier::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->q.'%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('code', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('business_name', 'like', $term));
            })
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false));
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->from)->startOfDay() : now()->startOfMonth();
        $to = $request->filled('to') ? Carbon::parse($request->to)->endOfDay() : now()->endOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /**
     * FR-SUP-02. Opening balance = received purchases − posted returns − non-void payments before $from;
     * then every transaction in range with a running balance. Purchases are credits (we owe more),
     * payments and returns are debits.
     */
    private function buildStatement(Supplier $supplier, Carbon $from, Carbon $to): array
    {
        $received = ['received', 'partially_received', 'partially_paid', 'paid'];

        $opening = (float) $supplier->purchases()->whereIn('status', $received)->whereDate('purchase_date', '<', $from)->sum('total')
            - (float) $supplier->returns()->where('status', 'posted')->whereDate('return_date', '<', $from)->sum('total')
            - (float) $supplier->payments()->whereNull('voided_at')->whereDate('payment_date', '<', $from)->sum('amount');

        $rows = collect();
        foreach ($supplier->purchases()->with('store')->whereIn('status', $received)->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])->get() as $p) {
            $rows->push(['date' => $p->purchase_date, 'seq' => $p->created_at, 'type' => 'Purchase', 'number' => $p->number, 'url' => route('purchases.show', $p),
                'description' => trim(__('Invoice :number', ['number' => $p->supplier_invoice_number ?: '—']).' · '.$p->store?->name), 'credit' => (float) $p->total, 'debit' => 0.0]);
        }
        foreach ($supplier->returns()->with('purchase')->where('status', 'posted')->whereBetween('return_date', [$from->toDateString(), $to->toDateString()])->get() as $r) {
            $rows->push(['date' => $r->return_date, 'seq' => $r->posted_at ?? $r->created_at, 'type' => 'Return', 'number' => $r->number, 'url' => route('purchase-returns.show', $r),
                'description' => __('Against :number', ['number' => $r->purchase?->number]), 'credit' => 0.0, 'debit' => (float) $r->total]);
        }
        foreach ($supplier->payments()->whereNull('voided_at')->whereBetween('payment_date', [$from->toDateString(), $to->toDateString()])->get() as $pay) {
            $rows->push(['date' => $pay->payment_date, 'seq' => $pay->created_at, 'type' => 'Payment', 'number' => $pay->number, 'url' => route('supplier-payments.show', $pay),
                'description' => __(SupplierPayment::METHODS[$pay->method] ?? $pay->method).($pay->reference ? ' · '.$pay->reference : ''), 'credit' => 0.0, 'debit' => (float) $pay->amount]);
        }

        $balance = $opening;
        $credits = $debits = 0.0;
        $rows = $rows->sortBy([['date', 'asc'], ['seq', 'asc']])->values()->map(function ($row) use (&$balance, &$credits, &$debits) {
            $balance += $row['credit'] - $row['debit'];
            $credits += $row['credit'];
            $debits += $row['debit'];
            $row['balance'] = $balance;

            return $row;
        });

        return ['opening' => $opening, 'rows' => $rows, 'credits' => $credits, 'debits' => $debits, 'closing' => $balance];
    }

    private function validated(Request $request, ?Supplier $supplier = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['boolean'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'gstin' => ['nullable', 'string', 'max:30'],
            'pan' => ['nullable', 'string', 'max:30'],
            'tax_registration_number' => ['nullable', 'string', 'max:50'],
            'default_currency_code' => ['required', 'string', 'size:3'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'notes' => ['nullable', 'string'],
        ]);
        $data['country_code'] = strtoupper($data['country_code']);
        $data['default_currency_code'] = strtoupper($data['default_currency_code']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
