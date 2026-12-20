<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Pterodactyl\Contracts\Repository\SettingsRepositoryInterface;

final class VpsDeliveryMailService
{
    private const ENABLED = 'nodexa:vps_delivery_mail';
    private const CREDENTIALS = 'nodexa:vps_delivery_credentials';

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function preferences(): array
    {
        return [
            'enabled' => filter_var($this->settings->get(self::ENABLED, '1'), FILTER_VALIDATE_BOOLEAN),
            'credentials' => filter_var($this->settings->get(self::CREDENTIALS, '0'), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    public function savePreferences(bool $enabled, bool $credentials): void
    {
        $this->settings->set(self::ENABLED, $enabled ? '1' : '0');
        $this->settings->set(self::CREDENTIALS, $credentials ? '1' : '0');
    }

    /**
     * Send only to the stored owner of a successfully provisioned VPS.
     * Never queue, persist, audit or report the password or mail body.
     * Mail failures cannot change provisioning or payment status.
     */
    public function send(int $serviceId, int $userId, FlaxResellerService $flax, bool $manual = false): bool
    {
        try {
            $preferences = $this->preferences();
            if (!$manual && (!$preferences['enabled'] || !EmailTemplates::enabled('vps_ready'))) {
                return false;
            }

            // Avoid log/array/failover transports, which could store secrets.
            if (config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp') {
                Log::warning('VPS delivery mail skipped: SMTP is not the active mailer', ['service_id' => $serviceId]);
                return false;
            }

            $service = DB::table('nodexa_flax_services')->where('id', $serviceId)
                ->where('user_id', $userId)->where('status', 'active')->first();
            if (!$service || !$service->upstream_server_id || !$service->provisioned_at) {
                return false;
            }

            $owner = DB::table('users')->where('id', $userId)->first(['email', 'name_first', 'name_last', 'username']);
            if (!$owner || !filter_var($owner->email, FILTER_VALIDATE_EMAIL)) {
                return false;
            }

            $os = (string) DB::table('nodexa_flax_os_templates')
                ->where('upstream_id', $service->os_template_id)->value('label');
            $info = json_decode((string) $service->server_info, true);
            $info = is_array($info) ? $info : [];
            foreach (['operatingSystem.label', 'operatingSystem.name', 'os.label', 'os.name', 'template.label', 'template.name', 'operatingSystem', 'os'] as $key) {
                $value = data_get($info, $key);
                if (is_string($value) && preg_match('/windows|ubuntu|debian|fedora|almalinux|alma linux|rocky|centos|arch|kali|suse|linux/i', $value)) {
                    $os = $value;
                    break;
                }
            }

            $osUser = null;
            if (stripos($os, 'windows') !== false) {
                $osUser = 'Administrator';
            } elseif (preg_match('/ubuntu|debian|fedora|almalinux|alma linux|rocky|centos|arch|kali|suse|linux/i', $os)) {
                $osUser = 'root';
            }

            $password = null;
            if ($preferences['credentials'] && $osUser !== null && !config('app.debug')
                && empty($service->credential_reset_pending_at)) {
                $lock = \Illuminate\Support\Facades\Cache::lock('nodexa:vps:password-reset:lock:' . $serviceId, 180);
                try {
                    if ($lock->get()) {
                        try {
                            $pending = DB::table('nodexa_flax_services')->where('id', $serviceId)
                                ->where('user_id', $userId)->value('credential_reset_pending_at');
                            if (!$pending) {
                                $password = $flax->getStoredOsPassword($serviceId, $userId);
                            }
                        } finally {
                            $lock->release();
                        }
                    }
                } catch (\Throwable) {
                    // A newly created VPS may not have a saved credential yet.
                    // Do not reset or guess it, and do not report provider responses.
                    $password = null;
                }
            }

            $name = trim($owner->name_first . ' ' . $owner->name_last) ?: $owner->username;
            $brand = (string) config('app.name', 'Nodexa');
            $panel = rtrim((string) config('app.url'), '/') . '/client/vps/' . $serviceId;
            $logo = app(LogoService::class)->url();
            $logoUrl = $logo ? rtrim((string) config('app.url'), '/') . $logo : null;
            $texts = EmailTemplates::render('vps_ready', [
                'vps_id' => (string) $serviceId, 'hostname' => (string) $service->hostname, 'os' => $os ?: 'Se kontrolpanelet', 'link' => $panel,
            ], $userId);
            $subject = $texts['subject'];
            Mail::mailer('smtp')->send('emails.nodexa-vps-ready', [
                'texts' => $texts,
                'name' => $name,
                'brand' => $brand,
                'serviceId' => $serviceId,
                'hostname' => $service->hostname,
                'os' => $os ?: 'Se kontrolpanelet',
                'osUser' => $osUser,
                'password' => $password,
                'panel' => $panel,
                'logoUrl' => $logoUrl,
            ], function ($message) use ($owner, $subject) {
                $message->to($owner->email)->subject($subject);
                CustomerMail::tag($message, 'services', true);
            });

            Log::info('VPS delivery mail submitted to SMTP', ['service_id' => $serviceId]);
            return true;
        } catch (\Throwable) {
            // Exception messages/arguments from SMTP or rendering may contain
            // message content. Record only a fixed, secret-free diagnostic.
            try {
                Log::warning('VPS delivery mail failed', ['service_id' => $serviceId]);
            } catch (\Throwable) {
            }
            return false;
        }
    }

    /**
     * Notify the recorded owner of a provider-accepted password reset.
     * This security notification never contains the actual password and is
     * independent of the optional VPS delivery email preferences.
     */
    public function notifyPasswordReset(int $serviceId, int $userId, string $osUser, bool $queued): void
    {
        try {
            if (config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp') {
                Log::warning('VPS reset notification skipped: SMTP unavailable', ['service_id' => $serviceId]);
                return;
            }

            $service = DB::table('nodexa_flax_services')->where('id', $serviceId)
                ->where('user_id', $userId)->where('status', 'active')->first(['hostname', 'upstream_server_id']);
            $owner = DB::table('users')->where('id', $userId)->first(['email', 'name_first', 'name_last', 'username']);
            if (!$service || !$service->upstream_server_id || !$owner || !filter_var($owner->email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $name = trim($owner->name_first . ' ' . $owner->name_last) ?: $owner->username;
            $panel = rtrim((string) config('app.url'), '/') . '/client/vps/' . $serviceId;
            $state = $queued
                ? 'Nulstillingen er startet hos vores VPS-udbyder og kan stadig være under behandling. Den nye adgangskode virker først, når nulstillingen er gennemført.'
                : 'VPS-adgangskoden er blevet nulstillet. Den nye adgangskode er registreret i VPS-systemet.';
            $subject = ($queued ? 'Password-reset startet' : 'Password-reset gennemført') . ' – VPS #' . $serviceId;
            $body = "Hej {$name},\n\n{$state}\n\nVPS-ID: #{$serviceId}\nHostname: {$service->hostname}\nUsername: {$osUser}\nTidspunkt: " . now()->format('Y-m-d H:i T')
                . "\n\nHent din adgangskode i dit VPS-kontrolpanel: {$panel}\n\nHvis du ikke selv har anmodet om nulstillingen, så kontakt Nodexa Support straks.\n\nMed venlig hilsen\n" . config('app.name', 'Nodexa');

            Mail::mailer('smtp')->send('emails.nodexa-message', ['recipient' => $name, 'body' => $body], function ($message) use ($owner, $subject) {
                $message->to($owner->email)->subject($subject);
                CustomerMail::tag($message, 'services', true);
            });
        } catch (\Throwable) {
            // Do not change the reset result or log SMTP exception contents.
            try {
                Log::warning('VPS reset notification failed', ['service_id' => $serviceId]);
            } catch (\Throwable) {
            }
        }
    }
}

