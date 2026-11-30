@extends('layouts.admin')

@section('title', 'Update Center')

@section('scripts')
    @parent
    <link rel="stylesheet" href="{{ asset('css/nodexa-update-center.css') }}?v=2a">
@endsection

@section('content-header')
    <h1>Update Center <small>Hold Nodexa opdateret</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Update Center</li>
    </ol>
@endsection

@section('content')
@php
    $updateAvailable = $latest && ($installed === 'dev' || version_compare($latest, $installed, '>'));
    $retryIncomplete = $canUpdate && $updateFailed && !$updateAvailable;
    $showProgress = $running || $updateFailed;
    $progressDetails = is_array($lastProgress ?? null) ? $lastProgress : [];
    $progressValue = max(0, min(100, (int) ($progressDetails['percent'] ?? ($running ? 1 : 0))));
    $progressStep = (string) ($progressDetails['step'] ?? ($running ? 'Forbereder opdatering…' : 'Tidligere opdatering blev afbrudt.'));
    if ($updateFailed && in_array($progressDetails['status'] ?? '', ['queued', 'running'], true)) {
        $progressStep = 'Opdateringen blev afbrudt. Kontrollér loggen.';
    }
    $stateType = $running ? 'running' : ($updateFailed ? 'error' : ($updateAvailable ? 'available' : ($latest ? 'success' : 'unknown')));
    $stateLabel = $running ? 'Opdaterer' : ($updateFailed ? 'Opdatering fejlede' : ($updateAvailable ? 'Ny version' : ($latest ? 'Opdateret' : 'Ukendt status')));
    $lastReleases = array_slice($releases, 0, 10);
@endphp

<div class="nx-updates nx-uc nx-uc--{{ $stateType }}">
    @if(session('success'))
        <div class="nx-uc-notice nx-uc-notice--good" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i><div>{{ session('success') }}</div></div>
    @endif
    @if(session('error'))
        <div class="nx-uc-notice nx-uc-notice--bad" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div>{{ session('error') }}</div></div>
    @endif

    {{-- Hero: the one thing that matters on this page --}}
    <section class="nx-uc-hero" aria-labelledby="nx-uc-title">
        <div class="nx-uc-hero-main">
            <span class="nx-uc-hero-icon" aria-hidden="true">
                @if($running)<i class="fa fa-refresh fa-spin"></i>
                @elseif($updateFailed)<i class="fa fa-exclamation"></i>
                @elseif($updateAvailable)<i class="fa fa-arrow-down"></i>
                @elseif($latest)<i class="fa fa-check"></i>
                @else<i class="fa fa-question"></i>
                @endif
            </span>
            <div class="nx-uc-hero-copy">
                <span id="nodexa-update-status" class="nx-updates__state nx-updates__state--{{ $stateType }}" role="status">{{ $stateLabel }}</span>
                <h2 id="nx-uc-title">
                    @if($running) Nodexa opdateres
                    @elseif($updateFailed) Seneste opdatering fejlede
                    @elseif($updateAvailable) Nodexa {{ $latest }} er klar
                    @elseif($latest) Du kører den nyeste version
                    @else Versionsstatus er ukendt
                    @endif
                </h2>
                <p>
                    @if($running)
                        Opdateringen kører på serveren. Panelet kan kortvarigt være i vedligeholdelse. Behold siden åben.
                    @elseif($updateFailed)
                        Den forrige opdatering blev ikke gennemført. Se loggen, og prøv igen.
                    @elseif($updateAvailable)
                        {{ $lastReleases[0]['title'] ?? 'En nyere udgave er klar fra GitHub.' }}
                    @elseif($latest)
                        Der er ingen nyere version på kanalen <b>main</b>.
                    @else
                        Forbindelsen til GitHub kunne ikke bekræftes lige nu.
                    @endif
                </p>
            </div>
        </div>

        <div class="nx-uc-hero-side">
            <div class="nx-uc-versions" aria-label="Versioner">
                <div><small>Installeret</small><b>{{ $installed }}</b></div>
                <span class="nx-uc-versions-arrow" aria-hidden="true">{!! $updateAvailable ? '&rarr;' : '=' !!}</span>
                <div class="{{ $updateAvailable ? 'is-new' : '' }}"><small>Nyeste</small><b>{{ $latest ?: '—' }}</b></div>
            </div>
            <div class="nx-updates__actions nx-uc-actions">
                <form method="POST" id="nodexa-update-form" action="{{ route('admin.updates.install') }}" onsubmit="return confirm('Vil du installere den nyeste Nodexa-version fra GitHub?');">
                    @csrf
                    <button type="submit" class="nx-uc-btn nx-uc-btn--primary" {{ $canUpdate ? '' : 'disabled' }}>
                        <i class="fa {{ $running ? 'fa-spinner fa-spin' : ($canUpdate ? 'fa-download' : 'fa-check') }}" aria-hidden="true"></i>
                        {{ $running ? 'Opdatering i gang' : ($retryIncomplete ? 'Genoptag installation' : ($canUpdate ? 'Installer '.$latest : 'Ingen opdatering')) }}
                    </button>
                </form>
                <a class="nx-uc-btn" href="{{ route('admin.updates') }}"><i class="fa fa-refresh" aria-hidden="true"></i> Tjek igen</a>
            </div>
            <p id="nodexa-update-start-message" class="nx-uc-start" role="status" hidden></p>
        </div>
    </section>

    @if($error)
        <div class="nx-uc-notice nx-uc-notice--warn" role="alert"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><div><strong>Versionskontrol mislykkedes</strong><p>{{ $error }}</p></div></div>
    @endif
    @if($updateFailed)
        <div class="nx-uc-notice nx-uc-notice--bad" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div><strong>Opdateringen kunne ikke gennemføres</strong><p>Se aktivitetsloggen. Viser Composer <code>vendor/composer/installed.php: Permission denied</code>, skal opdateringstjenesten og filrettighederne kontrolleres fra SSH.</p></div></div>
    @endif

    {{-- Progress with named stages --}}
    <section class="nx-uc-card nx-updates__progress {{ $updateFailed ? 'is-error' : '' }}" id="nodexa-update-progress" style="{{ $showProgress ? '' : 'display:none' }}" aria-live="polite">
        <div class="nx-uc-progress-head">
            <div>
                <small>Fremdrift</small>
                <h3 id="nodexa-progress-step">{{ $progressStep }}</h3>
            </div>
            <strong id="nodexa-progress-percent">{{ $updateFailed ? ($progressValue < 100 ? 'Fejlet ved '.$progressValue.' %' : 'Fejlet') : $progressValue.'%' }}</strong>
        </div>
        <div class="nx-updates__track nx-uc-track" id="nodexa-progress-track" role="progressbar" aria-label="Opdateringsfremdrift" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progressValue }}">
            <div class="nx-updates__track-fill nx-uc-track-fill" id="nodexa-progress-bar" style="width:{{ $progressValue }}%"></div>
        </div>
        @php
            $ucStages = [[0, 'Forbereder'], [12, 'Backup'], [18, 'Henter'], [32, 'Filer'], [43, 'PHP'], [56, 'Frontend'], [79, 'Database'], [84, 'Cache'], [97, 'Genstart']];
        @endphp
        <ol class="nx-uc-stages" id="nx-uc-stages">
            @foreach($ucStages as $i => [$min, $label])
                @php
                    $next = $ucStages[$i + 1][0] ?? 101;
                @endphp
                <li data-min="{{ $min }}" data-max="{{ $next }}" @class(['is-done' => $progressValue >= $next, 'is-current' => $progressValue >= $min && $progressValue < $next])><i aria-hidden="true"></i><span>{{ $label }}</span></li>
            @endforeach
        </ol>
        <p class="nx-uc-progress-note" id="nodexa-progress-note">Fremdriften opdateres automatisk, også under vedligeholdelse. Behold denne fane åben.</p>
    </section>

    <div class="nx-uc-grid">
        {{-- Release timeline --}}
        <section class="nx-uc-card" aria-labelledby="nx-release-title">
            <div class="nx-uc-card-head">
                <div><h3 id="nx-release-title">Hvad er nyt</h3><p>Ændringer, forbedringer og rettelser</p></div>
                <a class="nx-uc-btn nx-uc-btn--small" href="https://github.com/yupthatpandadk/Nodexa/blob/main/NODEXA_CHANGELOG.json" target="_blank" rel="noopener noreferrer">Alle versioner <i class="fa fa-external-link" aria-hidden="true"></i></a>
            </div>
            <ol class="nx-uc-timeline">
                @forelse($lastReleases as $release)
                    @php
                        $rv = (string) ($release['version'] ?? '');
                        $isInstalled = $rv === $installed;
                        $isNew = $installed !== 'dev' && $rv !== '' && preg_match('/^\d+\.\d+\.\d+$/', $rv) && version_compare($rv, $installed, '>');
                    @endphp
                    <li @class(['is-new' => $isNew, 'is-installed' => $isInstalled])>
                        <details {{ $loop->first || $isNew ? 'open' : '' }}>
                            <summary>
                                <span class="nx-uc-dot" aria-hidden="true"></span>
                                <span class="nx-uc-rel">
                                    <span class="nx-uc-rel-top">
                                        <strong>{{ $rv ?: '—' }}</strong>
                                        @if($isInstalled)<span class="nx-uc-tag nx-uc-tag--good">Installeret</span>
                                        @elseif($latest && $rv === $latest)<span class="nx-uc-tag nx-uc-tag--new">Nyeste</span>
                                        @elseif($isNew)<span class="nx-uc-tag nx-uc-tag--new">Ny</span>
                                        @endif
                                        <time>{{ $release['date'] ?? '' }}</time>
                                    </span>
                                    <span class="nx-uc-rel-title">{{ $release['title'] ?? 'Opdatering af Nodexa' }}</span>
                                </span>
                                <i class="fa fa-chevron-down nx-uc-chevron" aria-hidden="true"></i>
                            </summary>
                            @if(!empty($release['changes']) && is_array($release['changes']))
                                <ul>@foreach($release['changes'] as $change)<li>{{ $change }}</li>@endforeach</ul>
                            @else
                                <p class="nx-uc-muted">Ingen detaljer registreret for denne version.</p>
                            @endif
                        </details>
                    </li>
                @empty
                    <li class="nx-uc-empty">Ingen release notes tilgængelige lige nu.</li>
                @endforelse
            </ol>
            @if(count($releases) > count($lastReleases))
                <div class="nx-uc-card-foot">
                    <span>Viser {{ count($lastReleases) }} af {{ count($releases) }} udgivelser</span>
                    <a href="https://github.com/yupthatpandadk/Nodexa/blob/main/NODEXA_CHANGELOG.json" target="_blank" rel="noopener noreferrer">Fuld historik på GitHub</a>
                </div>
            @endif
        </section>

        <div class="nx-uc-side">
            <section class="nx-uc-card" aria-labelledby="nx-uc-system">
                <div class="nx-uc-card-head"><div><h3 id="nx-uc-system">System</h3><p>Installation og kanal</p></div></div>
                <dl class="nx-uc-facts">
                    <div><dt>Installeret version</dt><dd>{{ $installed }}</dd></div>
                    <div><dt>Nyeste version</dt><dd @class(['is-new' => $updateAvailable])>{{ $latest ?: '—' }}</dd></div>
                    <div><dt>Kanal</dt><dd>main · GitHub</dd></div>
                    <div><dt>Tjekket</dt><dd>{{ now()->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</dd></div>
                </dl>
                <a class="nx-uc-link" href="https://github.com/yupthatpandadk/Nodexa" target="_blank" rel="noopener noreferrer"><i class="fa fa-github" aria-hidden="true"></i> Åbn repository på GitHub</a>
            </section>

            <section class="nx-uc-card" aria-labelledby="nx-log-title">
                <div class="nx-uc-card-head">
                    <div><h3 id="nx-log-title">Aktivitetslog</h3><p>Seneste opdateringsforsøg</p></div>
                    <button type="button" class="nx-uc-btn nx-uc-btn--small" id="nx-copy-log" {{ empty($log) ? 'disabled' : '' }}><i class="fa fa-files-o" aria-hidden="true"></i> Kopiér</button>
                </div>
                @if($logMayBeStale ?? false)
                    <div class="nx-uc-notice nx-uc-notice--warn nx-uc-notice--inline" role="status"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><div><strong>Loggen kan være fra et tidligere forsøg</strong><p>Se den seneste kørsel med <code>sudo journalctl -u nodexa-update.service -n 60 --no-pager</code>.</p></div></div>
                @endif
                <pre class="nx-uc-log" id="nx-update-log">{{ $log ?: 'Der er endnu ikke registreret nogen opdateringslog.' }}</pre>
                <div class="nx-uc-card-foot">
                    <code>storage/logs/nodexa-update.log</code>
                    <a href="{{ route('admin.updates') }}"><i class="fa fa-refresh" aria-hidden="true"></i> Genindlæs</a>
                </div>
            </section>

            <details class="nx-uc-card nx-uc-help" id="nx-ssh-help">
                <summary><i class="fa fa-life-ring" aria-hidden="true"></i> Problemer med opdateringen?</summary>
                <p>Kan Update Center ikke kontakte GitHub, så kontrollér læse-tokenen i <code>/etc/nodexa/github-token</code>. Du kan også starte opdateringen fra SSH. Den overskriver lokale Git-ændringer.</p>
                <code class="nx-uc-command" id="nx-update-command">sudo systemctl start nodexa-update.service</code>
                <button class="nx-uc-btn nx-uc-btn--small" type="button" id="nx-copy-command"><i class="fa fa-clipboard" aria-hidden="true"></i> Kopiér kommando</button>
            </details>
        </div>
    </div>
</div>

<script src="{{ asset('js/nodexa-update-progress.js') }}?v=1"></script>
<script>
(function () {
    'use strict';
    var running = @json($running);
    var url = @json(route('admin.updates.progress'));
    var staticUrl = @json(asset('nodexa-update-status.json'));
    var attemptId = @json($progressDetails['attempt_id'] ?? null);
    var lastValue = @json($progressValue);
    var lastSnapshotTime = 0;
    var wrapper = document.getElementById('nodexa-update-progress');
    var step = document.getElementById('nodexa-progress-step');
    var percent = document.getElementById('nodexa-progress-percent');
    var bar = document.getElementById('nodexa-progress-bar');
    var track = document.getElementById('nodexa-progress-track');
    var status = document.getElementById('nodexa-update-status');
    var note = document.getElementById('nodexa-progress-note');
    var form = document.getElementById('nodexa-update-form');
    var startMessage = document.getElementById('nodexa-update-start-message');

    function updateState(text, variant) {
        if (!status) return;
        status.textContent = text;
        status.className = 'nx-updates__state nx-updates__state--' + variant;
    }

    function renderProgress(value, label) {
        lastValue = value;
        if (wrapper) wrapper.style.display = 'block';
        if (bar) bar.style.width = value + '%';
        if (track) track.setAttribute('aria-valuenow', String(value));
        if (step) step.textContent = label;
        if (percent) percent.textContent = value + '%';
        document.querySelectorAll('#nx-uc-stages li').forEach(function (li) {
            var min = Number(li.getAttribute('data-min')), max = Number(li.getAttribute('data-max'));
            li.classList.toggle('is-done', value >= max);
            li.classList.toggle('is-current', value >= min && value < max);
        });
    }

    function renderFailure(value, label) {
        renderProgress(value, label);
        if (wrapper) wrapper.classList.add('is-error');
        if (percent) percent.textContent = value < 100 ? 'Fejlet ved ' + value + ' %' : 'Fejlet';
        updateState('Opdatering fejlede', 'error');
    }

    function pollStatic() {
        if (!attemptId || !window.NodexaUpdateProgress) return Promise.reject(new Error('No matching update attempt'));
        return window.NodexaUpdateProgress.fetchJson(staticUrl, 2500).then(function (data) {
            var snapshot = window.NodexaUpdateProgress.validateSnapshot(data, attemptId, lastSnapshotTime, lastValue);
            if (!snapshot) throw new Error('No fresh matching status');
            lastSnapshotTime = snapshot.timestamp;
            if (snapshot.status === 'failed') {
                renderFailure(snapshot.percent, 'Opdateringen er stoppet. Kontrollér loggen, når panelet er tilbage.');
            } else if (snapshot.status === 'completed') {
                renderProgress(100, 'Installationen er gennemført. Venter på kontrolpanelet…');
                updateState('Afventer panelet', 'running');
            } else {
                renderProgress(snapshot.percent, window.NodexaUpdateProgress.stage(snapshot.percent));
                updateState('Opdaterer', 'running');
            }
            if (note) note.textContent = 'Direkte opdateringsstatus · seneste trin ' + new Date(snapshot.timestamp).toLocaleTimeString() + '. Panelet kan være midlertidigt offline.';
        });
    }

    function pollProgress() {
        window.NodexaUpdateProgress.fetchJson(url, 3500).then(function (data) {
            if (!data || !['queued', 'running', 'completed', 'failed', 'idle'].includes(data.status)) throw new Error('Invalid status');
            // Laravel is back and nothing is running: the page itself shows the
            // true state, even if the finished run reports another attempt id.
            if (!data.running && ['completed', 'idle', 'failed'].includes(data.status) && attemptId && data.attempt_id !== attemptId) {
                if (step) step.textContent = 'Opdateringen er afsluttet. Genindlæser…';
                window.setTimeout(function () { window.location.reload(); }, 800);
                return;
            }
            if (attemptId && data.attempt_id !== attemptId) throw new Error('Different attempt');
            if (!attemptId && data.attempt_id) attemptId = data.attempt_id;
            var value = Math.max(0, Math.min(100, Number.parseInt(data.percent, 10) || 0));
            renderProgress(value, data.step || 'Opdaterer Nodexa…');
            if (data.status === 'failed' || (!data.running && (data.status === 'queued' || data.status === 'running'))) {
                renderFailure(value, data.status === 'failed' ? (data.step || 'Opdateringen fejlede') : 'Opdateringen stoppede uventet. Kontrollér loggen.');
                window.setTimeout(function () { window.location.reload(); }, 1200);
                return;
            }
            if (data.status === 'completed' && !data.running) {
                updateState('Opdateret', 'success');
                if (step) step.textContent = 'Opdateringen er gennemført. Genindlæser…';
                window.setTimeout(function () { window.location.reload(); }, 1200);
                return;
            }
            if (data.running || data.status === 'queued') {
                if (note) note.textContent = 'Fremdriften opdateres automatisk.';
                updateState('Opdaterer', 'running');
                window.setTimeout(pollProgress, 1200);
                return;
            }
            window.location.reload();
        }).catch(function (error) {
            if (error && error.authRequired) {
                if (note) note.textContent = 'Status kræver en aktiv administratorsession. Genindlæs siden.';
                return;
            }
            pollStatic().catch(function () {
                if (note) note.textContent = 'Status midlertidigt utilgængelig. Viser senest bekræftede trin og prøver igen.';
            }).then(function () {
                // A static completion never triggers navigation until Laravel responds.
                window.setTimeout(pollProgress, 2500);
            });
        });
    }

    function attachCopy(buttonId, sourceId, successText) {
        var button = document.getElementById(buttonId);
        var source = document.getElementById(sourceId);
        if (!button || !source) return;
        button.addEventListener('click', function () {
            var value = source.textContent || '';
            if (!value.trim() || !navigator.clipboard || !navigator.clipboard.writeText) return;
            navigator.clipboard.writeText(value).then(function () {
                var previous = button.innerHTML;
                button.textContent = successText;
                window.setTimeout(function () { button.innerHTML = previous; }, 1800);
            }).catch(function () { /* Clipboard may be blocked by the browser. */ });
        });
    }

    if (form && startMessage && typeof window.fetch === 'function') {
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            event.preventDefault();
            var button = form.querySelector('button[type="submit"]');
            if (button.disabled) return;
            button.disabled = true;
            startMessage.hidden = false;
            startMessage.textContent = 'Starter opdateringen…';

            // Keep this page open so maintenance cannot interrupt the POST
            // with a redirect to a page that is temporarily unavailable.
            var tokenRefresh = window.NodexaCsrf ? window.NodexaCsrf.refresh(true).catch(function () {}) : Promise.resolve();
            tokenRefresh.then(function () {
                return fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' }
                });
            }).then(function (response) {
                if (response.redirected || response.status === 401 || response.status === 403 || response.status === 419) {
                    throw new Error('Opdateringen kræver en aktiv administratorsession. Genindlæs siden.');
                }
                return response.json();
            }).then(function (data) {
                startMessage.textContent = data.message;
                if (data.queued) {
                    attemptId = data.attempt_id || null;
                    lastValue = 0;
                    lastSnapshotTime = 0;
                    if (wrapper) wrapper.classList.remove('is-error');
                    renderProgress(1, 'Opdateringen er sat i kø…');
                    updateState('Opdaterer', 'running');
                    pollProgress();
                    return;
                }
                button.disabled = false;
            }).catch(function (error) {
                startMessage.textContent = error instanceof SyntaxError
                    ? 'Panelet kunne ikke bekræfte opstarten. Genindlæs siden for at se status.'
                    : (error.message || 'Kunne ikke kontakte panelet. Genindlæs siden for at se status.');
                button.disabled = false;
            });
        });
    }

    attachCopy('nx-copy-log', 'nx-update-log', 'Log kopieret');
    attachCopy('nx-copy-command', 'nx-update-command', 'Kommando kopieret');

    if (running) pollProgress();
})();
</script>
@endsection
