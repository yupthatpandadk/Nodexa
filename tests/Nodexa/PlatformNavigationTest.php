<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodexa\PlatformNavigation;

final class PlatformNavigationTest extends TestCase
{
    private function user(bool $staff, bool $owner, array $permissions): User
    {
        $user = new #[\Pterodactyl\Models\Attributes\Identifiable('user')] class extends User {
            public bool $staff = false;
            public array $testPermissions = [];
            public function hasAdminAccess(): bool { return $this->staff || $this->root_admin; }
            public function hasPermission(string $permission): bool { return $this->root_admin || in_array($permission, $this->testPermissions, true); }
        };
        $user->staff = $staff;
        $user->root_admin = $owner;
        $user->testPermissions = $permissions;

        return $user;
    }

    public function test_customer_cannot_see_admin_modules_and_disabled_ai_is_hidden(): void
    {
        $this->assertSame([], PlatformNavigation::admin($this->user(false, false, [])));
        $routes = array_column(PlatformNavigation::customer(false), 0);
        $this->assertContains('store.client.services', $routes);
        $this->assertContains('store.client.invoices', $routes);
        $this->assertNotContains('store.client.ai', $routes);
        $this->assertContains('store.client.ai', array_column(PlatformNavigation::customer(true), 0));
    }

    public function test_delegated_staff_sees_only_permitted_modules_and_never_owner_integrations(): void
    {
        $routes = array_column(PlatformNavigation::admin($this->user(true, false, ['nodes.view', 'tickets.view', 'settings.view', 'updates.view'])), 0);
        $this->assertContains('admin.nodes', $routes);
        $this->assertContains('admin.tickets', $routes);
        foreach (['admin.settings', 'admin.updates', 'admin.backups', 'admin.ai', 'admin.proxmox', 'admin.databases', 'admin.store'] as $route) {
            $this->assertNotContains($route, $routes);
        }
    }

    public function test_owner_sees_all_platform_modules(): void
    {
        $routes = array_column(PlatformNavigation::admin($this->user(true, true, [])), 0);
        foreach (['admin.store', 'admin.databases', 'admin.nodes', 'admin.updates', 'admin.ai', 'admin.backups'] as $route) {
            $this->assertContains($route, $routes);
        }
        $this->assertSame($routes, array_unique($routes));
    }
}
