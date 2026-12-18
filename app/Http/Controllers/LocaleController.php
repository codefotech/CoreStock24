<?php

namespace App\Http\Controllers;

use App\Services\Localization;
use App\Services\Money;
use Illuminate\Http\Request;

/** Language and display-currency switchers in the top bar (and the login page). */
class LocaleController extends Controller
{
    public function switchLocale(Request $request, string $locale)
    {
        abort_unless(Localization::isSupported($locale), 404);

        $request->session()->put('locale', $locale);
        if ($user = $request->user()) {
            $user->update(['locale' => $locale]);
        }

        return back();
    }

    public function switchCurrency(Request $request, string $code)
    {
        $currency = Money::get(strtoupper($code));
        abort_unless($currency && $currency->is_active, 404);

        $request->session()->put('currency_code', $currency->code);
        if ($user = $request->user()) {
            $user->update(['currency_code' => $currency->code]);
        }

        return back();
    }
}
