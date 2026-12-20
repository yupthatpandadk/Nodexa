<?php

namespace Pterodactyl\Services\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Pterodactyl\Models\SupportSetting;
use Pterodactyl\Models\SupportTicket;

class TicketNotificationService
{
    /** Sends a ticket mail from its editable template (Admin → Mail → Mailskabeloner). */
    private function templateMail(SupportTicket $ticket, string $template, array $vars = []): void
    {
        if (!\Pterodactyl\Services\Nodexa\EmailTemplates::enabled($template)) {
            return;
        }
        $texts = \Pterodactyl\Services\Nodexa\EmailTemplates::render($template, $vars + [
            'ticketnummer' => (string) $ticket->ticket_number, 'emne' => (string) $ticket->subject,
        ], $ticket->user_id ? (int) $ticket->user_id : null);
        $subject = $texts['subject'];
        // The ticket number keeps replies threaded and lets the importer find the ticket.
        if (!str_contains($subject, (string) $ticket->ticket_number)) {
            $subject = '[' . $ticket->ticket_number . '] ' . $subject;
        }
        $this->mail($ticket, $subject, (string) $texts['body']);
    }

    private function mail(SupportTicket $ticket, string $subject, string $body): void
    {
        $ticket->loadMissing('user');
        $user = $ticket->user;
        if (!$user || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $address = (string) config('support.mail.address');
        $replyTo = null;
        if (config('support.mail.enabled') && filter_var($address, FILTER_VALIDATE_EMAIL)) {
            // Existing tickets receive a token lazily on their first outgoing mail after upgrade.
            if (!$ticket->reply_token) {
                SupportTicket::whereKey($ticket->id)->whereNull('reply_token')->update(['reply_token' => Str::random(40)]);
                $ticket->refresh();
            }
            [$local, $domain] = explode('@', $address, 2);
            $replyTo = $local . '+' . $ticket->reply_token . '@' . $domain;
        }
        $url = route('store.client.tickets.show', $ticket);
        $body = ($replyTo ? "--- Skriv dit svar over denne linje ---\n\n" : '') . "Hej " . ($user->name_first ?: ($user->name ?: $user->username)) . ",\n\n" . $body
            . "\n\n" . $url . "\n\n" . ($replyTo ? 'Du kan svare direkte på denne mail.' : 'Log ind i kundeområdet for at svare.');
        try {
            Mail::send('emails.nodexa-message', ['recipient' => $user->name ?: $user->username, 'body' => $body], function ($mail) use ($user, $subject, $replyTo) {
                $mail->to($user->email)->subject($subject);
                \Pterodactyl\Services\Nodexa\CustomerMail::tag($mail, 'support');
                if ($replyTo) {
                    $mail->replyTo($replyTo, \Pterodactyl\Services\Nodexa\InvoiceSettings::get('company') . ' Support');
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Ticket email failed', ['ticket_id' => $ticket->id, 'exception' => get_class($e)]);
        }
    }

    private function discord(string $title, string $description, int $color = 3447003): void
    {
        $url = SupportSetting::value('discord_webhook');
        if (!$url || !preg_match('~^https://(?:(?:canary|ptb)\.)?discord(?:app)?\.com/api/webhooks/[0-9]+/[^/?#]+$~', $url)) {
            return;
        }
        try {
            Http::timeout(5)->withOptions(['allow_redirects' => false])->post($url, ['username' => 'Nodexa Support', 'allowed_mentions' => ['parse' => []], 'embeds' => [['title' => mb_substr($title, 0, 256), 'description' => mb_substr($description, 0, 4096), 'color' => $color, 'timestamp' => now()->toIso8601String()]]])->throw();
        } catch (\Throwable $e) {
            Log::warning('Ticket Discord webhook failed', ['exception' => get_class($e)]);
        }
    }

    public function created(SupportTicket $ticket): void
    {
        $this->templateMail($ticket, 'ticket_created');
        $this->discord('New ticket · ' . $ticket->ticket_number, $ticket->subject . "\nDepartment: " . $ticket->department . "\n" . route('admin.tickets.show', $ticket), 15105570);
        \Pterodactyl\Services\Nodexa\Discord\DiscordNotifier::ticket($ticket, 'created');
    }

    public function customerReply(SupportTicket $ticket): void
    {
        $this->discord('Customer reply · ' . $ticket->ticket_number, $ticket->subject . "\n" . route('admin.tickets.show', $ticket), 15844367);
        \Pterodactyl\Services\Nodexa\Discord\DiscordNotifier::ticket($ticket, 'reply');
    }

    public function staffReply(SupportTicket $ticket): void
    {
        $message = $ticket->messages()->where('staff', true)->where('internal', false)->latest('id')->value('message');
        $this->templateMail($ticket, 'ticket_reply', ['besked' => (string) $message]);
    }

    public function closed(SupportTicket $ticket): void
    {
        $this->templateMail($ticket, 'ticket_closed');
    }

    public function escalated(SupportTicket $ticket): void
    {
        $this->discord('Overdue ticket · ' . $ticket->ticket_number, $ticket->subject . "\nPriority: " . $ticket->priority . "\n" . route('admin.tickets.show', $ticket), 15158332);
        \Pterodactyl\Services\Nodexa\Discord\DiscordNotifier::ticket($ticket, 'escalated');
    }
}
