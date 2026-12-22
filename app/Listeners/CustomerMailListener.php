<?php

namespace Pterodactyl\Listeners;

use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Pterodactyl\Services\Nodexa\CustomerMail;

/**
 * Adds account contacts as CC on customer emails, and keeps the email
 * history customers see in the Client Area. Neither may ever stop a mail.
 */
class CustomerMailListener
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(MessageSending::class, [self::class, 'sending']);
        $events->listen(MessageSent::class, [self::class, 'sent']);
    }

    public function sending(MessageSending $event): void
    {
        try {
            $email = $event->message;
            if (!$email instanceof Email || CustomerMail::sensitive($email)) {
                return;
            }
            $column = match (CustomerMail::category($email)) {
                'billing' => 'notify_billing',
                'support' => 'notify_support',
                'services' => 'notify_services',
                default => null,
            };
            $to = $email->getTo();
            if (!$column || count($to) !== 1) {
                return;
            }
            $userId = DB::table('users')->where('email', $to[0]->getAddress())->value('id');
            if (!$userId) {
                return;
            }
            $existing = array_map(fn (Address $a) => mb_strtolower($a->getAddress()), array_merge($to, $email->getCc(), $email->getBcc()));
            $contacts = DB::table('nodexa_account_contacts')->where('user_id', $userId)->where($column, true)->limit(10)->get(['name', 'email']);
            foreach ($contacts as $contact) {
                if (filter_var($contact->email, FILTER_VALIDATE_EMAIL) && !in_array(mb_strtolower($contact->email), $existing, true)) {
                    $email->addCc(new Address($contact->email, (string) $contact->name));
                    $existing[] = mb_strtolower($contact->email);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Could not add account contacts to email', ['exception' => get_class($e)]);
        }
    }

    public function sent(MessageSent $event): void
    {
        try {
            $email = $event->message;
            if (!$email instanceof Email) {
                return;
            }
            $category = CustomerMail::category($email);
            $redacted = CustomerMail::sensitive($email);
            $body = $redacted ? null : ($email->getHtmlBody() ?? $email->getTextBody());
            $body = is_resource($body) ? stream_get_contents($body) : $body;
            $cc = implode(', ', array_map(fn (Address $a) => $a->getAddress(), $email->getCc()));

            // A resent mail keeps its customer even when it goes to another address.
            $forced = \Pterodactyl\Services\Nodexa\MailResendService::$forUser;
            foreach ($email->getTo() as $address) {
                $userId = $forced ?? DB::table('users')->where('email', $address->getAddress())->value('id');
                DB::table('nodexa_email_logs')->insert([
                    'user_id' => $userId,
                    'recipient' => mb_substr($address->getAddress(), 0, 255),
                    'cc' => $cc !== '' ? mb_substr($cc, 0, 1000) : null,
                    'subject' => mb_substr((string) $email->getSubject(), 0, 255),
                    'category' => $category,
                    'redacted' => $redacted,
                    'body_encrypted' => $body ? Crypt::encryptString((string) $body) : null,
                    'sent_at' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not log sent email', ['exception' => get_class($e)]);
        }
    }
}
