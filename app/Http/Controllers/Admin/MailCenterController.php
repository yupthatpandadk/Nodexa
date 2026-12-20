<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;

class MailCenterController extends Controller
{
    /** The old Mail Center address now opens Settings -> Mail. */
    public function index(): RedirectResponse
    {
        return redirect()->to(self::page('send'));
    }

    public static function page(string $tab): string
    {
        return route('admin.settings.mail') . '#' . $tab;
    }

    /** Data for the Mail Center tabs on Settings -> Mail. */
    public static function data(): array
    {
        return [
            'users' => User::query()->orderBy('email')->get(['id', 'email', 'username', 'name_first', 'name_last', 'root_admin']),
            'templates' => config('nodexa-mail.templates', []),
            'vpsDeliveryPreferences' => app(\Pterodactyl\Services\Nodexa\VpsDeliveryMailService::class)->preferences(),
            'recentVps' => auth()->user()->root_admin || auth()->user()->hasPermission('mail.manage')
                ? \Illuminate\Support\Facades\DB::table('nodexa_flax_services as s')
                    ->join('users as u', 'u.id', '=', 's.user_id')
                    ->where('s.status', 'active')->whereNotNull('s.upstream_server_id')->whereNotNull('s.provisioned_at')
                    ->orderByDesc('s.id')->select('s.id', 's.hostname', 'u.email', 'u.username')->get()
                : collect(),
            'recentServers' => Server::query()->with('user')->latest('id')->limit(50)->get(),
        ];
    }

    public function saveVpsDelivery(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'credentials' => ['nullable', 'boolean'],
        ]);
        app(\Pterodactyl\Services\Nodexa\VpsDeliveryMailService::class)->savePreferences(
            (bool) ($data['enabled'] ?? false),
            (bool) ($data['credentials'] ?? false),
        );

        return redirect()->to(self::page('auto'))->with('success', 'VPS-leveringsmail er gemt.');
    }

    public function resendVps(Request $request, int $service): RedirectResponse
    {
        abort_unless($request->user()->root_admin || $request->user()->hasPermission('mail.manage'), 403);
        $vps = \Illuminate\Support\Facades\DB::table('nodexa_flax_services')->where('id', $service)
            ->where('status', 'active')->whereNotNull('upstream_server_id')->whereNotNull('provisioned_at')->first(['user_id']);
        abort_unless($vps, 404);
        $sent = app(\Pterodactyl\Services\Nodexa\VpsDeliveryMailService::class)->send(
            $service, (int) $vps->user_id, app(\Pterodactyl\Services\Nodexa\FlaxResellerService::class), true
        );
        if (!$sent) {
            return redirect()->to(self::page('resend'))->withErrors(['mail' => 'VPS email could not be sent. Check SMTP configuration and the VPS owner.']);
        }
        return redirect()->to(self::page('resend'))->with('success', 'VPS delivery email for #' . $service . ' submitted to SMTP.');
    }

    public function resendWelcome(User $user): RedirectResponse
    {
        $name = trim(($user->name_first ?? '') . ' ' . ($user->name_last ?? '')) ?: $user->username;
        $brand = \Pterodactyl\Services\Nodexa\InvoiceSettings::get('company');
        $body = "Hej {$name},\n\nVelkommen til {$brand}. Din konto er klar.\n\nBrugernavn: {$user->username}\nE-mail: {$user->email}\n\nGå til kundeområdet: " . url('/client') . "\n\nHar du spørgsmål, er du altid velkommen til at skrive til os.\n\nVenlig hilsen\n{$brand}";

        Mail::send('emails.nodexa-message', ['recipient' => $name, 'body' => $body], function ($mail) use ($user) {
            $mail->to($user->email)->subject('Velkommen til ' . \Pterodactyl\Services\Nodexa\InvoiceSettings::get('company'));
            \Pterodactyl\Services\Nodexa\CustomerMail::tag($mail, 'general');
        });

        return redirect()->to(self::page('resend'))->with('success', 'Welcome email resent to ' . $user->email . '.');
    }

    public function resendServer(Server $server): RedirectResponse
    {
        $server->loadMissing(['user', 'allocation', 'node']);
        $user = $server->user;
        $name = trim(($user->name_first ?? '') . ' ' . ($user->name_last ?? '')) ?: $user->username;
        $address = $server->allocation ? ($server->allocation->ip_alias ?: $server->allocation->ip) . ':' . $server->allocation->port : 'Ikke tildelt';
        $node = $server->node ? $server->node->name : 'Ukendt';
        $texts = \Pterodactyl\Services\Nodexa\EmailTemplates::render('server_ready', [
            'navn' => $name, 'server' => $server->name, 'adresse' => $address, 'node' => $node,
            'ram' => $server->memory ? round($server->memory / 1024, 1) . ' GB' : 'Ubegrænset',
            'disk' => $server->disk ? round($server->disk / 1024, 1) . ' GB' : 'Ubegrænset',
            'cpu' => $server->cpu ? $server->cpu . ' %' : 'Ubegrænset',
            'link' => url('/server/' . $server->uuidShort),
        ]);
        $body = $texts['body'];
        $subject = $texts['subject'];

        Mail::send('emails.nodexa-message', ['recipient' => $name, 'body' => $body], function ($mail) use ($user, $subject) {
            $mail->to($user->email)->subject($subject);
            \Pterodactyl\Services\Nodexa\CustomerMail::tag($mail, 'services');
        });

        return redirect()->to(self::page('resend'))->with('success', 'Server assignment email resent to ' . $user->email . '.');
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'test_email' => 'required|email',
            'subject' => 'required|string|max:191',
            'message' => 'required|string|max:20000',
        ]);

        $admin = $request->user();
        $name = trim(($admin->name_first ?? '') . ' ' . ($admin->name_last ?? '')) ?: ($admin->username ?? 'Nodexa Admin');
        $body = strtr($data['message'], [
            '{{name}}' => $name,
            '{{username}}' => $admin->username ?? 'admin',
            '{{email}}' => $data['test_email'],
            '{{app_name}}' => config('app.name', 'Nodexa'),
        ]);

        Mail::send('emails.nodexa-message', ['recipient' => $name, 'body' => $body], function ($mail) use ($data) {
            $mail->to($data['test_email'])->subject('[TEST] ' . $data['subject']);
        });

        return redirect()->to(self::page('send'))->with('success', 'Test email sent to ' . $data['test_email'] . '.');
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'audience' => 'required|in:single,admins,all',
            'user_id' => 'nullable|required_if:audience,single|integer|exists:users,id',
            'subject' => 'required|string|max:191',
            'message' => 'required|string|max:20000',
        ]);

        $query = User::query();
        if ($data['audience'] === 'single') $query->whereKey($data['user_id']);
        if ($data['audience'] === 'admins') $query->where('root_admin', true);

        $sent = 0;
        foreach ($query->cursor() as $user) {
            $name = trim(($user->name_first ?? '') . ' ' . ($user->name_last ?? '')) ?: $user->username;
            $body = strtr($data['message'], [
                '{{name}}' => $name,
                '{{username}}' => $user->username,
                '{{email}}' => $user->email,
                '{{app_name}}' => config('app.name', 'Nodexa'),
            ]);

            Mail::send('emails.nodexa-message', ['recipient' => $name, 'body' => $body], function ($mail) use ($user, $data) {
                $mail->to($user->email)->subject($data['subject']);
                \Pterodactyl\Services\Nodexa\CustomerMail::tag($mail, 'general');
            });
            $sent++;
        }

        return redirect()->to(self::page('send'))->with('success', "Mail sent to {$sent} recipient(s).");
    }
}
