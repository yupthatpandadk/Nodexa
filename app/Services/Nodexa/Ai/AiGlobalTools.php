<?php

namespace Pterodactyl\Services\Nodexa\Ai;

use Pterodactyl\Models\Permission;
use Pterodactyl\Models\User;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

class AiGlobalTools
{
    public function __construct(private AiSettings $settings, private AiAssistant $assistant, private AiServerTools $tools, private DaemonServerRepository $daemon)
    {
    }

    public static function command(string $message): ?array
    {
        $message = trim($message);
        if (preg_match('~^/(status|offline|ram|cpu|nodes|minecraft|logs|diagnose|console|plugins|start-offline)$~iD', $message, $m)) {
            return [match (strtolower($m[1])) {
                'diagnose', 'console' => 'logs',
                default => strtolower($m[1]),
            }, ''];
        }
        if (preg_match('~^/(?:plugin|search)\s+([^\r\n]{2,100})$~iuD', $message, $m)) {
            return ['plugins', trim($m[1])];
        }
        // Only exact, affirmative opt-in phrases can prepare start actions.
        if (preg_match('~^(?:start(?:e)? alle (?:offline|stoppede) servere|start (?:de )?(?:offline|stoppede) servere)[.!?]?$~iuD', $message)) {
            return ['start-offline', ''];
        }
        if (preg_match('~^(?:find|søg efter|hvilke servere har) (?:plugin(?:et)? )?([\p{L}\p{N}_. -]{2,80}?)(?: plugin)?[?!.]?$~iuD', $message, $m)
            && !preg_match('~\b(?:offline|stoppede|fejl|servere|minecraft|ram|cpu|logs?|noder)\b~iu', $m[1])) {
            return ['plugins', trim($m[1])];
        }
        if (preg_match('~\b(?:logs?|konsol|crash(?:er)?|fejl)\b~iu', $message)) return ['logs', ''];
        if (preg_match('~\b(?:offline|stoppede|nede)\b~iu', $message)) return ['offline', ''];
        if (preg_match('~\b(?:ram|hukommelse)\b~iu', $message)) return ['ram', ''];
        if (preg_match('~\bcpu\b~iu', $message)) return ['cpu', ''];
        if (preg_match('~\b(?:node|noder|nodes|overbelastede)\b~iu', $message)) return ['nodes', ''];
        if (preg_match('~\bminecraft\b~iu', $message)) return ['minecraft', ''];
        if (preg_match('~\b(?:plugins?|pluginoversigt)\b~iu', $message)) return ['plugins', ''];
        if (preg_match('~\b(?:status|tjek|undersøg|oversigt|servere|serverne)\b~iu', $message)) return ['status', ''];

        return null;
    }

    private static function usage(mixed $value, float $divisor = 1): ?float
    {
        return is_numeric($value) && is_finite((float) $value) && $value >= 0 ? round($value / $divisor, 1) : null;
    }

    public function scan(User $user, array $command, int $cursor): array
    {
        abort_unless($this->settings->availableFor($user) && $this->settings->inspectionEnabled(), 403);
        [$mode, $argument] = $command;
        $files = in_array($mode, ['plugins', 'logs'], true);
        if ($files) abort_unless($this->settings->provider() === 'ollama', 403);
        if ($mode === 'start-offline') abort_unless($this->settings->powerEnabled(), 403);
        if ($mode === 'nodes') abort_unless($user->root_admin || $user->hasPermission('nodes.view'), 403);

        $size = $files ? 1 : 4;
        $query = $this->assistant->serverQuery($user)->with(['node', 'egg', 'nest', 'subusers', 'transfer'])
            ->where('servers.id', '>', $cursor)->orderBy('servers.id');
        if ($mode === 'minecraft') {
            $query->where(function ($query) {
                $query->whereHas('nest', fn ($query) => $query->where('name', 'like', '%Minecraft%'))
                    ->orWhereHas('egg', fn ($query) => $query->where('name', 'like', '%Minecraft%'));
            });
        }
        $servers = $query->limit($size + 1)->get();
        $more = $servers->count() > $size;
        $rows = [];
        foreach ($servers->take($size) as $server) {
            $cursor = $server->id;
            $permission = $mode === 'plugins' ? Permission::ACTION_FILE_READ : Permission::ACTION_WEBSOCKET_CONNECT;
            if (!$user->can($permission, $server)) continue;

            $row = ['name' => $server->name, 'state' => 'unknown'];
            if ($mode === 'nodes') $row['node'] = $server->node->name;
            try {
                $server->validateCurrentState();
                if ($mode === 'plugins') {
                    $result = $this->tools->inspect($user, $server->uuid, 'ls', '/plugins');
                    $entries = $result['entries'];
                    $matches = array_values(array_filter($entries, fn ($entry) => $argument === '' || mb_stripos(basename($entry['path']), $argument) !== false));
                    $row['state'] = 'checked';
                    $row['detail'] = ($matches ? implode(', ', array_map(fn ($entry) => basename($entry['path']), $matches)) : 'Ingen match i det undersøgte udsnit.')
                        . (count($entries) >= 60 ? ' (Kun de første 60 synlige poster.)' : '');
                } elseif ($mode === 'logs') {
                    $result = $this->tools->inspect($user, $server->uuid, 'console', '/');
                    $lines = preg_split('/\R/u', $result['console_excerpt']) ?: [];
                    $errors = count(array_filter($lines, fn ($line) => preg_match('~\b(?:error|exception|fatal|crash|failed|outofmemoryerror|fejl)\b~iu', $line)));
                    $row['state'] = 'checked';
                    $row['detail'] = $errors . ' mulige fejllinjer i det seneste, begrænsede konsoluddrag. Vælg serveren og brug /console for detaljer.';
                } else {
                    // Short, bounded GET requests. Never send an instruction or raw data to the model.
                    $response = $this->daemon->setServer($server)->getHttpClient()->get('/api/servers/' . $server->uuid, [
                        'timeout' => 4, 'connect_timeout' => 2, 'allow_redirects' => false,
                    ]);
                    if ($response->getStatusCode() !== 200) throw new \RuntimeException('Unexpected Wings response.');
                    $stats = json_decode((string) $response->getBody(), true, 32, JSON_THROW_ON_ERROR);
                    $state = $stats['state'] ?? null;
                    if (!in_array($state, ['offline', 'running', 'starting', 'stopping'], true)) throw new \RuntimeException('Unknown state.');
                    $row['state'] = $state;
                    $row['ram'] = self::usage($stats['utilization']['memory_bytes'] ?? null, 1048576);
                    $row['cpu'] = self::usage($stats['utilization']['cpu_absolute'] ?? null);
                    $row['ram_limit'] = (int) $server->memory;
                    if ($mode === 'start-offline' && $state === 'offline' && $user->can(Permission::ACTION_CONTROL_START, $server)) $row['start_uuid'] = $server->uuid;
                }
            } catch (\Throwable) {
                // A failed request isn't evidence of an offline server. Do not expose exception text, URLs or keys.
                $row['detail'] = 'Kunne ikke kontrolleres (servertilstand, adgang, manglende data eller forbindelse).';
            }
            $rows[] = $row;
        }

        return ['mode' => $mode, 'rows' => $rows, 'next_cursor' => $more ? $cursor : null];
    }
}
