<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    protected function inExceptArray($request)
    {
        // Legacy staff/device endpoints keep their existing exemption. Only the
        // password-protected pages opt into Laravel's CSRF checks: Master Admin's
        // login/logout forms, and Tech Admin's login/logout plus its door/restart
        // command POSTs. Tech Admin is now unlocked by a session cookie, so without
        // this check another website could make a signed-in browser open doors.
        // The Tech Admin page already sends "_token" with every POST it makes.
        //
        // Exception: Tech Admin requests that carry "Authorization: Bearer <Shopify
        // session token>" (the page opened inside the Shopify admin). Those are not
        // cookie-authenticated - the browser blocks our cookie inside Shopify's
        // iframe, which is exactly why the CSRF check failed there with "419 Page
        // Expired". A forged cross-site request cannot carry a valid Shopify token,
        // and TechAdminController refuses any invalid one, so CSRF is not needed.
        if ($request->is('tech/admin', 'tech/admin/*') && $request->bearerToken() !== null) {
            return true;
        }

        return $request->is('master/admin', 'master/admin/*', 'tech/admin', 'tech/admin/*')
            ? false
            : parent::inExceptArray($request);
    }

    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        '*',
    ];
}
