@extends('layouts.admin')

@section('title')
    Database Hosts
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $totalDbs = $hosts->sum('databases_count');
    $linked = $hosts->filter(fn ($h) => ! is_null($h->node))->count();
    $reopen = $errors->any() || old('name') !== null || old('host') !== null;
@endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent1">
<link rel="stylesheet" href="{{ asset('css/nodexa-databases.css') }}?v=1a">

<div class="nx-st nx-db">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Database Hosts</span></div>
            <h1>Database Hosts</h1>
            <p>MySQL/MariaDB-servere, hvor kundernes serverdatabaser bliver oprettet.</p>
        </div>
        <button type="button" class="nx-st-btn nx-st-btn--primary" data-db-open><i class="fa fa-plus"></i> Ny host</button>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-server"></i><span><small>Hosts</small><strong>{{ $hosts->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-database"></i><span><small>Databaser i alt</small><strong>{{ $totalDbs }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-sitemap"></i><span><small>Koblet til node</small><strong>{{ $linked }}/{{ $hosts->count() }}</strong></span></div>
    </div>

    @if($hosts->isEmpty())
        <section class="nx-st-card">
            <div class="nx-st-card-body">
                <div class="nx-db-empty">
                    <span><i class="fa fa-database"></i></span>
                    <h2>Ingen database hosts endnu</h2>
                    <p>Tilføj en MySQL- eller MariaDB-server, så kunderne kan oprette databaser til deres servere.</p>
                    <button type="button" class="nx-st-btn nx-st-btn--primary" data-db-open><i class="fa fa-plus"></i> Tilføj første host</button>
                </div>
            </div>
        </section>
    @else
        @if($hosts->count() > 4)
            <div class="nx-st-toolbar">
                <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-db-search" placeholder="Søg på navn, host eller node" autocomplete="off"></div>
            </div>
        @endif
        <div class="nx-db-grid" id="nx-db-grid">
            @foreach($hosts as $host)
                @php $max = max(1, $hosts->max('databases_count')); @endphp
                <a href="{{ route('admin.databases.view', $host->id) }}" class="nx-db-host"
                   data-search="{{ mb_strtolower($host->name . ' ' . $host->host . ' ' . ($host->node->name ?? '')) }}">
                    <div class="nx-db-host-top">
                        <span class="nx-db-host-icon"><i class="fa fa-database"></i></span>
                        <span class="nx-db-host-name"><strong>{{ $host->name }}</strong><small>ID {{ $host->id }}</small></span>
                        @if($host->node)
                            <span class="nx-st-badge nx-st-badge--accent"><i class="fa fa-sitemap"></i> {{ $host->node->name }}</span>
                        @else
                            <span class="nx-st-badge">Ingen node</span>
                        @endif
                    </div>
                    <div class="nx-db-addr"><i class="fa fa-plug"></i><code>{{ $host->host }}:{{ $host->port }}</code></div>
                    <dl class="nx-db-facts">
                        <div><dt>Bruger</dt><dd>{{ $host->username }}</dd></div>
                        <div><dt>Databaser</dt><dd>{{ $host->databases_count }}</dd></div>
                    </dl>
                    <span class="nx-db-bar" title="{{ $host->databases_count }} databaser"><i style="width:{{ round($host->databases_count / $max * 100) }}%"></i></span>
                    <span class="nx-db-host-open">Åbn host <i class="fa fa-arrow-right"></i></span>
                </a>
            @endforeach
        </div>
        <div class="nx-st-empty" id="nx-db-none" hidden style="margin-top:12px"><i class="fa fa-search"></i>Ingen hosts matcher.</div>
    @endif
</div>

<dialog class="nx-st nx-db-dialog" id="nx-db-dialog" aria-labelledby="nx-db-dialog-title" @if($reopen) data-open-on-load @endif>
    <form action="{{ route('admin.databases') }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-database"></i></span>
            <div><h2 id="nx-db-dialog-title">Ny database host</h2><p>Panelet logger ind her for at oprette databaser til kunderne.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-db-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            @if($errors->any())
                <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
            @endif
            <div class="nx-st-field">
                <label for="pName">Navn</label>
                <input type="text" name="name" id="pName" maxlength="60" required value="{{ old('name') }}" placeholder="Fx dk.cph.db1">
                <p class="nx-st-hint">Et kort navn, så du kan kende hosten. 1–60 tegn.</p>
            </div>

            <p class="nx-st-subhead" style="margin-top:20px">Forbindelse</p>
            <div class="nx-db-hostport">
                <div class="nx-st-field">
                    <label for="pHost">Host</label>
                    <input type="text" name="host" id="pHost" required value="{{ old('host') }}" placeholder="IP eller domæne" autocomplete="off" spellcheck="false">
                </div>
                <div class="nx-st-field">
                    <label for="pPort">Port</label>
                    <input type="number" name="port" id="pPort" min="1" max="65535" required value="{{ old('port', 3306) }}">
                </div>
            </div>
            <p class="nx-st-hint">Adressen panelet bruger for at nå MySQL-serveren.</p>

            <p class="nx-st-subhead" style="margin-top:20px">Login</p>
            <div class="nx-st-grid">
                <div class="nx-st-field">
                    <label for="pUsername">Brugernavn</label>
                    <input type="text" name="username" id="pUsername" required value="{{ old('username') }}" autocomplete="off" spellcheck="false" placeholder="Fx nodexa">
                </div>
                <div class="nx-st-field">
                    <label for="pPassword">Adgangskode</label>
                    <div class="nx-st-secret">
                        <input type="password" name="password" id="pPassword" required autocomplete="new-password">
                        <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="pPassword" aria-label="Vis eller skjul adgangskoden" aria-pressed="false"><i class="fa fa-eye"></i></button>
                    </div>
                </div>
            </div>

            <div class="nx-st-field" style="margin-top:16px">
                <label for="pNodeId">Node <span class="nx-st-opt">valgfri</span></label>
                <select name="node_id" id="pNodeId">
                    <option value="">Ingen</option>
                    @foreach($locations as $location)
                        <optgroup label="{{ $location->short }}">
                            @foreach($location->nodes as $node)
                                <option value="{{ $node->id }}" @selected((string) old('node_id') === (string) $node->id)>{{ $node->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <p class="nx-st-hint">Bruges kun som standard-host, når en database oprettes til en server på den node.</p>
            </div>

            <div class="nx-db-warn">
                <p><i class="fa fa-exclamation-triangle"></i> Kontoen skal have <code>WITH GRANT OPTION</code>, ellers fejler oprettelse af databaser. Brug <strong>ikke</strong> panelets egen MySQL-konto.</p>
                <p class="nx-st-hint" style="margin:8px 0 6px">Opret en passende konto på MySQL-serveren:</p>
                <div class="nx-db-sql"><code id="nx-db-sql"></code><button type="button" class="nx-st-btn nx-st-btn--sm" id="nx-db-sql-copy" aria-label="Kopiér SQL"><i class="fa fa-clone"></i></button></div>
            </div>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-db-close>Annuller</button>
            <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Opret host</button>
        </div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    (function () {
        var dialog = document.getElementById('nx-db-dialog');
        function openDialog() {
            if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
            setTimeout(function () { (dialog.querySelector('#pName') || {}).focus && dialog.querySelector('#pName').focus(); }, 30);
        }
        function closeDialog() { if (dialog.close) dialog.close(); else dialog.removeAttribute('open'); }
        document.querySelectorAll('[data-db-open]').forEach(function (b) { b.addEventListener('click', openDialog); });
        dialog.querySelectorAll('[data-db-close]').forEach(function (b) { b.addEventListener('click', closeDialog); });
        dialog.addEventListener('click', function (e) { if (e.target === dialog) closeDialog(); });
        if (dialog.hasAttribute('data-open-on-load')) openDialog();

        // SQL helper follows the username field. The password is never put in the snippet.
        var user = document.getElementById('pUsername'), sql = document.getElementById('nx-db-sql');
        function renderSql() {
            var u = (user.value.trim() || 'nodexa').replace(/[^A-Za-z0-9_.-]/g, '');
            sql.textContent = "CREATE USER '" + u + "'@'%' IDENTIFIED BY 'skift-mig';\nGRANT ALL PRIVILEGES ON *.* TO '" + u + "'@'%' WITH GRANT OPTION;";
        }
        user.addEventListener('input', renderSql); renderSql();
        document.getElementById('nx-db-sql-copy').addEventListener('click', function () {
            var btn = this, text = sql.textContent;
            var done = function () { btn.querySelector('i').className = 'fa fa-check'; setTimeout(function () { btn.querySelector('i').className = 'fa fa-clone'; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done);
        });

        var search = document.getElementById('nx-db-search');
        if (search) search.addEventListener('input', function () {
            var t = search.value.trim().toLowerCase(), shown = 0;
            document.querySelectorAll('#nx-db-grid .nx-db-host').forEach(function (c) { var on = !t || c.getAttribute('data-search').indexOf(t) !== -1; c.hidden = !on; if (on) shown++; });
            document.getElementById('nx-db-none').hidden = shown > 0;
        });
    })();
    </script>
@endsection
