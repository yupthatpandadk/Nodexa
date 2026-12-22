<?php

return [
    // Only the server operator can change destinations or credentials. Do not expose
    // these values through the chat API or allow request-controlled endpoints.
    'context_tokens' => (int) env('NODEXA_AI_CONTEXT_TOKENS', 4096),
    'max_tokens' => (int) env('NODEXA_AI_MAX_TOKENS', 256),
    'streaming' => (bool) env('NODEXA_AI_STREAMING', false),
    'timeout' => (int) env('NODEXA_AI_TIMEOUT', 90),
    'keep_alive' => env('NODEXA_AI_KEEP_ALIVE', '10m'),
    'ollama_url' => env('NODEXA_AI_OLLAMA_URL', 'http://127.0.0.1:11434'),
    'compatible_url' => env('NODEXA_AI_COMPATIBLE_URL'),
    'compatible_key' => env('NODEXA_AI_COMPATIBLE_KEY'),
];
