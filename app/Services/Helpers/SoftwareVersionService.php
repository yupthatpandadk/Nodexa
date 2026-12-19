<?php

namespace Pterodactyl\Services\Helpers;

use GuzzleHttp\Client;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Pterodactyl\Exceptions\Service\Helper\CdnVersionFetchingException;

class SoftwareVersionService
{
    public const VERSION_CACHE_KEY = 'nodexa:release_manifest';

    private static array $result;

    /**
     * SoftwareVersionService constructor.
     */
    public function __construct(
        protected CacheRepository $cache,
        protected Client $client,
    ) {
        self::$result = $this->cacheVersionData();
    }

    /**
     * Latest Nodexa panel version from the Nodexa release manifest.
     */
    public function getPanel(): string
    {
        return Arr::get(self::$result, 'panel') ?? 'error';
    }

    /**
     * Latest Nodexa Engine version. Null until Nodexa Engine has a release.
     */
    public function getDaemon(): string
    {
        return Arr::get(self::$result, 'engine') ?? 'error';
    }

    /**
     * Where admins get help with Nodexa.
     */
    public function getDiscord(): string
    {
        return Arr::get(self::$result, 'support') ?? config('nodexa.links.support', 'https://github.com/yupthatpandadk/Nodexa/issues');
    }

    /**
     * Project page (replaces the upstream donations link).
     */
    public function getDonations(): string
    {
        return config('nodexa.links.project', 'https://github.com/yupthatpandadk/Nodexa');
    }

    /**
     * Determine if the current version of the panel is the latest.
     */
    public function isLatestPanel(): bool
    {
        if (config('app.version') === 'canary') {
            return true;
        }

        return version_compare(config('app.version'), $this->getPanel()) >= 0;
    }

    /**
     * Determine if a passed daemon version string is the latest.
     */
    public function isLatestDaemon(string $version): bool
    {
        if ($version === 'develop' || $version === 'nodexa-develop') {
            return true;
        }

        // Nodes still running upstream Wings are compatible; only compare once
        // the node runs Nodexa Engine and the manifest names an Engine release.
        $engine = Arr::get(self::$result, 'engine');
        if (!is_string($engine) || !str_starts_with($version, 'nodexa-')) {
            return true;
        }

        return version_compare(substr($version, 7), $engine) >= 0;
    }

    /**
     * Keeps the versioning cache up-to-date with the latest results from the CDN.
     */
    protected function cacheVersionData(): array
    {
        return $this->cache->remember(self::VERSION_CACHE_KEY, CarbonImmutable::now()->addMinutes(config('nodexa.release.cache_minutes', 60)), function () {
            try {
                $response = $this->client->request('GET', config('nodexa.release.manifest', config('pterodactyl.cdn.url')), [
                    'timeout' => 5,
                    'headers' => ['User-Agent' => 'Nodexa/' . config('app.version')],
                ]);

                if ($response->getStatusCode() === 200) {
                    return json_decode($response->getBody(), true);
                }

                throw new CdnVersionFetchingException();
            } catch (\Exception) {
                return [];
            }
        });
    }
}
