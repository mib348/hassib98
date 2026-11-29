<?php

namespace App\Http\Controllers;

use App\Support\MasterAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class MasterAdminController extends Controller
{
    public function index(Request $request)
    {
        return view('master_admin', [
            'authenticated' => MasterAdmin::authenticated($request),
            'section' => MasterAdmin::section($request->query('section')),
            'pages' => MasterAdmin::PAGES,
        ]);
    }

    public function login(Request $request)
    {
        $section = MasterAdmin::section($request->input('section'));
        $key = 'master-admin-login:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response('Too many login attempts. Please try again in a minute.', 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }

        $hash = MasterAdmin::passwordHash();
        $password = $request->input('password');
        $valid = $hash !== null && is_string($password)
            && hash_equals($hash, hash('sha256', $password));

        if (! $valid) {
            RateLimiter::hit($key, 60);

            return $this->redirectAfterAccessChange($request, $section)
                ->withErrors(['password' => 'Unable to sign in with that password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('master_admin', [
            'fingerprint' => $hash,
            'expires_at' => now()->addMinutes((int) config('session.lifetime'))->timestamp,
        ]);

        return $this->redirectAfterAccessChange($request, $section);
    }

    public function logout(Request $request)
    {
        $request->session()->forget('master_admin');
        $request->session()->regenerate();

        return $this->redirectAfterAccessChange($request, MasterAdmin::section($request->input('section')));
    }

    /**
     * Decide where to send the user after signing in, failing to sign in, or signing out.
     *
     * The Tech Admin page reuses this exact login/logout logic (same password, same
     * session, same 5-attempts-per-minute limit) through its own routes named
     * "tech_admin.login" / "tech_admin.logout". Those users go back to the Tech Admin
     * page they came from, keeping its original query string - for example Shopify's
     * "host"/"shop" values, so the page stays in its embedded Shopify layout.
     * Everyone else goes back to the Master Admin shell with the chosen section.
     *
     * Both targets are built from OUR OWN route names, so a visitor can never use
     * these values to redirect someone to a different website.
     */
    private function redirectAfterAccessChange(Request $request, string $section)
    {
        return $request->routeIs('tech_admin.*')
            ? redirect()->route('tech_admin.index', $request->query())
            : redirect()->route('master_admin.index', ['section' => $section]);
    }

    public function session(Request $request)
    {
        return MasterAdmin::authenticated($request)
            ? response()->json(['expires_at' => $request->session()->get('master_admin.expires_at')])
            : response()->json(['message' => 'Master access has ended.'], 401);
    }
}
