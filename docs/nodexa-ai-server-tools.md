# Nodexa AI server tools

Enable **Serverstyring** and/or **Serveranalyse** in the owner-only AI Control Center.
Both are off by default. Choose a server in the popup or full chat and consent to
the configured provider. Commands are handled by Nodexa (not executed from model
output). A separate confirmation is mandatory for each power action and expires
after two minutes. Wings acceptance is not proof of the final power state.

| Command | Meaning |
| --- | --- |
| /start, /stop, /restart | Request a power action |
| /status | Current resources and power state |
| /ls / | List a directory |
| /read /logs/latest.log | Analyze a permitted text file |
| /config /server.cfg | Analyze a configuration file |
| /search plugin | Bounded filename search |
| /plugins | Locate plugin paths |
| /motd | Inspect likely MOTD plugins and matching config lines |
| /console | Recent Wings console log snapshot |
| /diagnose | Analyze a common saved server log |
| /crash | Analyze a Minecraft crash report |

The same tools are available to users with the corresponding Game Panel permissions.
Only the selected game server is accessible. File inspection is Ollama-only,
excludes hidden/sensitive paths and symlinks, and is limited to 256 KiB files and
5,000-character excerpts. Redaction is best effort; use a trusted private Ollama
host. Never provide credentials or secrets. No host filesystem, arbitrary console
commands, continuous console stream, file editing or billing access is provided.
Search is capped at six directories and sixty entries per directory, not exhaustive.

Optional .env performance settings (run php artisan config:cache afterward):

    NODEXA_AI_CONTEXT_TOKENS=4096
    NODEXA_AI_MAX_TOKENS=256
    NODEXA_AI_TIMEOUT=90
    NODEXA_AI_KEEP_ALIVE=10m
    NODEXA_AI_STREAMING=true

Streaming is enabled by default for new configurations. The owner can override the initial .env default with **Stream AI-svar** in AI Control Center; disabling it restores ordinary JSON. Streaming forwards NDJSON to the browser as text arrives. A quick malformed stream before any answer text may fall back to ordinary generation once; partial answers are never generated again automatically. If a reverse proxy buffers PHP responses, streaming may appear as a single response; check proxy/FastCGI settings (the response sends X-Accel-Buffering: no). Global reports and power confirmations remain separate JSON responses.
CPU-only generation speed still depends on model and available hardware.

## Staging checks before deploying

Use a disposable game server: verify start/stop/restart and /status after confirming;
cancel a proposal and ensure it does not execute. Try replay, altered server UUID,
another user/session, permission revocation and owner feature disable between
proposal and confirmation. Verify unrelated tenant and delegated staff denial;
test subusers with only file.read or only control.start. Test listed paths,
sensitive paths, symlinks, oversized files and prompt injection within logs.
Check normal chat, popup, streaming error, provider unavailable, and disabled
feature behavior. No production server should be stopped for a test.

## Alle servere (global analyse)

Aktivér serveranalyse i AI Control Center og vælg **Alle servere (med adgang)** i popup eller fuld chat. Brug /status, /offline, /ram, /cpu, /minecraft, /logs, /plugins, /plugin Essentials, /nodes (kræver nodeadgang) eller /start-offline. Status, logs og plugins er afgrænsede Wings-rapporter, ikke genererede AI-svar. Lograpporten tæller mulige fejllinjer i filtrerede konsoluddrag; pluginlisten undersøger op til 60 poster i /plugins. Minecraft-filteret bruger egg- og nestnavne. Nodeoversigten summerer kun tilgængelige spilservermålinger og viser ikke fysisk værtsbelastning.

Rapporter hentes i små batches, kan fortsættes ved afbrydelse og respekterer serverens eksisterende rettigheder og tilstand. Ukendt status er ikke offline. /start-offline kræver aktiveret serverstyring og viser kun startkandidater med starttilladelse. Vælg Forbered start og bekræft hver server separat. Globale stop/genstarter udføres ikke. Ingen rapportdata eller global samtale sendes til modellen.
