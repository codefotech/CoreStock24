<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /** The account BaseSeeder creates. */
    private const DEMO_EMAIL = 'admin@corestock24.test';

    private const DEMO_PASSWORD = 'password';

    public function show()
    {
        return view('auth.login', ['demoLogin' => $this->demoLogin()]);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('These credentials do not match our records.')]);
        }

        $request->session()->regenerate();
        $user = $request->user();
        if (! $user->is_active) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => __('This account is deactivated.')]);
        }
        $user->update(['last_login_at' => now()]);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** Switch the store the user is working in (FR-STR-01 "switch to"). */
    public function switchStore(Request $request, Store $store)
    {
        abort_unless($request->user()->canAccessStore($store), 403);
        $request->user()->update(['current_store_id' => $store->id]);

        return back()->with('success', __('Now working in :name.', ['name' => $store->name]));
    }

    /**
     * The demo account to show on the login page, or null. Only on demo and development sites, and only while its
     * default password still works, so a real installation never advertises a login.
     */
    private function demoLogin(): ?array
    {
        if (! config('corestock.demo')) {
            return null;
        }
        $hash = User::where('email', self::DEMO_EMAIL)->where('is_active', true)->value('password');
        // Hash::check is slow on purpose; remember the answer per hash, so a password change takes effect at once.
        $works = $hash !== null && Cache::remember('corestock.demo_login.'.md5($hash), 3600,
            fn () => Hash::check(self::DEMO_PASSWORD, $hash));

        return $works ? ['email' => self::DEMO_EMAIL, 'password' => self::DEMO_PASSWORD] : null;
    }
}
