<?php

namespace Pterodactyl\Http\Controllers\Admin\Settings;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Illuminate\Contracts\Console\Kernel;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

/** One-click "require 2FA for admins" from the admin overview. Owner only (settings area). */
class TwoFactorRequirementController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private SettingsRepositoryInterface $settings, private Kernel $kernel)
    {
    }

    /** Admins (owners and users with a role) that have not turned on 2FA. */
    public static function adminsWithout2fa(): \Illuminate\Support\Collection
    {
        return DB::table('users')
            ->where('use_totp', false)
            ->where(fn ($q) => $q->where('root_admin', true)->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('role_user')->whereColumn('role_user.user_id', 'users.id')))
            ->orderBy('username')
            ->get(['id', 'username', 'email', 'root_admin']);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->root_admin, 403);
        if ((int) config('pterodactyl.auth.2fa_required') === RequireTwoFactorAuthentication::LEVEL_NONE) {
            $this->settings->set('settings::pterodactyl:auth:2fa_required', (string) RequireTwoFactorAuthentication::LEVEL_ADMIN);
            config()->set('pterodactyl.auth.2fa_required', RequireTwoFactorAuthentication::LEVEL_ADMIN);
            try {
                $this->kernel->call('queue:restart');
            } catch (\Throwable) {
            }
        }
        $this->alert->success('2FA er nu påkrævet for alle admins. Admins uden 2FA bliver sendt til kontosiden for at slå det til.')->flash();

        return redirect()->route('admin.index');
    }
}
