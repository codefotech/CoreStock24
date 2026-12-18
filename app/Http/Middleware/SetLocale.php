<?php

namespace App\Http\Middleware;

use App\Services\Localization;
use App\Services\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pick the language for this request: the user's saved preference, then the session choice
 * (guests on the login page), then the company default from Settings, then config('app.locale').
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $candidates = [
            $request->user()?->locale,
            $request->session()->get('locale'),
            $request->header('X-Locale'),
            Settings::get('default_locale'),
            config('app.locale'),
        ];

        foreach ($candidates as $code) {
            if (Localization::isSupported($code)) {
                Localization::apply($code);
                break;
            }
        }

        return $next($request);
    }
}
