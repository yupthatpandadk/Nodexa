<?php

namespace Pterodactyl\Http\Requests\Api\Client\Servers\Files;

use Pterodactyl\Models\Permission;
use Pterodactyl\Contracts\Http\ClientPermissionsRequest;
use Pterodactyl\Http\Requests\Api\Client\ClientApiRequest;

/**
 * A plugin or mod download for the Plugin/Mod Manager add-ons. Unlike a general
 * file pull this only accepts .jar files from Modrinth's CDN into /plugins or
 * /mods, which is why it can have its own, higher rate limit.
 */
class InstallAddonFileRequest extends ClientApiRequest implements ClientPermissionsRequest
{
    public const ALLOWED_HOSTS = ['cdn.modrinth.com'];

    public function permission(): string
    {
        return Permission::ACTION_FILE_CREATE;
    }

    public function rules(): array
    {
        return [
            'url' => [
                'required',
                'string',
                'max:2048',
                'url',
                function (string $attribute, mixed $value, \Closure $fail) {
                    $parts = parse_url((string) $value);
                    if (($parts['scheme'] ?? '') !== 'https'
                        || !in_array(strtolower($parts['host'] ?? ''), self::ALLOWED_HOSTS, true)
                        || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
                        $fail('Filen skal hentes fra Modrinth.');
                    }
                },
            ],
            'directory' => 'required|string|in:/plugins,/mods',
            'filename' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9][A-Za-z0-9._+()\-\[\] ]*\.jar$/i', 'not_regex:/\.\./'],
        ];
    }
}
