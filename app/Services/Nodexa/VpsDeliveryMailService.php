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
    public function send(int $serviceId, int $userId, FlaxResellerService $flax): void
    {
        try {
            $preferences = $this->preferences();
            if (!$preferences['enabled']) {
                return;
            }

            // Avoid log/array/failover transports, which could store secrets.
            if (config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp') {
                Log::warning('VPS delivery mail skipped: SMTP is not the active mailer', ['service_id' => $serviceId]);
                return;
            }

            $service = DB::table('nodexa_flax_services')->where('id', $serviceId)
                ->where('user_id', $userId)->where('status', 'active')->first();
            if (!$service || !$service->upstream_server_id || !$service->provisioned_at) {
                return;
            }

            $owner = DB::table('users')->where('id', $userId)->first(['email', 'name_first', 'name_last', 'username']);
            if (!$owner || !filter_var($owner->email, FILTER_VALIDATE_EMAIL)) {
                return;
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
            if ($preferences['credentials'] && $osUser !== null && !config('app.debug')) {
                try {
                    $password = $flax->getStoredOsPassword($serviceId, $userId);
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
            $subject = 'Din VPS #' . $serviceId . ' er klar';
            Mail::mailer('smtp')->send('emails.nodexa-vps-ready', [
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
            });

            Log::info('VPS delivery mail submitted to SMTP', ['service_id' => $serviceId]);
        } catch (\Throwable) {
            // Exception messages/arguments from SMTP or rendering may contain
            // message content. Record only a fixed, secret-free diagnostic.
            try {
                Log::warning('VPS delivery mail failed', ['service_id' => $serviceId]);
            } catch (\Throwable) {
            }
        }
    }
}
