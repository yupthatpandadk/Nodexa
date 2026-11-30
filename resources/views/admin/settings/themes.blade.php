@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'themes'])

@section('title', 'Temaer')

@section('content-header')
@endsection

@section('content')
@php
    $selectedTheme = old('theme', $themeState['selected']);
    $preview = $presets[$selectedTheme] ?? $themeState['colors'];
    if (! empty($themeState['accent']) && ! in_array($selectedTheme, \Pterodactyl\Services\Nodexa\ThemeService::SEASONAL, true)) {
        $preview = \Pterodactyl\Services\Nodexa\ThemeService::withAccent($preview, $themeState['accent']);
    }
    $seasonal = ['halloween', 'christmas'];
    $selectedFront = old('frontend_theme', $frontendSelected);
@endphp
<div class="nx-st">
    @yield('settings::nav')

    <form method="POST" action="{{ route('admin.settings.themes.frontend.update') }}" data-nx-dirty>
        @csrf
        @method('PATCH')
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-desktop"></i></span>
                <div><h2>Forsidens layout</h2><p>Bestemmer opbygningen af hjemmesiden. Kontrolpanel, admin, ordrer og data ændres ikke.</p></div>
                <span class="nx-st-badge nx-st-badge--good"><i class="fa fa-circle"></i> {{ $frontendPresets[$frontendSelected]['name'] }}</span>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-layouts">
                    @foreach($frontendPresets as $key => $preset)
                        <label class="nx-st-pick">
                            <input type="radio" name="frontend_theme" value="{{ $key }}" @checked($selectedFront === $key)>
                            <div class="nx-st-pick-card">
                                <div class="nx-st-wire" data-v="{{ $key }}" aria-hidden="true"
                                     style="--w-bg:{{ $preset['background'] }};--w-sf:{{ $preset['surface'] }};--w-ac:{{ $preset['accent'] }};--w-se:{{ $preset['secondary'] }}">
                                    <div class="nx-st-wire-nav"><b></b><i></i><i></i><i></i><u></u></div>
                                    <div class="nx-st-wire-hero">
                                        <div class="nx-st-wire-copy"><s></s><b></b><b></b><i></i><u></u></div>
                                        <div class="nx-st-wire-card"></div>
                                    </div>
                                    {{-- Live page; shown only if the browser may frame it, else the drawing stays. --}}
                                    <iframe class="nx-front-real-preview" title="Forhåndsvisning af {{ $preset['name'] }}"
                                            data-src="{{ route('store.home', ['frontend_theme_preview' => $key]) }}"
                                            tabindex="-1" referrerpolicy="same-origin"></iframe>
                                </div>
                                <div class="nx-st-pick-meta">
                                    <strong>{{ $preset['name'] }}</strong>
                                    <span class="nx-st-pick-check"><i class="fa fa-check"></i></span>
                                </div>
                                <p class="nx-st-pick-desc">{{ $preset['description'] }}</p>
                                <div class="nx-st-pick-foot">
                                    @if($key === $frontendSelected)<span class="nx-st-badge nx-st-badge--good">Aktivt</span>@elseif($key === 'classic')<span class="nx-st-badge">Original</span>@else<span></span>@endif
                                    <a target="_blank" rel="noopener noreferrer" href="{{ route('store.home', ['frontend_theme_preview' => $key]) }}"><i class="fa fa-external-link"></i> Se live</a>
                                </div>
                            </div>
                        </label>
                    @endforeach
                </div>
                <p class="nx-st-note"><i class="fa fa-info-circle"></i> Latch-, Xlumia-, Horizon- og DinoNode-stil er selvstændige Nodexa-design inspireret af hostingbranchen, ikke de originale betalte templates.</p>
            </div>
            <div class="nx-st-card-foot">
                <p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Nyt layout valgt. Husk at gemme">Du kan altid skifte tilbage til Nodexa Original.</span></p>
                <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem layout</button>
            </div>
        </section>
    </form>

    <form method="POST" action="{{ route('admin.settings.themes.update') }}" data-nx-dirty style="margin-top:18px">
        @csrf
        @method('PATCH')
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-paint-brush"></i></span>
                <div><h2>Farvetema</h2><p>Gælder hjemmesiden, Client Area og Admin Area. Skifter uden genstart.</p></div>
                <span class="nx-st-badge nx-st-badge--accent">Vist nu: {{ $presets[$themeState['active']]['name'] }}{{ $themeState['accent'] ? ' + egen farve' : '' }}</span>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-palette-hero" id="nxThemePreview"
                     style="--p-accent:{{ $preview['accent'] }};--p-secondary:{{ $preview['secondary'] }};--p-bg:{{ $preview['bg'] }};--p-card:{{ $preview['card'] }};--p-border:{{ $preview['border'] }}">
                    <div>
                        <small>FORHÅNDSVISNING</small>
                        <h3 id="nxThemePreviewName">{{ $preview['name'] }}</h3>
                        <p>Andre besøgende ser først det nye tema, når du har gemt.</p>
                    </div>
                    <div class="nx-st-palette-demo" aria-hidden="true">
                        <div class="nx-st-palette-demo-top"><span><b>{{ mb_substr(config('app.name', 'N'), 0, 1) }}</b>{{ config('app.name', 'Nodexa') }}</span><span>● ● ●</span></div>
                        <i></i><i></i>
                        <u>Start server</u>
                    </div>
                </div>

                @foreach([['Farvetemaer', array_diff(array_keys($presets), $seasonal)], ['Sæsontemaer', $seasonal]] as [$heading, $keys])
                    <p class="nx-st-subhead" @if(!$loop->first) style="margin-top:22px" @endif>{{ $heading }}</p>
                    <div class="nx-st-palettes">
                        @foreach($keys as $key)
                            @continue(!isset($presets[$key]))
                            @php $theme = $presets[$key]; @endphp
                            <label class="nx-st-pick">
                                <input type="radio" name="theme" value="{{ $key }}" data-palette='@json($theme)' @checked($selectedTheme === $key)>
                                <div class="nx-st-pick-card">
                                    <div class="nx-st-swatch" style="background:{{ $theme['bg'] }};border:1px solid {{ $theme['border'] }}">
                                        <i style="background:{{ $theme['accent'] }}"></i><i style="background:{{ $theme['secondary'] }}"></i><i style="background:{{ $theme['success'] }}"></i>
                                    </div>
                                    <div class="nx-st-pick-meta"><strong>{{ $theme['name'] }}</strong><span class="nx-st-pick-check"><i class="fa fa-check"></i></span></div>
                                    <p class="nx-st-pick-desc">{{ $theme['description'] }}</p>
                                </div>
                            </label>
                        @endforeach
                    </div>
                @endforeach

                @php
                    $customOn = (bool) old('accent_custom', $themeState['accent'] !== null);
                    $customHex = old('accent', $themeState['accent'] ?? $preview['accent']);
                    $suggest = ['#F97316' => 'Orange', '#EF4444' => 'Rød', '#EC4899' => 'Pink', '#A855F7' => 'Lilla', '#6366F1' => 'Indigo', '#3B82F6' => 'Blå', '#06B6D4' => 'Cyan', '#14B8A6' => 'Turkis', '#22C55E' => 'Grøn', '#84CC16' => 'Lime', '#EAB308' => 'Gul', '#F43F5E' => 'Rosa'];
                @endphp
                <p class="nx-st-subhead" style="margin-top:22px">Egen farve</p>
                <div class="nx-st-accent" id="nxAccent">
                    <label class="nx-st-switch">
                        <span><strong>Brug min egen accentfarve</strong><small>Erstatter temaets farve på knapper, faner, links og markeringer. Baggrunden følger stadig det valgte tema.</small></span>
                        <input type="hidden" name="accent_custom" value="0">
                        <input type="checkbox" name="accent_custom" value="1" id="nxAccentOn" @checked($customOn)>
                        <span class="nx-st-toggle" aria-hidden="true"></span>
                    </label>
                    <div class="nx-st-accent-body" id="nxAccentBody" @if(!$customOn) hidden @endif>
                        <div class="nx-st-accent-swatches" role="group" aria-label="Forslag">
                            @foreach($suggest as $hex => $label)
                                <button type="button" class="nx-st-accent-sw" style="--c:{{ $hex }}" data-hex="{{ $hex }}" title="{{ $label }}" aria-label="{{ $label }}"></button>
                            @endforeach
                        </div>
                        <div class="nx-st-accent-pick">
                            <label class="nx-st-accent-color" title="Vælg en vilkårlig farve">
                                <input type="color" id="nxAccentColor" value="{{ strtolower($customHex) }}" aria-label="Vælg farve">
                                <i class="fa fa-eyedropper"></i>
                            </label>
                            <div class="nx-st-input-icon" style="flex:1">
                                <i class="fa fa-hashtag"></i>
                                <input type="text" name="accent" id="nxAccentHex" value="{{ $customHex }}" maxlength="7" pattern="#[0-9A-Fa-f]{6}" spellcheck="false" autocomplete="off" class="nx-st-mono" aria-label="Hex-farve">
                            </div>
                        </div>
                        <div class="nx-st-accent-demo" aria-hidden="true">
                            <span class="nx-st-accent-btn">Gem ændringer</span>
                            <span class="nx-st-accent-chip"><i class="fa fa-check"></i> Aktiv</span>
                            <span class="nx-st-accent-link">Et link</span>
                            <span class="nx-st-accent-bar"><i></i></span>
                        </div>
                        <p class="nx-st-hint">Teksten på knapper skifter selv mellem lys og mørk, så den altid kan læses. Halloween og Jul bruger stadig deres egne farver.</p>
                    </div>
                </div>

                <p class="nx-st-subhead" style="margin-top:22px">Sæson</p>
                <label class="nx-st-switch">
                    <span><strong>Automatisk sæsontema</strong><small>Halloween i oktober og jul i december. Resten af året bruges dit valgte farvetema.</small></span>
                    <input type="hidden" name="automatic" value="0">
                    <input type="checkbox" name="automatic" value="1" @checked(old('automatic', $themeState['automatic']))>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
                <label class="nx-st-switch">
                    <span><strong><i class="fa fa-snowflake-o"></i> Faldende sne</strong><small>Animerede snefnug, når juletemaet er aktivt. Liggende sne vises altid i juletemaet.</small></span>
                    <input type="hidden" name="snowfall" value="0">
                    <input type="checkbox" name="snowfall" value="1" @checked(old('snowfall', $themeState['snowfall']))>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
            </div>
            <div class="nx-st-card-foot">
                <p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Tema ændret. Husk at gemme">Aktuelt vist: {{ $presets[$themeState['active']]['name'] }}</span></p>
                <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem tema</button>
            </div>
        </section>
    </form>
</div>

<script>
(function () {
    var on = document.getElementById('nxAccentOn'), body = document.getElementById('nxAccentBody');
    var color = document.getElementById('nxAccentColor'), hex = document.getElementById('nxAccentHex');
    var box = document.getElementById('nxAccent'), preview = document.getElementById('nxThemePreview');
    if (!on) return;
    var valid = function (v) { return /^#[0-9a-fA-F]{6}$/.test(v); };
    function onColor(v) {
        var c = [1, 3, 5].map(function (i) { var x = parseInt(v.substr(i, 2), 16) / 255; return x <= .03928 ? x / 12.92 : Math.pow((x + .055) / 1.055, 2.4); });
        return (.2126 * c[0] + .7152 * c[1] + .0722 * c[2]) > .18 ? '#0B0B0D' : '#FFFFFF';
    }
    function mixWhite(v, w) {
        return '#' + [1, 3, 5].map(function (i) { var x = parseInt(v.substr(i, 2), 16); return ('0' + Math.round(x * (1 - w) + 255 * w).toString(16)).slice(-2); }).join('');
    }
    function apply(v, from) {
        if (!valid(v)) { hex.classList.add('is-bad'); return; }
        hex.classList.remove('is-bad');
        v = v.toUpperCase();
        if (from !== 'hex') hex.value = v;
        if (from !== 'color') color.value = v.toLowerCase();
        box.style.setProperty('--pick', v);
        box.style.setProperty('--pick-on', onColor(v));
        if (on.checked && preview) { preview.style.setProperty('--p-accent', v); preview.style.setProperty('--p-secondary', mixWhite(v, .25)); }
        document.querySelectorAll('.nx-st-accent-sw').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-hex') === v); });
    }
    on.addEventListener('change', function () {
        body.hidden = !on.checked;
        if (on.checked) { apply(hex.value); }
        else { var picked = document.querySelector('input[name="theme"]:checked'); if (picked) picked.dispatchEvent(new Event('change')); }
    });
    color.addEventListener('input', function () { apply(color.value, 'color'); hex.dispatchEvent(new Event('change', { bubbles: true })); });
    hex.addEventListener('input', function () { var v = hex.value.trim(); if (v && v[0] !== '#') { v = '#' + v; } apply(v, 'hex'); });
    hex.addEventListener('blur', function () { var v = hex.value.trim(); if (v && v[0] !== '#') v = '#' + v; if (valid(v)) hex.value = v.toUpperCase(); });
    document.querySelectorAll('.nx-st-accent-sw').forEach(function (b) {
        b.addEventListener('click', function () { apply(b.getAttribute('data-hex')); hex.dispatchEvent(new Event('change', { bubbles: true })); });
    });
    document.querySelectorAll('input[name="theme"]').forEach(function (r) {
        r.addEventListener('change', function () { if (on.checked) setTimeout(function () { apply(hex.value); }, 0); });
    });
    apply(hex.value);
})();
(function () {
    // Load live previews lazily; keep the drawn layout if framing is blocked.
    var frames = document.querySelectorAll('iframe.nx-front-real-preview[data-src]');
    function fit(frame) { var w = frame.parentNode.clientWidth; if (w) frame.style.transform = 'scale(' + (w / 1200) + ')'; }
    frames.forEach(function (frame) {
        frame.addEventListener('load', function () {
            var ok = false;
            try { ok = !!(frame.contentDocument && frame.contentDocument.body && frame.contentDocument.body.children.length); } catch (e) { ok = false; }
            if (ok) { fit(frame); frame.parentNode.classList.add('is-live'); } else { frame.remove(); }
        });
    });
    var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) { if (entry.isIntersecting) { entry.target.src = entry.target.getAttribute('data-src'); entry.target.removeAttribute('data-src'); io.unobserve(entry.target); } });
    }, { rootMargin: '200px' }) : null;
    frames.forEach(function (frame) { if (io) io.observe(frame); else frame.src = frame.getAttribute('data-src'); });
    window.addEventListener('resize', function () { document.querySelectorAll('.nx-st-wire.is-live iframe').forEach(fit); });
})();
(function () {
    var preview = document.getElementById('nxThemePreview');
    var title = document.getElementById('nxThemePreviewName');
    if (!preview || !title) return;
    document.querySelectorAll('input[name="theme"]').forEach(function (option) {
        option.addEventListener('change', function () {
            if (!option.checked) return;
            var colors;
            try { colors = JSON.parse(option.getAttribute('data-palette')); } catch (error) { return; }
            ['accent', 'secondary', 'bg', 'card', 'border'].forEach(function (key) {
                preview.style.setProperty('--p-' + key, colors[key]);
            });
            title.textContent = colors.name;
        });
    });
})();
</script>
@endsection
