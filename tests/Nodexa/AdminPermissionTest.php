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
        $user = $this->createMock(User::class);
        $user->method('getAttribute')->willReturnCallback(fn ($key) => $key === 'root_admin' ? $root : null);
        $user->method('hasAdminAccess')->willReturn(true);
        $user->method('hasPermission')->willReturnCallback(fn (string $permission) => in_array($permission, $permissions, true));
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
}
