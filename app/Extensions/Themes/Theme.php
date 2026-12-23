<?php

namespace Pterodactyl\Extensions\Themes;

class Theme
{
    public function js($path): string
    {
        return sprintf('<script src="%s"></script>' . PHP_EOL, $this->getUrl($path));
    }

    public function css($path): string
    {
        return sprintf('<link media="all" type="text/css" rel="stylesheet" href="%s"/>' . PHP_EOL, $this->getUrl($path));
    }

    protected function getUrl($path): string
    {
        // "{cache-version}" was never filled in, so browsers kept old admin
        // CSS and JS after an update. Use the version plus the file's age.
        $path = ltrim($path, '/');
        if (str_contains($path, '{cache-version}')) {
            $file = public_path('themes/pterodactyl/' . strtok($path, '?'));
            $stamp = config('app.version', 'dev') . '-' . (is_file($file) ? filemtime($file) : '0');
            $path = str_replace('{cache-version}', rawurlencode($stamp), $path);
        }

        return '/themes/pterodactyl/' . $path;
    }
}
