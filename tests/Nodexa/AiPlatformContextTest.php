<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodexa\Ai\AiPlatformContext;

final class AiPlatformContextTest extends TestCase
{
    public function test_topics_are_allowlisted_and_staff_guidance_requires_permission(): void
    {
        $user = new #[\Pterodactyl\Models\Attributes\Identifiable('user')] class extends User {
            public bool $staff = false;
            public function hasAdminAccess(): bool { return $this->staff || $this->root_admin; }
            public function hasPermission(string $permission): bool { return $permission === 'nodes.view'; }
        };
        $user->root_admin = false;
        $this->assertNotNull(AiPlatformContext::guidance($user, 'billing'));
        $this->assertNull(AiPlatformContext::guidance($user, 'admin-nodes'));
        $this->assertNull(AiPlatformContext::guidance($user, '/admin/users/123'));
        $user->staff = true;
        $this->assertNotNull(AiPlatformContext::guidance($user, 'admin-nodes'));
        $this->assertNull(AiPlatformContext::guidance($user, 'admin-database'));
        $this->assertNull(AiPlatformContext::guidance($user, 'admin-updates'));
        $user->root_admin = true;
        $this->assertNotNull(AiPlatformContext::guidance($user, 'admin-updates'));
    }
}
