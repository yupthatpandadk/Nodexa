@extends('layouts.admin')

@section('title')
    Locations
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $reopen = $errors->any() || old('short') !== null;
    $maxServers = max(1, (int) $locations->max('servers_count'));
@endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent1">
<link rel="stylesheet" href="{{ asset('css/nodexa-databases.css') }}?v=1a">
<link rel="stylesheet" href="{{ asset('css/nodexa-locations.css') }}?v=1a">

<div class="nx-st nx-db nx-lo">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Locations</span></div>
            <h1>Locations</h1>
            <p>Grupper dine nodes efter sted. Kunderne vælger location, når de bestiller.</p>
        </div>
        <button type="button" class="nx-st-btn nx-st-btn--primary" data-dlg-open><i class="fa fa-plus"></i> Ny location</button>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-globe"></i><span><small>Locations</small><strong>{{ $locations->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-sitemap"></i><span><small>Nodes</small><strong>{{ $locations->sum('nodes_count') }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-gamepad"></i><span><small>Servere</small><strong>{{ $locations->sum('servers_count') }}</strong></span></div>
    </div>

    @if($locations->isEmpty())
        <section class="nx-st-card">
            <div class="nx-st-card-body">
                <div class="nx-db-empty">
                    <span><i class="fa fa-globe"></i></span>
                    <h2>Ingen locations endnu</h2>
                    <p>Opret en location, fx <code>dk</code> eller <code>de.fra</code>, og tilknyt derefter dine nodes.</p>
                    <button type="button" class="nx-st-btn nx-st-btn--primary" data-dlg-open><i class="fa fa-plus"></i> Opret første location</button>
                </div>
            </div>
        </section>
    @else
        @if($locations->count() > 6)
            <div class="nx-st-toolbar">
                <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-lo-search" placeholder="Søg på kode eller beskrivelse" autocomplete="off"></div>
            </div>
        @endif
        <div class="nx-db-grid" id="nx-lo-grid">
            @foreach($locations as $location)
                <a href="{{ route('admin.locations.view', $location->id) }}" class="nx-db-host nx-lo-card"
                   data-search="{{ mb_strtolower($location->short . ' ' . $location->long) }}">
                    <div class="nx-db-host-top">
                        @include('partials.admin.location-flag', ['short' => $location->short])
                        <span class="nx-db-host-name"><strong>{{ $location->short }}</strong><small>ID {{ $location->id }}</small></span>
                        @if($location->nodes_count === 0)<span class="nx-st-badge nx-st-badge--warn">Ingen nodes</span>@endif
                    </div>
                    <p class="nx-lo-desc">{{ $location->long ?: 'Ingen beskrivelse' }}</p>
                    <dl class="nx-db-facts">
                        <div><dt>Nodes</dt><dd>{{ $location->nodes_count }}</dd></div>
                        <div><dt>Servere</dt><dd>{{ $location->servers_count }}</dd></div>
                    </dl>
                    <span class="nx-db-bar" title="{{ $location->servers_count }} servere"><i style="width:{{ round($location->servers_count / $maxServers * 100) }}%"></i></span>
                    <span class="nx-db-host-open">Åbn location <i class="fa fa-arrow-right"></i></span>
                </a>
            @endforeach
        </div>
        <div class="nx-st-empty" id="nx-lo-none" hidden style="margin-top:12px"><i class="fa fa-search"></i>Ingen locations matcher.</div>
    @endif
</div>

<dialog class="nx-st nx-db-dialog" id="nx-lo-dialog" aria-labelledby="nx-lo-dialog-title" @if($reopen) data-open-on-load @endif>
    <form action="{{ route('admin.locations') }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-globe"></i></span>
            <div><h2 id="nx-lo-dialog-title">Ny location</h2><p>Et sted, du kan placere nodes i.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            @if($errors->any())
                <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
            @endif
            <div class="nx-lo-preview">
                <span class="nx-lo-flag nx-lo-flag--lg" id="nx-lo-preview-flag" aria-hidden="true"><i class="fa fa-globe"></i></span>
                <span><strong id="nx-lo-preview-short">Kode</strong><small id="nx-lo-preview-long">Beskrivelse</small></span>
            </div>
            <div class="nx-st-field">
                <label for="pShortModal">Kode <span class="nx-st-opt" data-count-for="pShortModal"></span></label>
                <input type="text" name="short" id="pShortModal" maxlength="60" required value="{{ old('short') }}" placeholder="Fx dk.cph" autocomplete="off" spellcheck="false">
                <p class="nx-st-hint">Starter koden med en landekode (fx <code>de</code> eller <code>us.nyc</code>), vises landets flag.</p>
            </div>
            <div class="nx-st-field" style="margin-top:14px">
                <label for="pLongModal">Beskrivelse <span class="nx-st-opt" data-count-for="pLongModal"></span></label>
                <textarea name="long" id="pLongModal" rows="3" maxlength="190" style="min-height:90px" placeholder="Fx Frankfurt, Tyskland">{{ old('long') }}</textarea>
            </div>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annuller</button>
            <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Opret location</button>
        </div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var dialog = document.getElementById('nx-lo-dialog');
        var short = document.getElementById('pShortModal'), long = document.getElementById('pLongModal');
        function openDialog() { if (dialog.showModal) dialog.showModal(); else dialog.setAttribute('open', ''); setTimeout(function () { short.focus(); }, 30); }
        function closeDialog() { if (dialog.close) dialog.close(); else dialog.removeAttribute('open'); }
        document.querySelectorAll('[data-dlg-open]').forEach(function (b) { b.addEventListener('click', openDialog); });
        dialog.querySelectorAll('[data-dlg-close]').forEach(function (b) { b.addEventListener('click', closeDialog); });
        dialog.addEventListener('click', function (e) { if (e.target === dialog) closeDialog(); });

        function flag(code) {
            var cc = (code.match(/^[A-Za-z]{2}(?![A-Za-z])/) || [''])[0].toUpperCase();
            if (cc.length !== 2 || cc === 'EU' || cc === 'UN') return null;
            return String.fromCodePoint(0x1F1E6 + cc.charCodeAt(0) - 65, 0x1F1E6 + cc.charCodeAt(1) - 65);
        }
        function preview() {
            var f = flag(short.value.trim()), el = document.getElementById('nx-lo-preview-flag');
            if (f) el.textContent = f; else el.innerHTML = '<i class="fa fa-globe"></i>';
            document.getElementById('nx-lo-preview-short').textContent = short.value.trim() || 'Kode';
            document.getElementById('nx-lo-preview-long').textContent = long.value.trim() || 'Beskrivelse';
            document.querySelectorAll('[data-count-for]').forEach(function (c) { var i = document.getElementById(c.getAttribute('data-count-for')); c.textContent = i.value.length + '/' + i.maxLength; });
        }
        short.addEventListener('input', preview); long.addEventListener('input', preview); preview();
        if (dialog.hasAttribute('data-open-on-load')) openDialog();

        var search = document.getElementById('nx-lo-search');
        if (search) search.addEventListener('input', function () {
            var t = search.value.trim().toLowerCase(), shown = 0;
            document.querySelectorAll('#nx-lo-grid .nx-lo-card').forEach(function (c) { var on = !t || c.getAttribute('data-search').indexOf(t) !== -1; c.hidden = !on; if (on) shown++; });
            document.getElementById('nx-lo-none').hidden = shown > 0;
        });
    })();
    </script>
@endsection
