<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Http\Request;

class SetSecurityHeaders
{
    /**
     * Ideally we move away from X-Frame-Options/X-XSS-Protection and implement a
     * proper standard CSP, but I can guarantee that will break for a lot of folks
     * using custom plugins and who knows what image embeds.
     *
     * We'll circle back to that at a later date when it can be more fully controlled
     * by the admin to support those cases without too much trouble.
     */
    private static array $headers = [
        'X-Frame-Options' => 'DENY',
        'X-Content-Type-Options' => 'nosniff',
        'X-XSS-Protection' => '1; mode=block',
        // Send only the origin to other sites, never full panel URLs (they can hold IDs and tokens).
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(self), usb=(), interest-cohort=()',
        'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
        'X-Permitted-Cross-Domain-Policies' => 'none',
        // A baseline policy that blocks clickjacking, <base> hijacking and plugins
        // without restricting scripts (reCAPTCHA, Stripe and themes load their own).
        'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'self'; object-src 'none'",
    ];

    /**
     * Enforces some basic security headers on all responses returned by the software.
     * If a header has already been set in another location within the code it will be
     * skipped over here.
     *
     * @param (\Closure(mixed): \Illuminate\Http\Response) $next
     */
    public function handle(Request $request, \Closure $next): mixed
    {
        $response = $next($request);

        // Settings -> Themes shows live storefront previews in iframes. Only
        // root admins get the preview layout, and only the panel itself may
        // frame it; every other response keeps X-Frame-Options: DENY.
        if ($this->isFramablePreview($request)) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
        }

        // Browsers only use HSTS over HTTPS. No includeSubDomains: customer subdomains
        // (play., mc., BlueMap and the like) can point at plain-HTTP game servers.
        if ($request->isSecure() && !$response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            if (!$response->headers->has('Content-Security-Policy')) {
                $response->headers->set('Content-Security-Policy', static::$headers['Content-Security-Policy'] . '; upgrade-insecure-requests');
            }
        }

        foreach (static::$headers as $key => $value) {
            if (! $response->headers->has($key)) {
                $response->headers->set($key, $value);
            }
        }

        return $response;
    }

    private function isFramablePreview(Request $request): bool
    {
        if (! $request->isMethod('GET') || ! is_string($request->query('frontend_theme_preview'))) {
            return false;
        }

        try {
            return (bool) $request->user()?->root_admin;
        } catch (\Throwable) {
            return false;
        }
    }
}
