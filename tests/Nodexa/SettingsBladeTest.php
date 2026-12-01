<?php

namespace Pterodactyl\Tests\Nodexa;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class SettingsBladeTest extends TestCase
{
    public static function views(): array
    {
        return [
            'general' => ['admin/settings/index.blade.php', 'nx-st-savebar'],
            'mail' => ['admin/settings/mail.blade.php', 'nx-panel-resend'],
            'advanced' => ['admin/settings/advanced.blade.php', 'recaptcha:enabled'],
            'themes' => ['admin/settings/themes.blade.php', 'nxAccentHex'],
            'navigation' => ['admin/settings/navigation.blade.php', 'nxNavRows'],
            'error center' => ['admin/errors/index.blade.php', 'nx-ec-hero'],
            'site access' => ['admin/site-access/index.blade.php', 'nx-sa-state'],
            'roles' => ['admin/roles/index.blade.php', 'nx-ro-matrix'],
            'database hosts' => ['admin/databases/index.blade.php', 'nx-db-dialog'],
            'database host' => ['admin/databases/view.blade.php', 'nx-db-table'],
            'locations' => ['admin/locations/index.blade.php', 'nx-lo-dialog'],
            'location' => ['admin/locations/view.blade.php', 'nx-lo-nodes'],
            'location flag' => ['partials/admin/location-flag.blade.php', 'nx-lo-flag'],
            'nodes' => ['admin/nodes/index.blade.php', 'nx-mg-row--node'],
            'new node' => ['admin/nodes/new.blade.php', 'data-gib-for'],
            'servers' => ['admin/servers/index.blade.php', 'nx-mg-row--server'],
            'new server' => ['admin/servers/new.blade.php', 'nx-skin'],
            'users' => ['admin/users/index.blade.php', 'nx-mg-row--user'],
            'new user' => ['admin/users/new.blade.php', 'nu-gen'],
            'proxmox' => ['admin/proxmox/index.blade.php', 'nx-pve-banner'],
            'node about' => ['admin/nodes/view/index.blade.php', 'nx-nv-meters'],
            'node settings' => ['admin/nodes/view/settings.blade.php', 'reset_secret'],
            'node configuration' => ['admin/nodes/view/configuration.blade.php', 'nx-cfg-full'],
            'node allocation' => ['admin/nodes/view/allocation.blade.php', 'nx-al-list'],
            'node servers' => ['admin/nodes/view/servers.blade.php', 'nx-nv-list'],
            'node header' => ['partials/admin/node-header.blade.php', 'nx-nv-status'],
            'tickets' => ['admin/tickets/index.blade.php', 'nx-sp-filters'],
            'ticket' => ['admin/tickets/show.blade.php', 'nx-sp-thread'],
            'ticket settings' => ['admin/tickets/settings.blade.php', 'nx-panel-departments'],
            'knowledgebase' => ['admin/knowledgebase/index.blade.php', 'nx-kb-list'],
            'kb article' => ['admin/knowledgebase/article.blade.php', 'kb-image-button'],
            'operations' => ['admin/operations/index.blade.php', 'nx-panel-billing'],
            'wallet' => ['admin/wallet/index.blade.php', 'nx-wl-credit'],
            'cfx eup' => ['admin/cfx-eup/index.blade.php', 'nx-panel-keys'],
            'flax' => ['admin/flax-reseller/index.blade.php', 'nx-panel-services'],
            'store' => ['admin/store/index.blade.php', 'nx-panel-payments'],
            'mounts' => ['admin/mounts/index.blade.php', 'nx-mt-dialog'],
            'mount' => ['admin/mounts/view.blade.php', 'addNodesModal'],
            'addons' => ['admin/addons/index.blade.php', 'nx-ad-grid'],
            'addon' => ['admin/addons/show.blade.php', 'nx-ad-eggs'],
            'nests' => ['admin/nests/index.blade.php', 'nx-egg-dialog'],
            'new nest' => ['admin/nests/new.blade.php', 'nest-name'],
            'nest' => ['admin/nests/view.blade.php', 'nx-eg-list'],
            'egg config' => ['admin/eggs/view.blade.php', 'egg-header'],
            'egg variables' => ['admin/eggs/variables.blade.php', 'nx-ev-perms'],
            'egg scripts' => ['admin/eggs/scripts.blade.php', 'nx-es-editor'],
            'new egg' => ['admin/eggs/new.blade.php', 'nx-egg'],
            'egg header' => ['partials/admin/egg-header.blade.php', 'nx-st-tabs'],
            'server header' => ['admin/servers/partials/navigation.blade.php', 'nx-sv-tabs'],
            'server about' => ['admin/servers/view/index.blade.php', 'nx-sv-meters'],
            'server details' => ['admin/servers/view/details.blade.php', 'pUserId'],
            'server build' => ['admin/servers/view/build.blade.php', 'nx-sv-unit'],
            'server startup' => ['admin/servers/view/startup.blade.php', 'nx-sv-use-default'],
            'server databases' => ['admin/servers/view/database.blade.php', 'nx-sv-row--db'],
            'server mounts' => ['admin/servers/view/mounts.blade.php', 'nx-sv-row--mount'],
            'server manage' => ['admin/servers/view/manage.blade.php', 'transferServerModal'],
            'server delete' => ['admin/servers/view/delete.blade.php', 'data-confirm-for'],
            'user' => ['admin/users/view.blade.php', 'uv-gen'],
            'api keys' => ['admin/api/index.blade.php', 'revoke-key'],
            'new api key' => ['admin/api/new.blade.php', 'nx-api-perm'],
            'sftp servers' => ['admin/sftp-servers/index.blade.php', 'sf-root'],
            'sftp files' => ['admin/sftp-servers/files.blade.php', 'nx-fm-editor'],
            'proxmox templates' => ['admin/proxmox/templates.blade.php', 'nx-vt-grid'],
            'egg packages' => ['admin/store/egg-packages.blade.php', 'nx-ep-prod'],
            'minecraft packages' => ['admin/store/minecraft-packages.blade.php', 'nx-ep-tier'],
            'flash partial' => ['partials/admin/flash.blade.php', 'nx-st-alert'],
            'nav partial' => ['partials/admin/settings/nav.blade.php', 'nx-st-tabs'],
        ];
    }

    #[DataProvider('views')]
    public function test_settings_view_compiles_to_valid_php(string $view, string $marker): void
    {
        $file = dirname(__DIR__, 2) . '/resources/views/' . $view;
        $compiler = new BladeCompiler(new Filesystem(), sys_get_temp_dir());
        $compiled = $compiler->compileString(file_get_contents($file));
        $temp = tempnam(sys_get_temp_dir(), 'nodexa-settings-view-');
        self::assertNotFalse($temp);
        try {
            file_put_contents($temp, $compiled);
            $process = new Process([PHP_BINARY, '-l', $temp]);
            $process->run();
            self::assertTrue($process->isSuccessful(), $process->getOutput() . $process->getErrorOutput());
            self::assertStringNotContainsString('@endphp', $compiled);
            self::assertStringContainsString($marker, $compiled);
        } finally {
            unlink($temp);
        }
    }

    public function test_mail_center_lives_under_settings(): void
    {
        $root = dirname(__DIR__, 2);
        self::assertFileDoesNotExist($root . '/resources/views/admin/mail/index.blade.php');
        $mail = file_get_contents($root . '/resources/views/admin/settings/mail.blade.php');
        foreach (['admin.mail.send', 'admin.mail.test', 'admin.mail.resend-welcome', 'admin.mail.resend-server', 'admin.mail.resend-vps', 'admin.mail.vps-delivery'] as $route) {
            self::assertStringContainsString($route, $mail);
        }
        self::assertStringNotContainsString("route('admin.mail')", file_get_contents($root . '/app/Http/Controllers/Admin/MailCenterController.php'));
    }
}
