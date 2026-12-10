<?php

namespace Pterodactyl\Transformers\Api\Client;

use Pterodactyl\Models\User;

class AccountTransformer extends BaseClientTransformer
{
    /**
     * Return the resource name for the JSONAPI output.
     */
    public function getResourceName(): string
    {
        return 'user';
    }

    /**
     * Return basic information about the currently logged-in user.
     */
    public function transform(User $model): array
    {
        return [
            'id' => $model->id,
            'admin' => $model->root_admin,
            // Used by Android for a server-verified Admin Panel menu.
            // Role admins may access only the administration areas granted by middleware.
            'admin_panel_access' => $model->hasAdminAccess(),
            'username' => $model->username,
            'email' => $model->email,
            'first_name' => $model->name_first,
            'last_name' => $model->name_last,
            'language' => $model->language,
            // Used by the Android app shell (account header and Support badge).
            'avatar_url' => \Pterodactyl\Services\Nodexa\UserAvatar::hasUpload($model)
                ? \Pterodactyl\Services\Nodexa\UserAvatar::url($model, 160)
                : null,
            'tickets_awaiting_reply' => $this->ticketsAwaitingReply($model),
        ];
    }

    /**
     * Support tickets where staff answered and the customer has not replied yet.
     */
    private function ticketsAwaitingReply(User $model): int
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('nodexa_support_tickets')) {
                return 0;
            }

            return \Illuminate\Support\Facades\DB::table('nodexa_support_tickets')
                ->where('user_id', $model->id)
                ->whereNull('merged_into_id')
                ->whereIn('status', ['answered', 'waiting_customer'])
                ->count();
        } catch (\Throwable $exception) {
            report($exception);

            return 0;
        }
    }
}
