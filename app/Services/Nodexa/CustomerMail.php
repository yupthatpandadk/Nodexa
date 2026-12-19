<?php

namespace Pterodactyl\Services\Nodexa;

use Symfony\Component\Mime\Email;

/**
 * Categories for customer emails. They decide which account contacts get a
 * copy and whether the email history may show the content.
 *
 *  - billing:  invoices, receipts, quotes
 *  - support:  ticket replies
 *  - services: delivery and status of servers and VPS
 *  - security: password resets, sign-in links (never copied, content hidden)
 *  - general:  everything else (not copied)
 *
 * Senders set the category with self::tag(). Mails without a tag are
 * classified by their subject, defaulting to "general".
 */
final class CustomerMail
{
    public const HEADER = 'X-Nodexa-Mail-Category';
    public const SENSITIVE = 'X-Nodexa-Sensitive';
    public const CATEGORIES = ['billing', 'support', 'services', 'security', 'general'];

    /**
     * Tag a message. Use $sensitive for mails with passwords or keys: they
     * are only sent to the account owner and hidden in the email history.
     */
    public static function tag(mixed $message, string $category, bool $sensitive = false): void
    {
        $email = $message instanceof Email ? $message : (method_exists($message, 'getSymfonyMessage') ? $message->getSymfonyMessage() : null);
        if (!$email instanceof Email) {
            return;
        }
        $headers = $email->getHeaders();
        $headers->remove(self::HEADER);
        $headers->addTextHeader(self::HEADER, in_array($category, self::CATEGORIES, true) ? $category : 'general');
        if ($sensitive) {
            $headers->remove(self::SENSITIVE);
            $headers->addTextHeader(self::SENSITIVE, '1');
        }
    }

    public static function category(Email $email): string
    {
        $tagged = $email->getHeaders()->get(self::HEADER)?->getBodyAsString();
        if ($tagged && in_array($tagged, self::CATEGORIES, true)) {
            return $tagged;
        }

        $subject = mb_strtolower((string) $email->getSubject());

        return match (true) {
            (bool) preg_match('/password|adgangskode|nulstil|reset|verif|bekræft|login|log ind|2fa|two-factor|account created|konto er oprettet/u', $subject) => 'security',
            (bool) preg_match('/faktura|invoice|kvittering|receipt|betaling|payment|tilbud|quote/u', $subject) => 'billing',
            (bool) preg_match('/ticket|support/u', $subject) => 'support',
            (bool) preg_match('/server|vps|eup|ready|klar|suspend/u', $subject) => 'services',
            default => 'general',
        };
    }

    public static function sensitive(Email $email): bool
    {
        return $email->getHeaders()->has(self::SENSITIVE) || self::category($email) === 'security';
    }
}
