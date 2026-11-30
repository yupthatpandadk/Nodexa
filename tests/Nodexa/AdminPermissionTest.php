<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\TestCase;
use Pterodactyl\Http\Middleware\AdminPermission;
use Pterodactyl\Models\User;

final class AdminPermissionTest extends TestCase
{
    private function makeRequest(string $method, string $uri, array $permissions, bool $root = false): Request
    {
        $user = new #[\Pterodactyl\Models\Attributes\Identifiable('user')] class extends User {
            public array $testPermissions = [];

            public function hasAdminAccess(): bool
            {
                return true;
            }

            public function hasPermission(string $permission): bool
            {
                return in_array($permission, $this->testPermissions, true);
            }
        };
        $user->root_admin = $root;
        $user->testPermissions = $permissions;
        $request = Request::create('/' . $uri, $method);
        $request->setUserResolver(fn () => $user);
        $request->setRouteResolver(fn () => new Route([$method], $uri, fn () => null));
        return $request;
    }

    public function test_unnamed_delegated_route_uses_registered_uri(): void
    {
        self::assertTrue(AdminPermission::allows($this->makeRequest('PATCH', 'admin/users/view/{user}', ['users.manage'])));
    }

    public function test_owner_only_changes_cannot_be_delegated(): void
    {
        self::assertFalse(AdminPermission::allows($this->makeRequest('PATCH', 'admin/roles/{role}', ['roles.manage'])));
        self::assertFalse(AdminPermission::allows($this->makeRequest('GET', 'admin/nodes/view/{node}/configuration', ['nodes.view'])));
        self::assertTrue(AdminPermission::allows($this->makeRequest('PATCH', 'admin/roles/{role}', [], true)));
    }

    public function test_wallet_permissions_are_independent(): void
    {
        self::assertFalse(AdminPermission::allows($this->makeRequest('POST', 'admin/wallet/credit', ['operations.manage'])));
        self::assertTrue(AdminPermission::allows($this->makeRequest('POST', 'admin/wallet/credit', ['wallet.manage'])));
    }

    public function test_mail_admins_can_open_settings_mail_but_not_change_smtp(): void
    {
        self::assertTrue(AdminPermission::allows($this->makeRequest('GET', 'admin/settings/mail', ['mail.view'])));
        self::assertFalse(AdminPermission::allows($this->makeRequest('GET', 'admin/settings/mail', [])));
        self::assertFalse(AdminPermission::allows($this->makeRequest('PATCH', 'admin/settings/mail', ['mail.manage', 'settings.manage'])));
        self::assertFalse(AdminPermission::allows($this->makeRequest('POST', 'admin/settings/mail/test', ['mail.manage'])));
        self::assertFalse(AdminPermission::allows($this->makeRequest('GET', 'admin/settings', ['mail.view'])));
        self::assertTrue(AdminPermission::allows($this->makeRequest('POST', 'admin/mail/send', ['mail.manage'])));
    }
}
