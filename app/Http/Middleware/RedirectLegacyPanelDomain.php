<?php

namespace Pterodactyl\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectLegacyPanelDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $canonicalUrl = rtrim((string) config('app.url'), '/');
        $canonicalHost = strtolower((string) parse_url($canonicalUrl, PHP_URL_HOST));
        $requestHost = strtolower($request->getHost());

        // Only explicitly configured legacy hosts may redirect to APP_URL.
        $aliases = array_map('strtolower', (array) config('nodexa.legacy_panel_hosts', []));
        if ($canonicalHost === 'nordicnode.org') {
            $aliases[] = 'panel.nordicnode.org';
        }
        if (
            $canonicalHost !== '' && $requestHost !== $canonicalHost
            && in_array($requestHost, $aliases, true)
            && in_array($request->getMethod(), ['GET', 'HEAD'], true)
        ) {
            return redirect()->away($canonicalUrl . $request->getRequestUri(), 301);
        }

        return $next($request);
    }
}
