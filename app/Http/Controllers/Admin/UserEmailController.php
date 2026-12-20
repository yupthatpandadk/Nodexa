<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Illuminate\Http\Response;
use Pterodactyl\Models\User;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Http\Controllers\ClientExtrasController;

/** The email history of a customer, as admins see it under Admin → Users. */
class UserEmailController extends Controller
{
    public function index(User $user): View
    {
        return view('admin.users.emails', [
            'user' => $user,
            'emails' => DB::table('nodexa_email_logs')->where('user_id', $user->id)->orderByDesc('sent_at')->orderByDesc('id')
                ->paginate(30, ['id', 'subject', 'category', 'redacted', 'cc', 'sent_at']),
            'email' => null,
        ]);
    }

    public function show(User $user, int $email): View
    {
        $row = DB::table('nodexa_email_logs')->where('user_id', $user->id)->where('id', $email)->first();
        abort_unless($row, 404);

        return view('admin.users.emails', ['user' => $user, 'emails' => null, 'email' => $row]);
    }

    public function body(User $user, int $email): Response
    {
        $row = DB::table('nodexa_email_logs')->where('user_id', $user->id)->where('id', $email)->first();
        abort_unless($row, 404);

        return ClientExtrasController::emailBodyResponse($row);
    }
}
