<?php

namespace Pterodactyl\Notifications;

use Pterodactyl\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;

class AccountCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $user, public ?string $token = null)
    {
    }

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail()
    {
        $name = trim(($this->user->name_first ?? '') . ' ' . ($this->user->name_last ?? '')) ?: $this->user->username;

        $link = !is_null($this->token)
            ? "Aktivér din konto og opret din adgangskode her:\n" . url('/auth/password/reset/' . $this->token . '?email=' . urlencode($this->user->email))
            : "Gå til kundeområdet:\n" . url('/client');
        $texts = \Pterodactyl\Services\Nodexa\EmailTemplates::render('welcome', [
            'navn' => $name, 'brugernavn' => $this->user->username, 'email' => $this->user->email, 'link_tekst' => $link,
        ], (int) $this->user->id);
        $body = $texts['body'];

        return (new \Illuminate\Notifications\Messages\MailMessage())
            ->subject($texts['subject'])
            // Contains a sign-in link: never copied to contacts and hidden in the email history.
            ->withSymfonyMessage(fn ($message) => \Pterodactyl\Services\Nodexa\CustomerMail::tag($message, 'security', true))
            ->view('emails.nodexa-message', [
                'recipient' => $name,
                'body' => $body,
            ]);
    }
}
