<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Services\Audit;
use App\Services\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Currencies and exchange rates (Administration). Rates are entered by hand as
 * "units of this currency per 1 unit of the base currency".
 */
class CurrencyController extends Controller
{
    public function index()
    {
        $currencies = Currency::orderByDesc('is_base')->orderBy('code')->get();

        return view('admin.currencies.index', ['currencies' => $currencies, 'base' => Money::base()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['code'] = strtoupper($data['code']);
        abort_if(Currency::whereKey($data['code'])->exists(), 422, __('That currency already exists.'));

        $currency = Currency::create($data + ['rate_updated_at' => now(), 'is_base' => Currency::count() === 0]);
        Audit::log('created', $currency, $currency->code, null, $currency->toArray());
        Money::forget();

        return redirect()->route('currencies.index')->with('success', __('Currency :code added.', ['code' => $currency->code]));
    }

    public function update(Request $request, Currency $currency)
    {
        $data = $this->validated($request, $currency);
        unset($data['code']);
        if ($currency->is_base) {
            $data['exchange_rate'] = 1;   // the base is always 1
            $data['is_active'] = true;
        }
        $before = $currency->toArray();
        if ((float) $data['exchange_rate'] !== (float) $currency->exchange_rate) {
            $data['rate_updated_at'] = now();
        }
        $currency->update($data);
        Audit::log('updated', $currency, $currency->code, $before, $currency->fresh()->toArray());
        Money::forget();

        return redirect()->route('currencies.index')->with('success', __('Currency :code updated.', ['code' => $currency->code]));
    }

    /** Make another currency the base. Only sensible before transactions exist: amounts are NOT restated. */
    public function setBase(Request $request, Currency $currency)
    {
        $old = Money::base();
        if ($old->code === $currency->code) {
            return back();
        }
        abort_unless($currency->is_active, 422);

        DB::transaction(function () use ($currency, $old) {
            // Re-express every rate relative to the new base so conversions stay consistent.
            $factor = (float) $currency->exchange_rate;
            foreach (Currency::all() as $c) {
                $c->update(['is_base' => $c->code === $currency->code, 'exchange_rate' => (float) $c->exchange_rate / $factor]);
            }
            Audit::log('base_currency_changed', $currency, $currency->code, ['base' => $old->code], ['base' => $currency->code]);
        });
        Money::forget();

        return back()->with('warning', __('Base currency is now :code. Existing amounts were not converted; only use this on a fresh company.', ['code' => $currency->code]));
    }

    public function destroy(Currency $currency)
    {
        if ($currency->isInUse()) {
            return back()->with('error', __(':code is the base currency or is used on documents; deactivate it instead.', ['code' => $currency->code]));
        }
        Audit::log('deleted', $currency, $currency->code, $currency->toArray(), null);
        $currency->delete();
        Money::forget();

        return back()->with('success', __('Currency deleted.'));
    }

    private function validated(Request $request, ?Currency $existing = null): array
    {
        return $request->validate([
            'code' => $existing ? ['nullable'] : ['required', 'alpha', 'size:3'],
            'name' => ['required', 'string', 'max:60'],
            'symbol' => ['required', 'string', 'max:8'],
            'decimals' => ['required', 'integer', 'between:0,4'],
            'symbol_position' => ['required', 'in:before,after'],
            'exchange_rate' => ['required', 'numeric', 'gt:0'],
            'is_active' => ['nullable', 'boolean'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
