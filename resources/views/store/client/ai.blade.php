@extends('store.client.layout')
@section('client_title', 'Nodexa AI')
@section('client_section', 'support')
@section('client_wide', '1')
@section('client_crumbs')<span>Nodexa AI</span>@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('css/nodexa-ai.css') }}?v=3">
@endpush
@section('client_content')
<div class="nxai" data-nxai data-nxai-global="{{ route('store.client.ai.global', [], false) }}" data-nxai-confirm="{{ route('store.client.ai.confirm', [], false) }}" data-nxai-streaming="{{ config('nodexa-ai.streaming', false) ? '1' : '0' }}" data-endpoint="{{ route('store.client.ai.send') }}">
    <header class="nxai-head">
        <div><h1>Nodexa AI</h1><p>Hosting- og serverassistent</p></div>
        <a class="nw-button" href="{{ route('store.client.tickets.create') }}">Opret ticket</a>
    </header>
    @if(!$available)
        <section class="nxai-panel"><h2>AI er ikke aktiveret</h2><p>Kontakt support, hvis du har brug for hjælp.</p></section>
    @else
        <section class="nxai-panel">
            <div class="nxai-toolbar">
                <label for="nxai-server">Serverkontekst</label>
                <select id="nxai-server">
                    <option value="">Generel support</option>
                    @if($globalAvailable)<option value="all">Alle servere (med adgang)</option>@endif
                    @foreach($servers as $server)
                        <option value="{{ $server->uuid }}" @selected($selected?->uuid === $server->uuid)>{{ $server->name }}</option>
                    @endforeach
                </select>
                <button class="nw-button" type="button" data-nxai-clear>Ny samtale</button>
            </div>
            <div class="nxai-thread" role="log" aria-live="polite" aria-label="Samtale" data-nxai-thread>
                <div class="nxai-welcome"><h2>Hvordan kan jeg hjælpe?</h2><p>Vælg en server for at analysere filer eller styre den, hvis funktionerne er aktiveret.</p>
                    <div class="nxai-suggestions">
                        <button type="button" data-nxai-prompt="Hvorfor crasher min Minecraft-server?">Minecraft crasher</button>
                        <button type="button" data-nxai-prompt="Hvordan finder jeg fejl i min FiveM-server?">Fejl i FiveM</button>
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
                <label for="nxai-message">Din besked</label>
                <textarea id="nxai-message" maxlength="4000" rows="3" required placeholder="Skriv et spørgsmål eller indsæt et redigeret loguddrag…"></textarea>
                <label class="nxai-consent"><input type="checkbox" required data-nxai-consent>
                    <span>Jeg accepterer, at min besked, samtale og valgte servergrænser og eventuelt filtrerede filuddrag sendes til
                    {{ $provider === 'ollama' ? 'hostingudbyderens konfigurerede Ollama-server' : 'hostingudbyderens konfigurerede OpenAI-kompatible AI-tjeneste' }}.
                    Fjern adgangskoder, API-nøgler og personoplysninger fra loguddrag.</span>
                </label>
                <div class="nxai-actions"><span role="status" data-nxai-status></span><button class="nw-button nw-button-primary" type="submit" data-nxai-send>Send besked</button></div>
            </form>
            <p class="nxai-note">AI kan tage fejl. Samtalen gemmes ikke af Nodexa ved genindlæsning; AI-udbyderen kan have sin egen logning. Serverhandlinger kræver særskilt bekræftelse. Filfiltrering kan ikke garantere, at alle følsomme oplysninger fjernes.</p>
        </section>
        <script src="{{ asset('js/nodexa-ai.js') }}?v=5" defer></script>
    @endif
</div>
@endsection
