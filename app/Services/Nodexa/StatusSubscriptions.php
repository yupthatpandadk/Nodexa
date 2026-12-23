<?php

namespace Pterodactyl\Services\Nodexa;

use RuntimeException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;

/**
 * Status page subscriptions: e-mail (double opt-in) and Discord webhooks.
 *
 * Every published incident and every update to it is sent to all confirmed
 * subscribers. Each message has a link to unsubscribe.
 */
final class StatusSubscriptions
{
    public const LABELS = ['investigating' => 'Undersøges', 'identified' => 'Årsag fundet', 'monitoring' => 'Overvåges', 'resolved' => 'Løst'];
    private const WEBHOOK = '#^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/webhooks/\d{5,25}/[A-Za-z0-9_\-]{20,120}$#';

    public static function validWebhook(string $url): bool
    {
        return (bool) preg_match(self::WEBHOOK, trim($url));
    }

    /**
     * Subscribe an e-mail. Sends a confirmation mail; nothing else is sent before
     * it is confirmed. Subscribing again resends the confirmation.
     */
    public function subscribeEmail(string $email): void
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ugyldig e-mail.');
        }
        $row = DB::table('nodexa_status_subscribers')->where('type', 'email')->where('email', $email)->first();
        if ($row && $row->confirmed_at) {
            return;
        }
        if (!$row) {
            $id = DB::table('nodexa_status_subscribers')->insertGetId(['type' => 'email', 'email' => $email, 'token' => Str::random(48), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('nodexa_status_subscribers')->where('id', $id)->first();
        }
        EmailTemplates::sendTo('status_confirm', $email, [
            'link' => route('store.status.confirm', $row->token),
            'statusside' => route('store.status'),
        ], 'general');
    }

    /** Subscribe a Discord channel through a webhook. A welcome message tests it. */
    public function subscribeDiscord(string $url): void
    {
        $url = trim($url);
        if (!self::validWebhook($url)) {
            throw new RuntimeException('Det ligner ikke en Discord-webhook. Den starter med https://discord.com/api/webhooks/');
        }
        $hash = hash('sha256', $url);
        if (DB::table('nodexa_status_subscribers')->where('webhook_hash', $hash)->exists()) {
            return;
        }
        $token = Str::random(48);
        $brand = InvoiceSettings::get('company');
        if (!$this->postDiscord($url, [
            'title' => 'Driftsstatus for ' . $brand,
            'description' => "Denne kanal får nu besked, når der er driftsforstyrrelser.\n[Se status](" . route('store.status') . ') · [Afmeld](' . route('store.status.unsubscribe', $token) . ')',
            'color' => 0x22C55E,
        ])) {
            throw new RuntimeException('Kunne ikke sende til webhooken. Tjek, at den findes og er kopieret korrekt.');
        }
        DB::table('nodexa_status_subscribers')->insert([
            'type' => 'discord', 'webhook' => Crypt::encryptString($url), 'webhook_hash' => $hash, 'token' => $token,
            'confirmed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function confirm(string $token): bool
    {
        return DB::table('nodexa_status_subscribers')->where('token', $token)->whereNull('confirmed_at')->update(['confirmed_at' => now(), 'updated_at' => now()]) > 0
            || DB::table('nodexa_status_subscribers')->where('token', $token)->exists();
    }

    public function unsubscribe(string $token): bool
    {
        return DB::table('nodexa_status_subscribers')->where('token', $token)->delete() > 0;
    }

    /**
     * Send an incident update to every confirmed subscriber.
     *
     * @return int how many subscribers were notified
     */
    public function notify(int $incidentId, string $status, string $message): int
    {
        $incident = DB::table('nodexa_incidents')->where('id', $incidentId)->first();
        if (!$incident || !$incident->published) {
            return 0;
        }
        $label = self::LABELS[$status] ?? $status;
        $link = route('store.status') . '#incident-' . $incidentId;
        $sent = 0;

        DB::table('nodexa_status_subscribers')->whereNotNull('confirmed_at')->orderBy('id')->chunkById(200, function ($rows) use ($incident, $status, $label, $message, $link, &$sent) {
            foreach ($rows as $row) {
                $unsubscribe = route('store.status.unsubscribe', $row->token);
                if ($row->type === 'email') {
                    $ok = EmailTemplates::sendTo('status_update', $row->email, [
                        'hændelse' => $incident->title, 'status' => $label, 'besked' => $message, 'link' => $link, 'afmeld' => $unsubscribe,
                    ], 'services');
                } else {
                    try {
                        $url = Crypt::decryptString((string) $row->webhook);
                    } catch (\Throwable) {
                        continue;
                    }
                    $ok = $this->postDiscord($url, [
                        'title' => $incident->title,
                        'url' => $link,
                        'description' => '**' . $label . "**\n" . mb_substr($message, 0, 3500) . "\n\n[Se status](" . $link . ') · [Afmeld](' . $unsubscribe . ')',
                        'color' => match (true) {
                            $status === 'resolved' => 0x22C55E,
                            $incident->severity === 'maintenance' => 0x3B82F6,
                            in_array($incident->severity, ['major', 'critical'], true) => 0xEF4444,
                            default => 0xF97316,
                        },
                    ]);
                }
                if ($ok) {
                    $sent++;
                    DB::table('nodexa_status_subscribers')->where('id', $row->id)->update(['last_sent_at' => now(), 'failures' => 0]);
                } else {
                    // A Discord webhook that keeps failing has been deleted; stop after 5 tries.
                    $failures = (int) $row->failures + 1;
                    $row->type === 'discord' && $failures >= 5
                        ? DB::table('nodexa_status_subscribers')->where('id', $row->id)->delete()
                        : DB::table('nodexa_status_subscribers')->where('id', $row->id)->update(['failures' => $failures]);
                }
            }
        });

        return $sent;
    }

    /** Queue the notification so the admin page and the monitor don't wait for it. */
    public static function dispatch(int $incidentId, string $status, string $message): void
    {
        try {
            dispatch(function () use ($incidentId, $status, $message) {
                app(self::class)->notify($incidentId, $status, $message);
            })->afterResponse();
        } catch (\Throwable $e) {
            Log::warning('Status notification failed', ['incident_id' => $incidentId, 'exception' => get_class($e)]);
        }
    }

    private function postDiscord(string $url, array $embed): bool
    {
        try {
            $brand = InvoiceSettings::get('company');
            $embed['footer'] = ['text' => $brand . ' driftsstatus'];
            $embed['timestamp'] = now()->toIso8601String();

            return Http::timeout(8)->acceptJson()->post($url, ['username' => mb_substr($brand . ' Status', 0, 80), 'embeds' => [$embed], 'allowed_mentions' => ['parse' => []]])->successful();
        } catch (\Throwable) {
            return false;
        }
    }
}
