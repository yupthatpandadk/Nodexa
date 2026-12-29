<?php

namespace Pterodactyl\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class AdminPermission
{
    private const AREAS = [
        'settings' => 'settings',
        'api' => 'api',
        'mail' => 'mail',
        'updates' => 'updates',
        'addons' => 'addons',
        'store' => 'store',
        'tickets' => 'tickets',
        'errors' => 'errors',
        'databases' => 'databases',
        'locations' => 'locations',
        'nodes' => 'nodes',
        'network' => 'nodes',
        'servers' => 'servers',
        'users' => 'users',
        'mounts' => 'mounts',
        'nests' => 'nests',
        'roles' => 'roles',
        'site-access' => 'site_access',
        'knowledgebase' => 'knowledgebase',
        'announcements' => 'announcements',
        'quotes' => 'store',
        'invoice-settings' => 'store',
        'credit-notes' => 'store',
        'accounting' => 'store',
        'customer-groups' => 'store',
        'fraud' => 'store',
        'currencies' => 'store',
        'domains' => 'store',
        'operations' => 'operations',
        'wallet' => 'wallet',
        'cfx-eup' => 'cfx_eup',
        'flax-reseller' => 'flax_reseller',
        'flax' => 'flax_reseller',
    ];

    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();
        if (!$user) {
            throw new AccessDeniedHttpException();
        }

        if ($user->root_admin || ($user->hasAdminAccess() && in_array($request->route()?->getName(), ['admin.index', 'admin.platform'], true))) {
            return $next($request);
        }

        if (!self::allows($request)) {
            throw new AccessDeniedHttpException('You do not have permission to access this Nodexa administration area.');
        }

        return $next($request);
    }

    public static function allows(Request $request): bool
    {
        $user = $request->user();
        if (!$user || !$user->hasAdminAccess()) {
            return false;
        }
        if ($user->root_admin || in_array($request->route()?->getName(), ['admin.index', 'admin.platform'], true)) {
            return true;
        }
        $route = $request->route();
        // Use the registered route URI, not the user-controlled request path.
        // Legacy unnamed admin routes otherwise fail for delegated admins.
        $uri = explode('/', trim((string) $route?->uri(), '/'));
        if (($uri[0] ?? '') !== 'admin') {
            return false;
        }
        // The admin guide is readable by everyone with admin access; installing
        // the customer docs into the Vidensbase needs knowledgebase rights.
        if (($uri[1] ?? '') === 'docs') {
            return in_array($request->method(), ['GET', 'HEAD'], true) || $user->hasPermission('knowledgebase.manage');
        }
        $area = self::AREAS[$uri[1] ?? ''] ?? null;
        $action = in_array($request->method(), ['GET', 'HEAD'], true) ? 'view' : 'manage';

        // The Mail Center lives under Settings -> Mail. Delegated mail admins may
        // open that one page; SMTP changes and the rest of Settings stay owner-only.
        if ($area === 'settings' && $action === 'view' && count($uri) === 3 && $uri[2] === 'mail') {
            $area = 'mail';
        }

        // Node configuration and server-list pages expose Wings credentials.
        // Application API keys and updater logs are also owner-only.
        if (in_array($area, ['api', 'updates', 'settings'], true)
            || ($area === 'nodes' && in_array(end($uri), ['configuration', 'servers', 'settings'], true))) {
            return false;
        }

        // These operations can grant unrestricted privileges or run code on
        // infrastructure. They remain owner-only, even with a delegated role.
        if ($action === 'manage' && in_array($area, ['roles', 'api', 'updates', 'settings', 'nodes', 'mounts', 'nests'], true)) {
            return false;
        }
        return $area !== null && $user->hasPermission($area . '.' . $action);
    }
}
