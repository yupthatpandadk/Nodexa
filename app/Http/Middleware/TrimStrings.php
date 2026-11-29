<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as BaseTrimmer;

class TrimStrings extends BaseTrimmer
{
    /**
     * The names of the attributes that should not be trimmed.
     */
    public function handle($request, \Closure $next)
    {
        if (DatabaseBrowserInput::matches($request)) {
            return $next($request);
        }
        return parent::handle($request, $next);
    }

    protected $except = [
        'password',
        'password_confirmation',
    ];
}
