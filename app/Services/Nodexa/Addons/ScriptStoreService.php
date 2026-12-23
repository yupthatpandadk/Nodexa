<?php

namespace Pterodactyl\Services\Nodexa\Addons;

use RuntimeException;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;

/**
 * Script Store: the admin's own FiveM scripts.
 *
 * The admin uploads a script as a zip (with fxmanifest.lua) under Admin →
 * Addon Manager → Script Store, and gives customers access (or marks it free).
 * Customers install it from the Scripts tab: the node downloads the zip from a
 * signed, short-lived panel link, it is unpacked into resources/[scripts]/<slug>
 * and started in server.cfg. A newer uploaded version shows as an update.
 */
class ScriptStoreService
{
    public const FOLDER = '[scripts]';
    private const DIR = 'nodexa-scripts';

    public function __construct(private DaemonFileRepository $files, private FiveMService $fivem)
    {
    }

    public function directory(): string
    {
        $dir = storage_path('app/' . self::DIR);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir;
    }

    // ------------------------------------------------------------ admin

    public function save(array $data, ?UploadedFile $zip, ?int $id = null): object
    {
        $slug = Str::slug((string) ($data['slug'] ?? '') ?: (string) $data['name'], '_');
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,59}$/', $slug)) {
            throw new RuntimeException('Mappenavnet skal være 2–60 små bogstaver, tal, _ eller -.');
        }
        if (DB::table('nodexa_scripts')->where('slug', $slug)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw new RuntimeException('Der findes allerede et script med mappenavnet ' . $slug . '.');
        }
        $values = [
            'slug' => $slug,
            'name' => mb_substr(trim((string) $data['name']), 0, 120),
            'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 5000) ?: null,
            'version' => mb_substr(trim((string) ($data['version'] ?? '1.0.0')), 0, 40) ?: '1.0.0',
            'free' => (bool) ($data['free'] ?? false),
            'buy_url' => !empty($data['buy_url']) && str_starts_with((string) $data['buy_url'], 'https://') ? mb_substr((string) $data['buy_url'], 0, 255) : null,
            'enabled' => (bool) ($data['enabled'] ?? true),
            'updated_at' => now(),
        ];
        if ($zip) {
            $this->assertZip($zip->getRealPath());
            $name = $slug . '-' . Str::lower(Str::random(10)) . '.zip';
            $zip->move($this->directory(), $name);
            @chmod($this->directory() . '/' . $name, 0600);
            $old = $id ? DB::table('nodexa_scripts')->where('id', $id)->value('file') : null;
            if ($old && $old !== $name) {
                @unlink($this->directory() . '/' . basename($old));
            }
            $values += ['file' => $name, 'size' => (int) filesize($this->directory() . '/' . $name)];
        } elseif (!$id) {
            throw new RuntimeException('Upload scriptet som en zip-fil.');
        }
        if ($id) {
            DB::table('nodexa_scripts')->where('id', $id)->update($values);
        } else {
            $id = DB::table('nodexa_scripts')->insertGetId($values + ['created_at' => now()]);
        }

        return DB::table('nodexa_scripts')->where('id', $id)->first();
    }

    public function assertZip(string $path): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Filen er ikke en gyldig zip.');
        }
        $found = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                $zip->close();
                throw new RuntimeException('Zip-filen indeholder ugyldige stier.');
            }
            if (preg_match('#(^|/)(fxmanifest|__resource)\.lua$#i', $name) && substr_count(trim($name, '/'), '/') <= 1) {
                $found = true;
            }
        }
        $zip->close();
        if (!$found) {
            throw new RuntimeException('Zip-filen skal indeholde fxmanifest.lua (øverst eller i én mappe).');
        }
    }

    public function grant(int $scriptId, string $email, ?string $note = null): void
    {
        $user = User::query()->where('email', trim($email))->orWhere('username', trim($email))->first();
        if (!$user) {
            throw new RuntimeException('Kunden ' . $email . ' blev ikke fundet.');
        }
        DB::table('nodexa_script_grants')->updateOrInsert(['script_id' => $scriptId, 'user_id' => $user->id], ['note' => $note, 'updated_at' => now(), 'created_at' => now()]);
    }

    public function revoke(int $scriptId, int $userId): void
    {
        DB::table('nodexa_script_grants')->where('script_id', $scriptId)->where('user_id', $userId)->delete();
    }

    // ------------------------------------------------------------ customer

    public function canUse(object $script, int $userId): bool
    {
        return $script->enabled && ($script->free || DB::table('nodexa_script_grants')->where('script_id', $script->id)->where('user_id', $userId)->exists());
    }

    /** Scripts for the server panel: owned (by the server's owner) and for sale. */
    public function catalog(Server $server): array
    {
        $installed = DB::table('nodexa_script_installs')->where('server_id', $server->id)->get()->keyBy('script_id');
        $granted = DB::table('nodexa_script_grants')->where('user_id', $server->owner_id)->pluck('script_id')->all();

        return DB::table('nodexa_scripts')->where('enabled', true)->whereNotNull('file')->orderBy('name')->get()
            ->map(fn ($s) => [
                'id' => (int) $s->id, 'slug' => $s->slug, 'name' => $s->name, 'description' => $s->description,
                'version' => $s->version, 'size' => (int) $s->size, 'free' => (bool) $s->free, 'buy_url' => $s->buy_url,
                'owned' => (bool) $s->free || in_array($s->id, $granted),
                'installed' => $installed[$s->id]->version ?? null,
                'update' => isset($installed[$s->id]) && $installed[$s->id]->version !== $s->version,
            ])->all();
    }

    /** A link the node can download the zip from, valid for 10 minutes. */
    public function downloadUrl(object $script, Server $server): string
    {
        return URL::temporarySignedRoute('nodexa.scripts.download', now()->addMinutes(10), ['script' => $script->id, 'server' => $server->uuid]);
    }

    public function install(Server $server, int $scriptId): array
    {
        $script = DB::table('nodexa_scripts')->where('id', $scriptId)->first();
        // Access goes with the server's owner, so subusers can install what the owner bought.
        if (!$script || !$script->file || !$this->canUse($script, (int) $server->owner_id)) {
            throw new RuntimeException('Du har ikke adgang til dette script.');
        }
        $repo = $this->files->setServer($server);
        $root = collect(FiveMService::RESOURCE_ROOTS)->first(function ($r) use ($repo) {
            try {
                $repo->getDirectory($r);

                return true;
            } catch (\Throwable) {
                return false;
            }
        });
        if (!$root) {
            throw new RuntimeException('Mappen resources blev ikke fundet.');
        }
        $base = $root . '/' . self::FOLDER;
        try {
            $repo->createDirectory(self::FOLDER, $root);
        } catch (\Throwable) {
        }
        $tmp = '.nodexa-' . Str::lower(Str::random(8));
        $repo->createDirectory($tmp, $base);
        try {
            $repo->pull($this->downloadUrl($script, $server), $base . '/' . $tmp, ['filename' => 'script.zip', 'foreground' => true]);
            $repo->decompressFile($base . '/' . $tmp, 'script.zip');
            $repo->deleteFiles($base . '/' . $tmp, ['script.zip']);
            $entries = $repo->getDirectory($base . '/' . $tmp);
            $hasManifest = collect($entries)->contains(fn ($e) => ($e['file'] ?? false) && in_array(strtolower($e['name']), ['fxmanifest.lua', '__resource.lua'], true));
            $dirs = collect($entries)->filter(fn ($e) => !($e['file'] ?? true))->values();
            $from = $hasManifest ? $tmp : ($dirs->count() === 1 ? $tmp . '/' . $dirs[0]['name'] : null);
            if ($from === null) {
                throw new RuntimeException('Scriptets zip-fil har en uventet opbygning. Kontakt support.');
            }
            try {
                $repo->deleteFiles($base, [$script->slug]);
            } catch (\Throwable) {
            }
            $repo->renameFiles($base, [['from' => $from, 'to' => $script->slug]]);
        } finally {
            try {
                $repo->deleteFiles($base, [$tmp]);
            } catch (\Throwable) {
            }
        }
        DB::table('nodexa_script_installs')->updateOrInsert(['script_id' => $script->id, 'server_id' => $server->id], [
            'version' => $script->version, 'path' => $base . '/' . $script->slug, 'updated_at' => now(), 'created_at' => now(),
        ]);
        $this->fivem->setEnabled($server, $script->slug, true);

        return ['name' => $script->name, 'version' => $script->version];
    }

    public function remove(Server $server, int $scriptId): void
    {
        $row = DB::table('nodexa_script_installs')->where('server_id', $server->id)->where('script_id', $scriptId)->first();
        $script = DB::table('nodexa_scripts')->where('id', $scriptId)->first();
        if (!$row || !$script) {
            throw new RuntimeException('Scriptet er ikke installeret.');
        }
        try {
            $this->fivem->setEnabled($server, $script->slug, false);
        } catch (\Throwable) {
        }
        $this->files->setServer($server)->deleteFiles(dirname($row->path), [basename($row->path)]);
        DB::table('nodexa_script_installs')->where('id', $row->id)->delete();
    }

    public function filePath(object $script): ?string
    {
        $path = $this->directory() . '/' . basename((string) $script->file);

        return $script->file && is_file($path) ? $path : null;
    }
}
