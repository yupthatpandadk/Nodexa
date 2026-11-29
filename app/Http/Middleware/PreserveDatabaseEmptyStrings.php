<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;

class PreserveDatabaseEmptyStrings extends ConvertEmptyStringsToNull
{
    public function handle($request, \Closure $next)
    {
        if (DatabaseBrowserInput::matches($request)) {
            return $next($request);
        }
        return parent::handle($request, $next);
    }
}
