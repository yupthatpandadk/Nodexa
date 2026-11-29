<?php

namespace Pterodactyl\Services\Nodexa;

use Illuminate\Http\UploadedFile;
use RuntimeException;

class LogoService
{
    private const MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    private function path(): string
    {
        return storage_path('app/nodexa-logo.image');
    }

    public function current(): ?array
    {
        $path = $this->path();
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $bytes = @file_get_contents($path, false, null, 0, 2097153);
        if ($bytes === false || strlen($bytes) > 2097152) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info['mime'], self::MIME_TYPES, true)
            || $info[0] > 2048 || $info[1] > 2048) {
            return null;
        }

        return ['bytes' => $bytes, 'mime' => $info['mime'], 'version' => hash('sha256', $bytes)];
    }

    public function url(): ?string
    {
        $icon = $this->current();

        return $icon ? route('nodexa.logo', ['v' => $icon['version']], false) : null;
    }

    public function save(UploadedFile $file): void
    {
        $bytes = $file->get();
        $info = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
        if (!$info || strlen($bytes) > 2097152 || !in_array($info['mime'], self::MIME_TYPES, true)
            || $info[0] > 2048 || $info[1] > 2048) {
            throw new RuntimeException('Logo-filen er ugyldig.');
        }

        // Never use a user-supplied filename or put uploads in the executable web root.
        $temp = tempnam(dirname($this->path()), '.nodexa-logo-');
        if ($temp === false) {
            throw new RuntimeException('Kunne ikke oprette midlertidig logo-fil.');
        }

        try {
            if (file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes)
                || !chmod($temp, 0640)
                || !rename($temp, $this->path())) {
                throw new RuntimeException('Kunne ikke gemme logo.');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    public function reset(): void
    {
        $path = $this->path();
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Kunne ikke nulstille logo.');
        }
    }
}
