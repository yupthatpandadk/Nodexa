# Nodexa AI (initial read-only release)

Nodexa AI uses the existing authenticated customer area, Admin navigation and Game Panel server link. The Owner-only AI Control Center is at /admin/ai. Chat is at /client/ai, with a floating support popup on signed-in storefront, customer, Admin and Game Panel pages when AI is available for that user. Minimizing keeps the conversation in the current page; navigation/reload clears it. The popup lazily loads the same authorized server list, and uses the existing chat endpoint. Disabled by default; enable staff first, then optionally customers.

## Setup

1. Run Ollama on the panel host or a trusted private AI host. Pull a model you have capacity for, e.g. `ollama pull llama3.2`.
2. Optional server .env: `NODEXA_AI_OLLAMA_URL=http://127.0.0.1:11434` (base URL, no trailing /api/chat). Existing remote Ollama can use a private HTTPS endpoint. Don't expose an unauthenticated Ollama server to the public internet.
3. For an OpenAI-compatible provider, configure `NODEXA_AI_COMPATIBLE_URL` (HTTPS API base, often ends in /v1) and optionally `NODEXA_AI_COMPATIBLE_KEY` in the server .env. Do not commit credentials. Rebuild config cache (`php artisan config:cache`).
4. As Owner, open AI Control Center, choose provider and installed model, save, then test connection. Enable AI and, if desired, customer access.

## Scope and privacy

No shell, file editing, live log fetching, live resource usage, billing record reads or server actions. Customers can paste redacted logs and optionally choose an accessible server. Only configured limits and panel status are collected automatically; no credentials, names, node IPs, billing or user records are sent. Staff with servers.view permission and owners can select all servers; others only owned or assigned servers. Published knowledge-base documents are searched by question terms. The model cannot execute tools. Chat history stays in the page and the last six turns are sent to the configured provider with each request; provider retention depends on its configuration. Nodexa records successful usage metadata in the existing audit log, not transcripts. One concurrent inference is allowed per panel, with per-account request throttling. Customers must explicitly consent before sending.

## Staging checklist

- Owner can save/test settings; delegated admin and customer receive 403 on all owner AI routes.
- Chat disabled by default; disabled customer access returns 403 even for direct POST.
- Signed-out and missing-CSRF requests rejected; required 2FA enforced.
- Customers cannot submit another customer's UUID; assignment and Owner / servers.view access work.
- Only published articles in published categories appear in sources. HTML in AI replies displays as literal text.
- Ollama model responds, wrong endpoint/model returns generic error, no provider secret disclosed.
- Switch server and New conversation clear local context; check mobile layout and game-panel link.
- Verify popup launch/minimize/reopen, responsive sizing, Escape, consent and authorized server selection. No popup for guests or disabled users; no duplicate on the full chat page.
- Verify text and source rendering, timeouts, concurrent requests, and throttling.
- Run `vendor/bin/phpunit tests/Unit/Services/Nodexa/AiAssistantTest.php` in the installed development environment. The full integration and real Ollama tests require staging. Run `node tests/browser/nodexa-ai-popup-regression.cjs` for a simulated DOM regression test of the popup event handlers.

Planned future work: streamed answers, durable opt-in conversations with retention, direct permission-gated live log retrieval, node health, billing and ticket integrations, approved write actions and advanced usage quotas.
