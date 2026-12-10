<?php

namespace Pterodactyl\Services\Nodexa;

/**
 * Resolves the picture shown for a user: their uploaded profile picture
 * when they have one, otherwise Gravatar (identicon fallback).
 */
final class UserAvatar
{
    public const DIRECTORY = 'avatars';
    public const SIZE = 256;

    public static function hasUpload(?object $user): bool
    {
        return self::isValidFilename($user->avatar_path ?? null);
    }

    public static function url(?object $user, int $size = 96, string $fallback = 'identicon'): string
    {
        if (self::hasUpload($user)) {
            return route('store.avatar', ['filename' => $user->avatar_path]);
        }

        return self::gravatar((string) ($user->email ?? ''), $size, $fallback);
    }

    public static function gravatar(string $email, int $size = 96, string $fallback = 'identicon'): string
    {
        return 'https://www.gravatar.com/avatar/' . md5(strtolower(trim($email))) . '?s=' . $size . '&d=' . $fallback;
    }

    public static function isValidFilename(?string $filename): bool
    {
        return is_string($filename) && (bool) preg_match('/^[A-Za-z0-9_-]{1,80}\.(webp|png|jpg)$/', $filename);
    }
}
