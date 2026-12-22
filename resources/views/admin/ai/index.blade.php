@extends('layouts.admin')
@section('title', 'Nodexa AI')
@section('content-header')@endsection
@section('content')
@include('partials.admin.manage-assets')
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head"><div><h1>Nodexa AI</h1><p>Owner-only AI Control Center</p></div><a class="nx-st-btn" href="{{ route('store.client.ai') }}">Åbn chatbot</a></div>
    @if(session('success'))<div class="nx-st-alert nx-st-alert--good">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="nx-st-alert nx-st-alert--bad">{{ $errors->first() }}</div>@endif
    <div class="nx-st-cols">
        <form class="nx-st-card" method="POST" action="{{ route('admin.ai.save') }}">
            @csrf
            <div class="nx-st-card-head"><div><h2>AI-indstillinger</h2><p>Aktivér assistenten og vælg en model.</p></div></div>
            <div class="nx-st-card-body">
                <label class="nx-st-switch"><span><strong>Aktivér AI</strong><small>Gælder alle chatadgange.</small></span><input type="checkbox" name="enabled" value="1" @checked($settings->enabled())><span class="nx-st-toggle"></span></label>
                <label class="nx-st-switch"><span><strong>Aktivér for kunder</strong><small>Ellers er AI kun til staff.</small></span><input type="checkbox" name="customers" value="1" @checked($settings->customerEnabled())><span class="nx-st-toggle"></span></label>
                <label class="nx-st-switch"><span><strong>Stream AI-svar</strong><small>Vis svaret løbende, mens modellen skriver. Deaktivér ved problemer med forbindelsen.</small></span><input type="checkbox" name="streaming" value="1" @checked($settings->streamingEnabled())><span class="nx-st-toggle"></span></label>
                <label class="nx-st-switch"><span><strong>Serverstyring</strong><small>Start, stop og genstart efter brugerens bekræftelse.</small></span><input type="checkbox" name="power" value="1" @checked($settings->powerEnabled())><span class="nx-st-toggle"></span></label>
                <label class="nx-st-switch"><span><strong>Serveranalyse</strong><small>Status, filoversigt og tekstuddrag. Filer sendes kun til konfigureret Ollama.</small></span><input type="checkbox" name="inspection" value="1" @checked($settings->inspectionEnabled())><span class="nx-st-toggle"></span></label>
                <div class="nx-st-field"><label for="ai-instructions">Ekstra AI-instruktioner</label><textarea id="ai-instructions" name="instructions" maxlength="2000" rows="4">{{ old('instructions', $settings->instructions()) }}</textarea></div>
                <div class="nx-st-field"><label for="ai-provider">Provider</label><select id="ai-provider" name="provider"><option value="ollama" @selected($settings->provider() === 'ollama')>Ollama (self-hosted)</option><option value="compatible" @selected($settings->provider() === 'compatible')>OpenAI-compatible (HTTPS)</option></select></div>
                <div class="nx-st-field"><label for="ai-model">Model</label><input id="ai-model" name="model" value="{{ old('model', $settings->model()) }}" required maxlength="150" placeholder="llama3.2"></div>
                <p class="nx-st-hint">Gem indstillingerne før du tester. Endpoint og eventuel API-nøgle indstilles i serverens .env, ikke i browseren.</p>
                <button type="submit" class="nx-st-btn nx-st-btn--primary">Gem indstillinger</button>
            </div>
        </form>
        <div class="nx-st-card">
            <div class="nx-st-card-head"><div><h2>Forbindelse og sikkerhed</h2><p>Standard: Ollama på localhost.</p></div></div>
            <div class="nx-st-card-body">
                <p>Indstil <code>NODEXA_AI_OLLAMA_URL</code> til din Ollama-host (base-URL, uden /api/chat).</p>
                <p>For OpenAI-compatible: <code>NODEXA_AI_COMPATIBLE_URL</code> (inklusive /v1 hvis nødvendigt), og <code>NODEXA_AI_COMPATIBLE_KEY</code>.</p>
                <p>Streaming kan styres med Stream AI-svar ovenfor. Hvis svaret ankommer samlet, kontrollér buffering i proxy og PHP/FastCGI. Forbindelsestesten bruger et kort almindeligt svar.</p>
                <p>Efter ændring af .env: kør <code>php artisan config:cache</code>. Brug privat netværk eller HTTPS for eksterne forbindelser.</p>
                <p>Serverværktøjer følger Game Panels rettigheder. Seneste konsollinjer kan analyseres med /console. Ingen adgang til værtsmaskinen, løbende konsolstream, fakturaer eller filændringer. Filuddrag kan indeholde følsomme oplysninger trods automatisk filtrering; aktivér kun med en betroet Ollama-server. Power-handlinger kræver bekræftelse.</p>
                <form method="POST" action="{{ route('admin.ai.test') }}">@csrf<button class="nx-st-btn" type="submit">Test forbindelse</button></form>
            </div>
        </div>
    </div>
</div>
@endsection
