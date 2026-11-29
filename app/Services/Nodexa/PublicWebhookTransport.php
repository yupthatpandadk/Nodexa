<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PublicWebhookTransport
{
    /**
     * Only public HTTPS hosts on port 443. Resolve on every delivery and pin
     * the vetted IPv4 address to the actual TLS connection. Fail closed when
     * cURL/DNS are unavailable. Never follow redirects or use a proxy.
     */
    public function resolve(string $url): array
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, chr(92)) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new RuntimeException('Invalid webhook URL.');
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || ($parts['port'] ?? 443) !== 443
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,62}$/D', $host)) {
            throw new RuntimeException('Webhook destination must be a public HTTPS hostname.');
        }
        $addresses = gethostbynamel($host) ?: [];
        if (!$addresses) {
            throw new RuntimeException('Webhook DNS resolution failed.');
        }
        foreach ($addresses as $ip) {
            if (!self::isPublicIpv4($ip)) {
                throw new RuntimeException('Webhook destination is not public.');
            }
        }
        return [$host, $addresses[0]];
    }

    public static function isPublicIpv4(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (defined('FILTER_FLAG_GLOBAL_RANGE')) {
            return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false
                && (int) explode('.', $ip)[0] < 224;
        }
        // Conservative fallback for older PHP builds.
        [$a, $b, $c] = array_map('intval', explode('.', $ip));
        return $a > 0 && $a < 224 && $a !== 127
            && !($a === 100 && $b >= 64 && $b <= 127)
            && !($a === 169 && $b === 254)
            && !($a === 192 && (($b === 0 && in_array($c, [0, 2], true)) || ($b === 88 && $c === 99)))
            && !($a === 198 && (in_array($b, [18, 19], true) || ($b === 51 && $c === 100)))
            && !($a === 203 && $b === 0 && $c === 113);
    }

    public function client(string $url): PendingRequest
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('Safe webhook transport requires cURL.');
        }
        [$host, $ip] = $this->resolve($url);

        return Http::timeout(5)->connectTimeout(3)->withOptions([
            'allow_redirects' => false,
            'proxy' => '',
            'verify' => true,
            'curl' => [
                CURLOPT_RESOLVE => [$host . ':443:' . $ip],
                CURLOPT_PROXY => '',
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            ],
        ]);
    }
}
