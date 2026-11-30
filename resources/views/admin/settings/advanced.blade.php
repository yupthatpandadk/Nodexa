@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'advanced'])

@section('title')
    Avanceret
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $captchaOn = (string) old('recaptcha:enabled', config('recaptcha.enabled') ? 'true' : 'false');
    $captchaOn = in_array($captchaOn, ['true', '1'], true);
    $allocOn = (string) old('pterodactyl:client_features:allocations:enabled', config('pterodactyl.client_features.allocations.enabled') ? 'true' : 'false');
    $allocOn = in_array($allocOn, ['true', '1'], true);
@endphp
<div class="nx-st">
    @yield('settings::nav')


    <form action="{{ route('admin.settings.advanced') }}" method="POST" data-nx-dirty class="nx-st-stack">
        @csrf
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-user-secret"></i></span>
                <div><h2>reCAPTCHA</h2><p>Beskytter login og nulstilling af adgangskode mod bots.</p></div>
                @if($captchaOn)<span class="nx-st-badge nx-st-badge--good"><i class="fa fa-check"></i> Aktiv</span>@else<span class="nx-st-badge"><i class="fa fa-pause"></i> Slået fra</span>@endif
            </div>
            <div class="nx-st-card-body">
                <label class="nx-st-switch">
                    <span><strong>Brug reCAPTCHA</strong><small>Laver et usynligt tjek og viser kun en udfordring, hvis det er nødvendigt.</small></span>
                    <input type="hidden" name="recaptcha:enabled" value="false">
                    <input type="checkbox" name="recaptcha:enabled" value="true" @checked($captchaOn)>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
                <div class="nx-st-grid" style="margin-top:18px">
                    <div class="nx-st-field">
                        <label for="nx-site-key">Site key</label>
                        <input id="nx-site-key" class="nx-st-mono" type="text" required name="recaptcha:website_key" value="{{ old('recaptcha:website_key', config('recaptcha.website_key')) }}" autocomplete="off" spellcheck="false">
                        <p class="nx-st-hint">Offentlig nøgle, der vises på siden.</p>
                    </div>
                    <div class="nx-st-field">
                        <label for="nx-secret-key">Secret key</label>
                        <div class="nx-st-secret">
                            <input id="nx-secret-key" class="nx-st-mono" type="password" required name="recaptcha:secret_key" value="{{ old('recaptcha:secret_key', config('recaptcha.secret_key')) }}" autocomplete="off" spellcheck="false">
                            <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="nx-secret-key" aria-label="Vis eller skjul nøglen" aria-pressed="false"><i class="fa fa-eye"></i></button>
                        </div>
                        <p class="nx-st-hint">Bruges mellem din server og Google. Del den aldrig.</p>
                    </div>
                </div>
                @if($showRecaptchaWarning)
                    <div class="nx-st-alert nx-st-alert--warn" style="margin:18px 0 0">
                        <i class="fa fa-exclamation-triangle"></i>
                        <p><strong>Du bruger de nøgler, der fulgte med panelet.</strong> Lav dine egne usynlige reCAPTCHA-nøgler til dit domæne på <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener noreferrer">Google reCAPTCHA</a> for bedre sikkerhed.</p>
                    </div>
                @endif
            </div>
        </section>

        <div class="nx-st-cols nx-st-cols--even">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-plug"></i></span>
                    <div><h2>Forbindelser til nodes</h2><p>Hvor længe panelet venter på Wings.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-grid">
                        <div class="nx-st-field">
                            <label for="nx-connect-timeout">Forbindelse <span class="nx-st-opt">sekunder</span></label>
                            <input id="nx-connect-timeout" type="number" min="1" required name="pterodactyl:guzzle:connect_timeout" value="{{ old('pterodactyl:guzzle:connect_timeout', config('pterodactyl.guzzle.connect_timeout')) }}">
                            <p class="nx-st-hint">Tid til at åbne forbindelsen.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="nx-request-timeout">Forespørgsel <span class="nx-st-opt">sekunder</span></label>
                            <input id="nx-request-timeout" type="number" min="1" required name="pterodactyl:guzzle:timeout" value="{{ old('pterodactyl:guzzle:timeout', config('pterodactyl.guzzle.timeout')) }}">
                            <p class="nx-st-hint">Tid til at få svar tilbage.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-random"></i></span>
                    <div><h2>Automatiske porte</h2><p>Lad kunder selv tilføje porte til deres server.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <label class="nx-st-switch">
                        <span><strong>Tillad automatiske porte</strong><small>Kunder kan oprette nye allocations i kontrolpanelet.</small></span>
                        <input type="hidden" name="pterodactyl:client_features:allocations:enabled" value="false">
                        <input type="checkbox" name="pterodactyl:client_features:allocations:enabled" value="true" id="nx-alloc-toggle" @checked($allocOn)>
                        <span class="nx-st-toggle" aria-hidden="true"></span>
                    </label>
                    <div class="nx-st-grid" style="margin-top:16px" id="nx-alloc-range">
                        <div class="nx-st-field">
                            <label for="nx-port-start">Første port</label>
                            <input id="nx-port-start" type="number" min="1024" max="65535" name="pterodactyl:client_features:allocations:range_start" value="{{ old('pterodactyl:client_features:allocations:range_start', config('pterodactyl.client_features.allocations.range_start')) }}">
                        </div>
                        <div class="nx-st-field">
                            <label for="nx-port-end">Sidste port</label>
                            <input id="nx-port-end" type="number" min="1024" max="65535" name="pterodactyl:client_features:allocations:range_end" value="{{ old('pterodactyl:client_features:allocations:range_end', config('pterodactyl.client_features.allocations.range_end')) }}">
                        </div>
                        <p class="nx-st-hint nx-st-span" id="nx-port-count"></p>
                    </div>
                </div>
            </section>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt</span></p>
            <div class="nx-st-actions"><button type="submit" name="_method" value="PATCH" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem ændringer</button></div>
        </div>
    </form>
</div>

<script>
(function () {
    var toggle = document.getElementById('nx-alloc-toggle');
    var range = document.getElementById('nx-alloc-range');
    var start = document.getElementById('nx-port-start');
    var end = document.getElementById('nx-port-end');
    var count = document.getElementById('nx-port-count');
    if (!toggle || !range) return;
    function sync() {
        range.style.opacity = toggle.checked ? '1' : '.5';
        start.required = end.required = toggle.checked;
        var a = parseInt(start.value, 10), b = parseInt(end.value, 10);
        count.textContent = (a && b && b >= a) ? (b - a + 1).toLocaleString('da-DK') + ' porte kan tildeles automatisk.' : 'Sidste port skal være større end første port.';
    }
    [toggle, start, end].forEach(function (el) { el.addEventListener('input', sync); el.addEventListener('change', sync); });
    sync();
})();
</script>
@endsection
