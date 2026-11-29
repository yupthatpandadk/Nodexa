<?php

namespace Pterodactyl\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

final class VpsCredentialLock
{
    public function handle(Request $request, Closure $next): Response
    {
        // Authenticate and check the owner before attempting a service lock.
        $service = (int) $request->route('service');
        abort_unless($request->user(), 401);
        abort_unless(\Illuminate\Support\Facades\DB::table('nodexa_flax_services')
            ->where('id', $service)->where('user_id', $request->user()->id)
            ->whereIn('status', ['active', 'suspended'])->whereNotNull('upstream_server_id')->exists(), 404);
        $lock = Cache::lock('nodexa:vps:password-reset:lock:' . $service, 180);
        if (!$lock->get()) {
            $message = 'En password-handling er allerede i gang for denne VPS. Prøv igen om lidt.';
            return $request->expectsJson() || $request->routeIs('store.client.vps.password.reveal')
                ? response()->json(['message' => $message], 409)->header('Cache-Control', 'private, no-store, max-age=0')
                : back()->withErrors(['vps' => $message]);
        }
        try {
            return $next($request);
        } finally {
            $lock->release();
        }
    }
}
