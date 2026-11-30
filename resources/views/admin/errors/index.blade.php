@extends('layouts.admin')

@section('title', 'Error Center')

@section('content-header')
@endsection

@section('content')
@php
    $failing = array_values(array_filter($checks, fn ($c) => $c['status'] !== 'ok'));
    $nodes = array_values(array_filter($checks, fn ($c) => ($c['type'] ?? '') === 'node'));
    $nodesOk = count(array_filter($nodes, fn ($c) => $c['status'] === 'ok'));
    $healthy = count($failing) === 0;
    $icons = ['database' => 'database', 'storage' => 'folder-open', 'node' => 'server'];
    $levels = array_count_values(array_column($logs, 'level'));
    $relative = function ($time) { try { return \Carbon\Carbon::parse($time)->locale('da')->diffForHumans(); } catch (\Throwable) { return $time; } };
@endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent1">
<link rel="stylesheet" href="{{ asset('css/nodexa-error-center.css') }}?v=1a">

<div class="nx-st nx-ec">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Error Center</span></div>
            <h1>Error Center</h1>
            <p>Status for panelet, fejl fra loggen og forslag til, hvordan de rettes.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good" role="status"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif

    <section @class(['nx-ec-hero', 'is-bad' => !$healthy])>
        <div class="nx-ec-hero-main">
            <span class="nx-ec-pulse"><i class="fa fa-{{ $healthy ? 'heartbeat' : 'exclamation-triangle' }}"></i></span>
            <div>
                <h2>{{ $healthy ? 'Alt kører normalt' : count($failing) . ' ' . (count($failing) === 1 ? 'problem kræver' : 'problemer kræver') . ' handling' }}</h2>
                <p>{{ count($checks) }} tjek kørt {{ $checkedAt->locale('da')->isoFormat('D. MMM [kl.] HH:mm:ss') }}@if(!$healthy) · {{ implode(', ', array_column($failing, 'name')) }}@endif</p>
            </div>
        </div>
        <a href="{{ route('admin.errors') }}" class="nx-st-btn" id="nx-ec-rerun"><i class="fa fa-refresh"></i> Tjek igen</a>
    </section>

    <div class="nx-ec-kpis">
        <div class="nx-ec-kpi"><small>Tjek OK</small><strong @class(['is-good' => $healthy, 'is-bad' => !$healthy])>{{ count($checks) - count($failing) }}/{{ count($checks) }}</strong><span>Database, storage og nodes</span></div>
        <div class="nx-ec-kpi"><small>Nodes online</small><strong @class(['is-good' => $nodesOk === count($nodes) && count($nodes), 'is-bad' => $nodesOk < count($nodes)])>{{ $nodesOk }}/{{ count($nodes) }}</strong><span>Wings svarer</span></div>
        <div class="nx-ec-kpi"><small>Fejl seneste døgn</small><strong @class(['is-good' => $last24h === 0, 'is-bad' => $last24h > 0])>{{ $last24h }}</strong><span>ERROR og højere</span></div>
        <div class="nx-ec-kpi"><small>Fejl i loggen</small><strong>{{ count($logs) }}</strong><span>Nyeste {{ count($logs) >= 30 ? '30 vises' : 'poster' }}</span></div>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-stethoscope"></i></span>
                    <div><h2>Systemtjek</h2><p>Køres live, hver gang siden åbnes.</p></div>
                    <span class="nx-st-badge nx-st-badge--{{ $healthy ? 'good' : 'bad' }}"><i class="fa fa-circle"></i> {{ $healthy ? 'Sund' : 'Fejl' }}</span>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-ec-checks">
                        @foreach($checks as $c)
                            @php $ok = $c['status'] === 'ok'; @endphp
                            <div @class(['nx-ec-check', 'is-bad' => !$ok])>
                                <span class="nx-ec-check-icon"><i class="fa fa-{{ $icons[$c['type'] ?? ''] ?? 'check' }}"></i></span>
                                <div class="nx-ec-check-main">
                                    <div class="nx-ec-check-top">
                                        <strong>{{ $c['name'] }}</strong>
                                        <span class="nx-st-badge nx-st-badge--{{ $ok ? 'good' : 'bad' }}">{{ $ok ? 'OK' : 'Fejl' }}</span>
                                    </div>
                                    <p>{{ $c['detail'] }}</p>
                                    @isset($c['ms'])<div class="nx-ec-check-ms"><i class="fa fa-clock-o"></i> {{ $c['ms'] }} ms</div>@endisset
                                    @if($c['fix'])<div class="nx-ec-fix"><b>Muligt fix:</b> {{ $c['fix'] }}</div>@endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-bug"></i></span>
                    <div><h2>Seneste fejl</h2><p>Fra Laravel-loggen med sandsynlig årsag og forslag.</p></div>
                    <span class="nx-st-badge @if(count($logs)) nx-st-badge--bad @endif">{{ count($logs) }}</span>
                </div>
                <div class="nx-st-card-body">
                    @if(count($logs))
                        <div class="nx-st-toolbar">
                            <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-ec-search" placeholder="Søg i fejlbeskeder" autocomplete="off"></div>
                            <div class="nx-st-seg nx-st-seg--wrap" role="radiogroup" aria-label="Niveau">
                                <label><input type="radio" name="nx-ec-level" value="" checked><span>Alle ({{ count($logs) }})</span></label>
                                @foreach($levels as $level => $n)
                                    <label><input type="radio" name="nx-ec-level" value="{{ $level }}"><span>{{ $level }} ({{ $n }})</span></label>
                                @endforeach
                            </div>
                        </div>
                        <div class="nx-ec-logs" id="nx-ec-logs">
                            @foreach($logs as $e)
                                <details class="nx-ec-log" data-level="{{ $e['level'] }}" data-search="{{ mb_strtolower($e['message']) }}">
                                    <summary>
                                        <span class="nx-ec-level nx-ec-level--{{ $e['level'] }}">{{ $e['level'] }}</span>
                                        <span class="nx-ec-log-msg">{{ $e['message'] }}</span>
                                        <span class="nx-ec-log-time" title="{{ $e['time'] }}">{{ $relative($e['time']) }}</span>
                                        <i class="fa fa-angle-right nx-ec-log-chev"></i>
                                    </summary>
                                    <div class="nx-ec-log-body">
                                        <div class="nx-ec-raw">{{ $e['message'] }}</div>
                                        <div class="nx-ec-explain">
                                            <div><small>Sandsynlig årsag</small><p>{{ $e['reason'] }}</p></div>
                                            <div><small>Forslag til fix</small><p>{{ $e['fix'] }}</p></div>
                                        </div>
                                        <div class="nx-st-actions" style="margin-top:10px;justify-content:space-between">
                                            <span class="nx-st-note" style="margin:0"><i class="fa fa-info-circle"></i> {{ $e['time'] }} · Forslaget køres ikke automatisk.</span>
                                            <button type="button" class="nx-st-btn nx-st-btn--sm" data-copy="{{ '[' . $e['time'] . '] ' . $e['level'] . ': ' . $e['message'] }}"><i class="fa fa-clone"></i> Kopiér</button>
                                        </div>
                                    </div>
                                </details>
                            @endforeach
                        </div>
                        <div class="nx-st-empty" id="nx-ec-none" hidden><i class="fa fa-search"></i>Ingen fejl matcher.</div>
                    @else
                        <div class="nx-st-empty"><i class="fa fa-check-circle" style="color:var(--st-good)"></i><strong style="color:var(--st-text)">Ingen fejl i loggen</strong><br>Der er ingen nyere ERROR- eller CRITICAL-poster i Laravel-loggen.</div>
                    @endif
                </div>
            </section>
        </div>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-wrench"></i></span>
                    <div><h2>Værktøjer</h2><p>Sikre handlinger uden nedetid.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <p class="nx-st-subhead">Ryd cache</p>
                    <p class="nx-st-hint" style="margin:0 0 10px">Cache ryddes sikrest fra serveren. Kør kommandoen via SSH i panelmappen:</p>
                    <div class="nx-ec-cli"><code>php artisan optimize:clear</code><button type="button" class="nx-st-btn nx-st-btn--sm" data-copy="php artisan optimize:clear" aria-label="Kopiér kommando"><i class="fa fa-clone"></i></button></div>
                    <hr class="nx-st-sep">
                    <p class="nx-st-subhead">Test web-reparation</p>
                    <p class="nx-st-hint" style="margin:0 0 10px">Tjekker at reparation via panelet virker. Ændrer ikke cache.</p>
                    <form method="POST" action="{{ route('admin.errors.repair') }}">
                        @csrf
                        <input type="hidden" name="action" value="clear_cache">
                        <button class="nx-st-btn" style="width:100%"><i class="fa fa-flask"></i> Kør test</button>
                    </form>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-list-ul"></i></span>
                    <div><h2>Hvad kontrolleres?</h2><p>Ved hver visning af siden.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <ul class="nx-ec-covers">
                        <li><i class="fa fa-database"></i> Forbindelse til databasen</li>
                        <li><i class="fa fa-folder-open"></i> Skriveadgang til storage og cache</li>
                        <li><i class="fa fa-server"></i> Alle Wings-nodes ({{ count($nodes) }})</li>
                        <li><i class="fa fa-file-text-o"></i> Laravel-loggen (ERROR og højere)</li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
(function () {
    var search = document.getElementById('nx-ec-search');
    var logs = document.querySelectorAll('#nx-ec-logs .nx-ec-log');
    var none = document.getElementById('nx-ec-none');
    function filter() {
        var term = search ? search.value.trim().toLowerCase() : '';
        var picked = document.querySelector('input[name="nx-ec-level"]:checked');
        var level = picked ? picked.value : '';
        var shown = 0;
        logs.forEach(function (log) {
            var on = (!level || log.getAttribute('data-level') === level) && (!term || log.getAttribute('data-search').indexOf(term) !== -1);
            log.hidden = !on;
            if (on) shown++;
        });
        if (none) none.hidden = shown > 0;
    }
    if (search) search.addEventListener('input', filter);
    document.querySelectorAll('input[name="nx-ec-level"]').forEach(function (r) { r.addEventListener('change', filter); });

    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var text = button.getAttribute('data-copy');
            var done = function () { var icon = button.querySelector('i'); if (icon) { icon.className = 'fa fa-check'; setTimeout(function () { icon.className = 'fa fa-clone'; }, 1500); } };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done).catch(function () {}); }
            else { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); done(); } catch (e) {} t.remove(); }
        });
    });

    var rerun = document.getElementById('nx-ec-rerun');
    if (rerun) rerun.addEventListener('click', function () { rerun.querySelector('i').className = 'fa fa-refresh fa-spin'; });
})();
</script>
@endsection
