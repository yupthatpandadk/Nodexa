<?php

namespace Pterodactyl\Services\Nodexa\Ai;

class AiProviderException extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('AI provider failure: ' . $reason);
    }

    public static function statusReason(int $status): string
    {
        return match (true) {
            $status === 401 || $status === 403 => 'auth',
            $status === 404 => 'not_found',
            $status === 429 => 'busy',
            $status >= 500 => 'upstream',
            $status >= 300 && $status < 400 => 'redirect',
            default => 'request',
        };
    }

    public function diagnostic(): string
    {
        return match ($this->reason) {
            'endpoint' => 'AI-endpoint mangler eller er ugyldigt. Kontrollér base-URL i .env og genopbyg config-cache.',
            'auth' => 'AI-serveren afviste adgang (HTTP 401/403). Brug den private Ollama-forbindelse, eller kontrollér proxyens godkendelse.',
            'not_found' => 'AI-serveren fandt ikke modellen eller API-stien (HTTP 404). Kontrollér ollama list, modelnavn og base-URL uden /api/chat.',
            'timeout' => 'AI-serveren svarede ikke inden tidsgrænsen. Kontrollér Ollama-belastning og NODEXA_AI_TIMEOUT.',
            'connection' => 'Forbindelse til AI-serveren kunne ikke oprettes. Kontrollér Ollama-tjenesten, port og netværk.',
            'busy' => 'AI-serveren er optaget eller har en hastighedsbegrænsning (HTTP 429).',
            'upstream' => 'AI-serveren eller proxyen returnerede en serverfejl (HTTP 5xx). Kontrollér Ollama-loggen.',
            'redirect' => 'Endpoint forsøger at omdirigere. Brug den direkte API-base-URL.',
            'response' => 'AI-serveren svarede, men returnerede ikke et brugbart chatsvar. Kontrollér provider og model.',
            default => 'AI-serveren afviste forespørgslen. Kontrollér provider, model og API-konfiguration.',
        };
    }
}
