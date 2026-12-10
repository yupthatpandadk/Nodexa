@extends('layouts.admin')

@section('title', 'Countdown & Maintenance')

@section('content-header')
@endsection

@section('content')
@php
    $cdOn = (bool) old('countdown_enabled', $countdownEnabled);
    $mtOn = (bool) old('maintenance_enabled', $maintenanceEnabled);
    $brand = config('app.name', 'Nodexa');
@endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent2">
<link rel="stylesheet" href="{{ asset('css/nodexa-site-access.css') }}?v=1a">

<div class="nx-st nx-sa">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Countdown & Maintenance</span></div>
            <h1>Countdown & Maintenance</h1>
            <p>Styr hvad besøgende ser, mens du og dit team fortsat kan arbejde.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.site-access.update') }}" id="nx-sa-form" data-nx-dirty>
        @csrf
        @method('PATCH')

        <section class="nx-sa-state" id="nx-sa-state" data-state="{{ $mtOn ? 'maintenance' : ($cdOn ? 'countdown' : 'open') }}" aria-live="polite">
            <span class="nx-sa-state-icon"><i class="fa"></i></span>
            <div>
                <small>Besøgende ser lige nu</small>
                <h2 data-state-title></h2>
                <p data-state-text></p>
            </div>
            <a href="{{ url('/') }}" target="_blank" rel="noopener noreferrer" class="nx-st-btn nx-st-btn--sm"><i class="fa fa-external-link"></i> Åbn hjemmesiden</a>
        </section>
        <p class="nx-st-note" style="margin:-8px 0 18px"><i class="fa fa-info-circle"></i> Viser status efter dine ændringer. Intet ændres for besøgende, før du gemmer.</p>

        <div class="nx-st-cols">
            <div class="nx-st-stack">
                {{-- Maintenance --}}
                <section class="nx-st-card nx-sa-mode" data-mode="maintenance">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon nx-sa-icon--mt"><i class="fa fa-wrench"></i></span>
                        <div><h2>Maintenance</h2><p>Lukker hjemmesiden og kontrolpanelet for almindelige besøgende.</p></div>
                        <span class="nx-st-badge" data-mode-badge></span>
                    </div>
                    <div class="nx-st-card-body">
                        <label class="nx-st-switch">
                            <span><strong>Vis maintenance-side</strong><small>Brugere med <code>site_access.bypass_maintenance</code> kan stadig bruge hele siden.</small></span>
                            <input type="hidden" name="maintenance_enabled" value="0">
                            <input type="checkbox" name="maintenance_enabled" value="1" id="nx-mt-on" @checked($mtOn)>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                        <div class="nx-st-field" style="margin-top:16px">
                            <label for="nx-mt-title">Titel <span class="nx-st-opt" data-count-for="nx-mt-title"></span></label>
                            <input id="nx-mt-title" type="text" name="maintenance_title" maxlength="120" required value="{{ old('maintenance_title', $maintenanceTitle) }}" data-preview="maintenance-title">
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="nx-mt-message">Besked <span class="nx-st-opt" data-count-for="nx-mt-message"></span></label>
                            <textarea id="nx-mt-message" name="maintenance_message" rows="3" maxlength="500" required style="min-height:96px" data-preview="maintenance-message">{{ old('maintenance_message', $maintenanceMessage) }}</textarea>
                        </div>
                    </div>
                </section>

                {{-- Countdown --}}
                <section class="nx-st-card nx-sa-mode" data-mode="countdown">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon nx-sa-icon--cd"><i class="fa fa-hourglass-half"></i></span>
                        <div><h2>Countdown</h2><p>En nedtællingsside, fx før en lancering.</p></div>
                        <span class="nx-st-badge" data-mode-badge></span>
                    </div>
                    <div class="nx-st-card-body">
                        <label class="nx-st-switch">
                            <span><strong>Vis countdown-side</strong><small>Brugere med <code>site_access.bypass_countdown</code> går direkte igennem.</small></span>
                            <input type="hidden" name="countdown_enabled" value="0">
                            <input type="checkbox" name="countdown_enabled" value="1" id="nx-cd-on" @checked($cdOn)>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                        <div class="nx-st-field" style="margin-top:16px">
                            <label for="nx-cd-title">Titel <span class="nx-st-opt" data-count-for="nx-cd-title"></span></label>
                            <input id="nx-cd-title" type="text" name="countdown_title" maxlength="120" required value="{{ old('countdown_title', $countdownTitle) }}" data-preview="countdown-title">
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="nx-cd-message">Besked <span class="nx-st-opt" data-count-for="nx-cd-message"></span></label>
                            <textarea id="nx-cd-message" name="countdown_message" rows="3" maxlength="500" required style="min-height:96px" data-preview="countdown-message">{{ old('countdown_message', $countdownMessage) }}</textarea>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="nx-cd-target">Sluttidspunkt <span class="nx-st-opt">{{ $timezone }}</span></label>
                            <div class="nx-st-secret">
                                <input id="nx-cd-target" type="datetime-local" name="countdown_target" value="{{ old('countdown_target', $countdownTarget) }}">
                                <button type="button" class="nx-st-btn nx-st-btn--icon" id="nx-cd-clear" aria-label="Fjern sluttidspunkt"><i class="fa fa-times"></i></button>
                            </div>
                            <div class="nx-sa-quick" aria-label="Hurtigvalg">
                                <button type="button" class="nx-st-btn nx-st-btn--sm" data-add="60">+1 time</button>
                                <button type="button" class="nx-st-btn nx-st-btn--sm" data-add="1440">+1 dag</button>
                                <button type="button" class="nx-st-btn nx-st-btn--sm" data-add="10080">+1 uge</button>
                                <button type="button" class="nx-st-btn nx-st-btn--sm" data-add="43200">+30 dage</button>
                            </div>
                            <p class="nx-st-hint" id="nx-cd-hint"></p>
                        </div>
                    </div>
                </section>

                <div class="nx-st-alert nx-st-alert--info" style="margin:0">
                    <i class="fa fa-shield"></i>
                    <p><strong>Du bliver aldrig låst ude.</strong> Er begge slået til, vises Maintenance. Login og Admin Area er altid tilgængelige.</p>
                </div>
            </div>

            {{-- Preview --}}
            <div class="nx-st-stack nx-sa-side">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-eye"></i></span>
                        <div><h2>Forhåndsvisning</h2><p>Sådan ser siden ud for besøgende.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-seg nx-st-seg--block" role="radiogroup" aria-label="Vis forhåndsvisning af" style="margin-bottom:12px">
                            <label><input type="radio" name="nx-sa-preview" value="maintenance" @checked($mtOn || !$cdOn)><span><i class="fa fa-wrench"></i> Maintenance</span></label>
                            <label><input type="radio" name="nx-sa-preview" value="countdown" @checked(!$mtOn && $cdOn)><span><i class="fa fa-hourglass-half"></i> Countdown</span></label>
                        </div>
                        <div class="nx-sa-screen" id="nx-sa-screen" data-show="{{ !$mtOn && $cdOn ? 'countdown' : 'maintenance' }}">
                            <div class="nx-sa-screen-bar"><i></i><i></i><i></i><span>{{ parse_url(url('/'), PHP_URL_HOST) }}</span></div>
                            <div class="nx-sa-screen-body">
                                <div class="nx-sa-screen-brand"><b>{{ mb_substr($brand, 0, 1) }}</b>{{ $brand }}</div>
                                <div class="nx-sa-screen-badge" data-for="maintenance"><i class="fa fa-wrench"></i> Vedligeholdelse</div>
                                <div class="nx-sa-screen-badge" data-for="countdown"><i class="fa fa-hourglass-half"></i> Snart klar</div>
                                <h3 data-out="title"></h3>
                                <p data-out="message"></p>
                                <div class="nx-sa-clock" data-for="countdown" id="nx-sa-clock">
                                    <div><strong data-unit="d">00</strong><small>dage</small></div>
                                    <div><strong data-unit="h">00</strong><small>timer</small></div>
                                    <div><strong data-unit="m">00</strong><small>min</small></div>
                                    <div><strong data-unit="s">00</strong><small>sek</small></div>
                                </div>
                                <div class="nx-sa-screen-dots" data-for="maintenance"><span></span><span></span><span></span></div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Træder i kraft med det samme, uden genstart.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem ændringer</button></div>
        </div>
    </form>
</div>

<script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
<script>
(function () {
    var form = document.getElementById('nx-sa-form');
    var mt = document.getElementById('nx-mt-on'), cd = document.getElementById('nx-cd-on');
    var target = document.getElementById('nx-cd-target'), hint = document.getElementById('nx-cd-hint');
    var state = document.getElementById('nx-sa-state'), screen = document.getElementById('nx-sa-screen');
    var tzOffset = {{ (int) $tzOffset }};
    var fields = { 'maintenance-title': 'nx-mt-title', 'maintenance-message': 'nx-mt-message', 'countdown-title': 'nx-cd-title', 'countdown-message': 'nx-cd-message' };
    var pad = function (n) { return String(n).padStart(2, '0'); };

    // datetime-local value (panel timezone) -> epoch ms, and back.
    function targetMs() {
        var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(target.value || '');
        if (!m) return null;
        return Date.UTC(+m[1], m[2] - 1, +m[3], +m[4], +m[5]) - tzOffset * 60000;
    }
    function setTarget(ms) {
        var d = new Date(ms + tzOffset * 60000);
        target.value = d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()) + 'T' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
        form.dispatchEvent(new Event('nx:dirty'));
        sync();
    }
    function fmtLeft(ms) {
        var mins = Math.round(ms / 60000), d = Math.floor(mins / 1440), h = Math.floor(mins % 1440 / 60), m = mins % 60;
        return (d ? d + ' d ' : '') + (d || h ? h + ' t ' : '') + m + ' min';
    }

    function sync() {
        var now = Date.now(), t = targetMs(), past = t !== null && t <= now;
        // State banner
        var s = mt.checked ? 'maintenance' : (cd.checked ? 'countdown' : 'open');
        state.setAttribute('data-state', s);
        var copy = {
            open: ['Hjemmesiden er åben', 'Alle kan bruge hjemmesiden og kontrolpanelet som normalt.', 'fa-check'],
            maintenance: ['Maintenance-siden', 'Kun brugere med bypass-rettighed kommer ind.' + (cd.checked ? ' Countdown er også slået til, men Maintenance vises først.' : ''), 'fa-wrench'],
            countdown: ['Countdown-siden', t === null ? 'Uden nedtællingstal (intet sluttidspunkt).' : (past ? 'Sluttidspunktet er passeret, så nedtællingen står på 0.' : 'Åbner om ' + fmtLeft(t - now) + '.'), 'fa-hourglass-half']
        }[s];
        state.querySelector('[data-state-title]').textContent = copy[0];
        state.querySelector('[data-state-text]').textContent = copy[1];
        state.querySelector('.nx-sa-state-icon i').className = 'fa ' + copy[2];

        // Card badges
        document.querySelectorAll('.nx-sa-mode').forEach(function (card) {
            var mode = card.getAttribute('data-mode'), on = mode === 'maintenance' ? mt.checked : cd.checked;
            var shown = on && (mode === 'maintenance' || !mt.checked);
            var badge = card.querySelector('[data-mode-badge]');
            badge.className = 'nx-st-badge ' + (shown ? 'nx-st-badge--accent' : (on ? 'nx-st-badge--warn' : ''));
            badge.innerHTML = shown ? '<i class="fa fa-circle"></i> Vises' : (on ? 'Tilsidesat' : 'Fra');
            card.classList.toggle('is-on', on);
        });

        // Countdown hint
        hint.className = 'nx-st-hint' + (past ? ' nx-sa-warn' : '');
        hint.innerHTML = t === null ? 'Tomt felt = siden vises uden nedtællingstal.'
            : past ? '<i class="fa fa-exclamation-triangle"></i> Tidspunktet er passeret. Vælg et nyt eller fjern det.'
            : 'Åbner om ' + fmtLeft(t - now) + '.';

        // Preview text
        var show = screen.getAttribute('data-show');
        var title = document.getElementById(fields[show + '-title']).value.trim();
        var msg = document.getElementById(fields[show + '-message']).value.trim();
        screen.querySelector('[data-out=title]').textContent = title || 'Titel';
        screen.querySelector('[data-out=message]').textContent = msg || 'Besked';
        tick();

        // Counters
        document.querySelectorAll('[data-count-for]').forEach(function (el) {
            var input = document.getElementById(el.getAttribute('data-count-for'));
            el.textContent = input.value.length + '/' + input.maxLength;
        });
    }

    function tick() {
        var t = targetMs(), left = t === null ? 0 : Math.max(0, t - Date.now()), sec = Math.floor(left / 1000);
        var units = { d: Math.floor(sec / 86400), h: Math.floor(sec % 86400 / 3600), m: Math.floor(sec % 3600 / 60), s: sec % 60 };
        Object.keys(units).forEach(function (k) { screen.querySelector('[data-unit="' + k + '"]').textContent = pad(units[k]); });
        screen.querySelector('#nx-sa-clock').classList.toggle('is-empty', t === null);
    }

    document.querySelectorAll('input[name="nx-sa-preview"]').forEach(function (r) {
        r.addEventListener('change', function () { screen.setAttribute('data-show', r.value); sync(); });
    });
    document.querySelectorAll('[data-add]').forEach(function (b) {
        b.addEventListener('click', function () {
            var base = targetMs(); if (base === null || base < Date.now()) base = Date.now();
            setTarget(Math.ceil((base + (+b.getAttribute('data-add')) * 60000) / 60000) * 60000);
        });
    });
    document.getElementById('nx-cd-clear').addEventListener('click', function () { target.value = ''; form.dispatchEvent(new Event('nx:dirty')); sync(); });
    // Follow the edited mode in the preview.
    [[mt, 'maintenance'], [cd, 'countdown']].forEach(function (pair) {
        pair[0].addEventListener('change', function () {
            if (pair[0].checked) { document.querySelector('input[name="nx-sa-preview"][value="' + pair[1] + '"]').checked = true; screen.setAttribute('data-show', pair[1]); }
        });
    });
    form.addEventListener('input', sync);
    form.addEventListener('change', sync);
    form.addEventListener('submit', function (e) {
        if (mt.checked && !{{ $maintenanceEnabled ? 'true' : 'false' }} && !confirm('Slå maintenance til nu? Almindelige besøgende kan ikke bruge siden, før du slår det fra igen.')) e.preventDefault();
    });
    sync();
    setInterval(tick, 1000);
})();
</script>
@endsection
