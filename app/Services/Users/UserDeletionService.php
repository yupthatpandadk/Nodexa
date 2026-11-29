<?php

namespace Pterodactyl\Services\Users;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Exceptions\DisplayException;

class UserDeletionService
{
    /**
     * Delete a user from the panel only if they have no servers attached to their account.
     *
     * @throws DisplayException
     */
    public function handle(int|User $user): ?bool
    {
        $user = $user instanceof User ? $user : User::query()->findOrFail($user);

        $servers = Server::query()->where('owner_id', $user->id)->count();
        if ($servers > 0) {
            throw new DisplayException(trans('admin/user.exceptions.user_has_servers'));
        }

        // Custom Nodexa products are not represented in Pterodactyl's servers table.
        // Keep owner and financial history intact until all live services are settled.
        foreach (['nodexa_flax_services', 'nodexa_subscriptions', 'nodexa_cfx_eup_orders'] as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table)
                && \Illuminate\Support\Facades\DB::table($table)->where('user_id', $user->id)
                    ->whereNotIn('status', ['cancelled', 'terminated', 'refunded', 'wallet_refunded'])->exists()) {
                throw new DisplayException('Brugeren har Nodexa-services eller ordrer, der først skal afvikles.');
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('nodexa_wallets')
            && \Illuminate\Support\Facades\DB::table('nodexa_wallets')->where('user_id', $user->id)
                ->where('balance_cents', '!=', 0)->exists()) {
            throw new DisplayException('Brugerens Wallet-saldo skal afstemmes før sletning.');
        }

        return $user->delete();
    }
}
