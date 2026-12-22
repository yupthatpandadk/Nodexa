<?php

namespace Pterodactyl\Http\Controllers\Admin;

use RuntimeException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\MailResendService;
use Pterodactyl\Http\Controllers\ClientExtrasController;

/** Admin → Mail → Sendte mails: every customer mail, with resend. */
class MailLogController extends Controller
{
    public function __construct(private AlertsMessageBag $alert, private MailResendService $resender)
    {
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');

        return view('admin.mail.sent', [
            'emails' => DB::table('nodexa_email_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('l.recipient', 'like', '%' . $q . '%')->orWhere('l.subject', 'like', '%' . $q . '%')->orWhere('u.username', 'like', '%' . $q . '%')))
                ->when(array_key_exists($category, ClientExtrasController::EMAIL_CATEGORIES), fn ($x) => $x->where('l.category', $category))
                ->orderByDesc('l.sent_at')->orderByDesc('l.id')
                ->paginate(40, ['l.id', 'l.user_id', 'l.recipient', 'l.cc', 'l.subject', 'l.category', 'l.redacted', 'l.sent_at', 'u.username'])
                ->withQueryString(),
            'email' => null,
            'q' => $q,
            'category' => $category,
        ]);
    }

    public function show(int $email): View
    {
        $row = DB::table('nodexa_email_logs')->where('id', $email)->first();
        abort_unless($row, 404);

        return view('admin.mail.sent', [
            'emails' => null, 'email' => $row, 'q' => '', 'category' => '',
            'customer' => $row->user_id ? DB::table('users')->where('id', $row->user_id)->first(['id', 'email', 'username']) : null,
        ]);
    }

    public function body(int $email): Response
    {
        $row = DB::table('nodexa_email_logs')->where('id', $email)->first();
        abort_unless($row, 404);

        return ClientExtrasController::emailBodyResponse($row);
    }

    public function resend(Request $request, int $email): RedirectResponse
    {
        $data = $request->validate(['to' => 'required|email:rfc|max:191', 'back' => 'nullable|string|max:300']);
        try {
            $this->resender->resend($email, $data['to'], (int) $request->user()->id);
            $this->alert->success('Mailen er sendt igen til ' . $data['to'] . '.')->flash();
        } catch (RuntimeException $e) {
            $this->alert->danger($e->getMessage())->flash();
        } catch (\Throwable $e) {
            report($e);
            $this->alert->danger('Mailen kunne ikke sendes. Tjek SMTP under Mail Center.')->flash();
        }
        $back = (string) ($data['back'] ?? '');

        return str_starts_with($back, '/admin/') ? redirect()->to($back) : redirect()->route('admin.mail.sent.show', $email);
    }
}
