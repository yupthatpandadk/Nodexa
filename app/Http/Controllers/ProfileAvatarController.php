<?php

namespace Pterodactyl\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Pterodactyl\Services\Nodexa\NodexaEventService;
use Pterodactyl\Services\Nodexa\UserAvatar;
use Symfony\Component\HttpFoundation\Response;

class ProfileAvatarController extends Controller
{
    public function __construct(private NodexaEventService $events)
    {
    }

    /**
     * Upload a new profile picture. The image is centre-cropped to a square
     * and re-encoded, so no metadata (GPS, camera info) from the original
     * file is kept and only a small, known-good image is ever served.
     */
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'avatar' => 'required|file|image|mimes:jpg,jpeg,png,webp,gif|max:5120|dimensions:min_width=64,min_height=64,max_width=8000,max_height=8000',
        ], [
            'avatar.required' => 'Vælg et billede.',
            'avatar.image' => 'Filen skal være et billede.',
            'avatar.mimes' => 'Billedet skal være JPG, PNG, WebP eller GIF.',
            'avatar.max' => 'Billedet må højst fylde 5 MB.',
            'avatar.dimensions' => 'Billedet skal være mindst 64 × 64 pixels.',
        ]);

        if (!$this->hasColumn()) {
            return $this->back('error', 'Profilbilleder er ikke klar endnu. Kontakt support.');
        }

        $user = $request->user();
        [$contents, $extension] = $this->normalise($request->file('avatar'));
        if ($contents === null) {
            return $this->back('error', 'Billedet kunne ikke læses. Prøv et andet billede.');
        }

        $filename = $user->id . '-' . Str::lower(Str::random(24)) . '.' . $extension;
        Storage::disk('local')->put(UserAvatar::DIRECTORY . '/' . $filename, $contents);

        $previous = DB::table('users')->where('id', $user->id)->value('avatar_path');
        DB::table('users')->where('id', $user->id)->update(['avatar_path' => $filename]);
        $this->deleteFile($previous);

        $this->events->audit($user->id, 'Konto', 'Profilbillede opdateret', null, 'user', $user->id, [], $request);

        return $this->back('success', 'Dit profilbillede er opdateret.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($this->hasColumn()) {
            $previous = DB::table('users')->where('id', $user->id)->value('avatar_path');
            DB::table('users')->where('id', $user->id)->update(['avatar_path' => null]);
            $this->deleteFile($previous);

            if ($previous) {
                $this->events->audit($user->id, 'Konto', 'Profilbillede fjernet', null, 'user', $user->id, [], $request);
            }
        }

        return $this->back('success', 'Dit profilbillede er fjernet.');
    }

    public function show(string $filename): Response
    {
        abort_unless(UserAvatar::isValidFilename($filename), 404);

        $path = UserAvatar::DIRECTORY . '/' . $filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        // File names are random and change on every upload, so they can be
        // cached forever.
        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function normalise(UploadedFile $file): array
    {
        if (!function_exists('imagecreatefromstring')) {
            // No GD: keep the validated original as a plain JPG/PNG/WebP.
            $extension = match ($file->getMimeType()) {
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/jpeg' => 'jpg',
                default => null,
            };

            return $extension ? [$file->get(), $extension] : [null, 'png'];
        }

        $source = @imagecreatefromstring((string) $file->get());
        if ($source === false) {
            return [null, 'png'];
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $size = min(UserAvatar::SIZE, $side);

        $target = imagecreatetruecolor($size, $size);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled(
            $target, $source, 0, 0,
            intdiv($width - $side, 2), intdiv($height - $side, 2),
            $size, $size, $side, $side
        );
        imagedestroy($source);

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($target, null, 86);
            $extension = 'webp';
        } else {
            imagepng($target, null, 7);
            $extension = 'png';
        }
        $contents = ob_get_clean();
        imagedestroy($target);

        return [$contents ?: null, $extension];
    }

    private function deleteFile(?string $filename): void
    {
        if (UserAvatar::isValidFilename($filename)) {
            Storage::disk('local')->delete(UserAvatar::DIRECTORY . '/' . $filename);
        }
    }

    private function hasColumn(): bool
    {
        try {
            return Schema::hasColumn('users', 'avatar_path');
        } catch (\Throwable) {
            return false;
        }
    }

    private function back(string $type, string $message): RedirectResponse
    {
        return redirect()->route('store.client.profile')->with($type, $message);
    }
}
