<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Crypt;

/**
 * Sends a mail from the email history again, exactly as it was sent. Mails
 * whose content was never stored (password reset links and the like) can't
 * be resent; send a new one from where it came from instead.
 */
class MailResendService
{
    /** The customer a resend belongs to, read by the email history while it is sent. */
    public static ?int $forUser = null;

    public function __construct(private NodexaEventService $events)
    {
    }

    public static function canResend(object $log): bool
    {
        return !$log->redacted && !empty($log->body_encrypted);
    }

    public function resend(int $logId, string $to, ?int $adminId): void
    {
        $log = DB::table('nodexa_email_logs')->where('id', $logId)->first();
        if (!$log) {
            throw new RuntimeException('Mailen findes ikke.');
        }
        if (!self::canResend($log)) {
            throw new RuntimeException('Indholdet af denne mail er ikke gemt, fordi den indeholdt et link til at logge ind eller nulstille adgangskoden. Send en ny i stedet.');
        }
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Skriv en gyldig e-mailadresse.');
        }
        try {
            $body = Crypt::decryptString($log->body_encrypted);
        } catch (\Throwable) {
            throw new RuntimeException('Mailens indhold kunne ikke læses.');
        }
        $isHtml = (bool) preg_match('/<(html|body|div|p|table)\b/i', $body);
        $send = function ($mail) use ($to, $log) {
            $mail->to($to)->subject((string) $log->subject);
            CustomerMail::tag($mail, (string) $log->category);
        };
        self::$forUser = $log->user_id ? (int) $log->user_id : null;
        try {
            $isHtml ? Mail::html($body, $send) : Mail::raw($body, $send);
        } finally {
            self::$forUser = null;
        }

        $this->events->audit($adminId, 'mail', 'mail.resent', 'Mail "' . mb_substr((string) $log->subject, 0, 120) . '" sendt igen til ' . $to, 'email_log', (int) $log->id, ['user_id' => $log->user_id]);
    }
}
