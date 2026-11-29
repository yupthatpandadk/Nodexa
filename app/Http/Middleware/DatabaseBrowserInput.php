<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Http\Request;

/** Database values and keys are data, not ordinary form fields. */
final class DatabaseBrowserInput
{
    public static function matches(Request $request): bool
    {
        return preg_match('~^/api/client/servers/[^/]+/databases/[^/]+/browser(?:/|$)~D', $request->getPathInfo()) === 1;
    }
}
