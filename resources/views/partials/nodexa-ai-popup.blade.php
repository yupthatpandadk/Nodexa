{{-- Optional widget must never prevent any host page from rendering. --}}
@php
    $nxAiPopup = false;
    $nxAiProvider = 'ollama';
    $nxAiGlobal = false;
    $nxAiStreaming = false;
    if (auth()->check() && !request()->routeIs('store.client.ai') && \Illuminate\Support\Facades\Route::has('store.client.ai.context')) {
        try {
            $nxAiSettings = app(\Pterodactyl\Services\Nodexa\Ai\AiSettings::class);
            $nxAiPopup = $nxAiSettings->availableFor(auth()->user());
            $nxAiProvider = $nxAiSettings->provider();
            $nxAiGlobal = $nxAiSettings->inspectionEnabled();
            $nxAiStreaming = $nxAiSettings->streamingEnabled();
        } catch (\Throwable) {
            $nxAiPopup = false;
        }
    }
@endphp
@if($nxAiPopup)
<link rel="stylesheet" href="{{ asset('css/nodexa-ai.css') }}?v=3">
<div class="nxai nxai-popup" data-nxai data-nxai-popup data-nxai-global="{{ route('store.client.ai.global', [], false) }}" data-nxai-confirm="{{ route('store.client.ai.confirm', [], false) }}" data-nxai-streaming="{{ $nxAiStreaming ? '1' : '0' }}" data-endpoint="{{ route('store.client.ai.send', [], false) }}" data-nxai-context="{{ route('store.client.ai.context', [], false) }}">
    <button class="nxai-launcher" data-nxai-launcher type="button" aria-label="Åbn Nodexa AI" aria-expanded="false" aria-controls="nxai-popup-panel">
        <svg viewBox="0 0 24 24" width="25" height="25" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11.5a8 8 0 0 1-8 8H5l1.5-3.5A8 8 0 1 1 20 11.5Z"/><path d="M8.5 11.5h7m-7 3h4"/></svg>
        <span>Nodexa AI</span>
    </button>
    <section class="nxai-popup-panel" id="nxai-popup-panel" aria-label="Nodexa AI supportchat" hidden>
        <header class="nxai-popup-head">
            <div class="nxai-popup-brand"><span class="nxai-popup-avatar" aria-hidden="true">AI</span><div><h2>Nodexa AI</h2><p>Hostingassistent</p></div></div>
            <div class="nxai-popup-controls">
                <a class="nxai-popup-icon" href="{{ route('store.client.ai', [], false) }}" title="Åbn fuld chat" aria-label="Åbn fuld chat"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M10 4H5v15h15v-5"/></svg></a>
                <button class="nxai-popup-icon" type="button" data-nxai-close aria-label="Minimer chat" title="Minimer chat"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg></button>
            </div>
        </header>
        <div class="nxai-toolbar">
            <label for="nxai-popup-server">Server</label>
            <select id="nxai-popup-server" data-nxai-server><option value="">Generel support</option>@if($nxAiGlobal)<option value="all">Alle servere (med adgang)</option>@endif</select>
            <button type="button" class="nxai-popup-secondary" data-nxai-clear>Ny chat</button>
        </div>
        <div class="nxai-thread" role="log" aria-live="polite" aria-label="Samtale" data-nxai-thread>
            <div class="nxai-welcome">
                <h2>Hej! Hvordan kan jeg hjælpe?</h2>
                <p>Vælg en server for at analysere fejl eller styre den.</p>
                <div class="nxai-suggestions">
                    <button type="button" data-nxai-prompt="Hvorfor crasher min Minecraft-server?">Minecraft crasher</button>
                    <button type="button" data-nxai-prompt="Hvordan finder jeg fejl i min FiveM-server?">FiveM-fejl</button>
                    <button type="button" data-nxai-prompt="/status">Status</button>
                        <button type="button" data-nxai-prompt="/ls /">Filer</button>
                        <button type="button" data-nxai-prompt="/diagnose">Logs</button>
                        <button type="button" data-nxai-prompt="/console">Konsol</button>
                        <button type="button" data-nxai-prompt="/start">Start</button>
                        <button type="button" data-nxai-prompt="/stop">Stop</button>
                        <button type="button" data-nxai-prompt="/restart">Genstart</button>
                </div>
            </div>
        </div>
        <form class="nxai-composer" data-nxai-form>
            <label class="nxai-popup-sr" for="nxai-popup-message">Din besked</label>
            <div class="nxai-popup-input-row">
                <textarea id="nxai-popup-message" data-nxai-input rows="2" maxlength="4000" required placeholder="Skriv din besked…"></textarea>
                <button class="nxai-popup-send" data-nxai-send type="submit" aria-label="Send besked"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4 20-7ZM22 2 11 13"/></svg></button>
            </div>
            <label class="nxai-consent"><input type="checkbox" required data-nxai-consent><span>Jeg accepterer, at min besked, samtale og valgte servergrænser og eventuelt filtrerede filuddrag sendes til {{ $nxAiProvider === 'ollama' ? 'den konfigurerede Ollama-server' : 'den konfigurerede AI-tjeneste' }}. Fjern adgangskoder og API-nøgler.</span></label>
            <span class="nxai-popup-status" role="status" data-nxai-status></span>
        </form>
        <footer class="nxai-popup-footer"><span>AI kan tage fejl.</span><a href="{{ route('store.client.tickets.create', [], false) }}">Kontakt support</a></footer>
    </section>
</div>
<script src="{{ asset('js/nodexa-ai.js') }}?v=6" defer></script>
@endif
