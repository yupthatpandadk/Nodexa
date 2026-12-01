<?php

namespace Pterodactyl\Http\Controllers\Api\Discord;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodexa\Discord\DiscordCommands;
use Pterodactyl\Services\Nodexa\Discord\DiscordSettings;

/**
 * Discord "Interactions Endpoint URL". Discord POSTs every slash command,
 * button press and form here. Requests are only trusted after the Ed25519
 * signature matches the application's public key.
 */
class InteractionController extends Controller
{
    public function __construct(private DiscordSettings $settings, private DiscordCommands $commands)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        if (!$this->verified($request)) {
            return response()->json(['message' => 'invalid request signature'], 401);
        }

        $interaction = json_decode($request->getContent(), true);
        if (!is_array($interaction)) {
            return response()->json(['message' => 'bad request'], 400);
        }

        // PING is used by Discord when the endpoint URL is saved.
        if (($interaction['type'] ?? 0) === 1) {
            return response()->json(['type' => 1]);
        }

        if (!$this->settings->ready()) {
            return response()->json(['type' => 4, 'data' => ['content' => 'Botten er slået fra i admin-panelet.', 'flags' => 64]]);
        }

        try {
            $response = match ((int) $interaction['type']) {
                2 => $this->commands->command($interaction),
                3 => $this->commands->component($interaction),
                4 => $this->commands->autocomplete($interaction),
                5 => $this->commands->modalSubmit($interaction),
                default => ['type' => 4, 'data' => ['content' => 'Ikke understøttet.', 'flags' => 64]],
            };
        } catch (\Throwable $e) {
            report($e);
            $response = ['type' => 4, 'data' => ['content' => '⚠️ Noget gik galt. Prøv igen, eller brug hjemmesiden.', 'flags' => 64]];
        }

        return response()->json($response);
    }

    private function verified(Request $request): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            Log::error('Discord interactions need the PHP sodium extension.');

            return false;
        }

        return self::signatureValid(
            (string) $this->settings->get('public_key'),
            (string) $request->header('X-Signature-Ed25519'),
            (string) $request->header('X-Signature-Timestamp'),
            $request->getContent(),
            time(),
        );
    }

    public static function signatureValid(string $key, string $signature, string $timestamp, string $body, int $now): bool
    {
        if (strlen($key) !== 64 || !ctype_xdigit($key) || strlen($signature) !== 128 || !ctype_xdigit($signature) || !ctype_digit($timestamp)) {
            return false;
        }
        // Refuse replays of old, captured requests.
        if (abs($now - (int) $timestamp) > 300) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached(hex2bin($signature), $timestamp . $body, hex2bin($key));
        } catch (\Throwable) {
            return false;
        }
    }
}
