@extends('layouts.admin')

@section('title')
    Nests
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $icons = ['minecraft' => 'cube', 'source' => 'crosshairs', 'voice' => 'microphone', 'rust' => 'wrench', 'website' => 'globe', 'fivem' => 'car'];
    $iconFor = function ($name) use ($icons) { $n = mb_strtolower($name); foreach ($icons as $k => $i) { if (str_contains($n, $k)) return $i; } return 'th-large'; };
    $reopen = $errors->has('import_file') || $errors->has('import_to_nest');
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Nests</span></div>
            <h1>Nests</h1>
            <p>Grupper af eggs. Et egg bestemmer, hvordan en spilserver installeres og startes.</p>
        </div>
        <div class="nx-st-actions">
            <button type="button" class="nx-st-btn" data-dlg-open><i class="fa fa-upload"></i> Importér egg</button>
            <a href="{{ route('admin.nests.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Ny nest</a>
        </div>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-th-large"></i><span><small>Nests</small><strong>{{ $nests->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-cube"></i><span><small>Eggs</small><strong>{{ $nests->sum('eggs_count') }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-gamepad"></i><span><small>Servere</small><strong>{{ $nests->sum('servers_count') }}</strong></span></div>
    </div>

    <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-exclamation-triangle"></i><p><strong>Pas på med standard-eggs.</strong> Et forkert ændret egg kan ødelægge servere. Redigér ikke eggs fra <code>support@pterodactyl.io</code>, medmindre du ved præcis, hvad du gør.</p></div>

    <div class="nx-db-grid">
        @foreach($nests as $nest)
            <a href="{{ route('admin.nests.view', $nest->id) }}" class="nx-db-host">
                <div class="nx-db-host-top">
                    <span class="nx-db-host-icon"><i class="fa fa-{{ $iconFor($nest->name) }}"></i></span>
                    <span class="nx-db-host-name"><strong>{{ $nest->name }}</strong><small>{{ $nest->author }}</small></span>
                </div>
                <p class="nx-lo-desc">{{ $nest->description ?: 'Ingen beskrivelse' }}</p>
                <dl class="nx-db-facts">
                    <div><dt>Eggs</dt><dd>{{ $nest->eggs_count }}</dd></div>
                    <div><dt>Servere</dt><dd>{{ $nest->servers_count }}</dd></div>
                </dl>
                <span class="nx-db-host-open">Åbn nest <i class="fa fa-arrow-right"></i></span>
            </a>
        @endforeach
    </div>
</div>

<dialog class="nx-st nx-db-dialog" id="nx-egg-dialog" aria-labelledby="nx-egg-title" @if($reopen) data-open-on-load @endif>
    <form action="{{ route('admin.nests.egg.import') }}" enctype="multipart/form-data" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-upload"></i></span>
            <div><h2 id="nx-egg-title">Importér egg</h2><p>Fra en .json-fil, fx fra pelican-eggs.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body" style="display:grid;gap:14px">
            @if($reopen)<div class="nx-st-alert nx-st-alert--bad" style="margin:0"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>@endif
            <div class="nx-st-field">
                <span class="nx-st-label">Egg-fil</span>
                <label class="nx-st-drop">
                    <i class="fa fa-file-code-o"></i>
                    <span><strong data-nx-file>Vælg eller træk en .json-fil hertil</strong><small>Kun .json</small></span>
                    <input id="pImportFile" type="file" name="import_file" accept="application/json,.json" required aria-label="Egg-fil">
                </label>
            </div>
            <div class="nx-st-field">
                <label for="pImportToNest">Nest</label>
                <select id="pImportToNest" name="import_to_nest" required>
                    @foreach($nests as $nest)<option value="{{ $nest->id }}">{{ $nest->name }}</option>@endforeach
                </select>
                <p class="nx-st-hint">Skal egget i en ny nest? Opret nesten først.</p>
            </div>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annuller</button>
            <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-upload"></i> Importér</button>
        </div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    (function () {
        var d = document.getElementById('nx-egg-dialog');
        function open() { d.showModal ? d.showModal() : d.setAttribute('open', ''); }
        function close() { d.close ? d.close() : d.removeAttribute('open'); }
        document.querySelectorAll('[data-dlg-open]').forEach(function (b) { b.addEventListener('click', open); });
        d.querySelectorAll('[data-dlg-close]').forEach(function (b) { b.addEventListener('click', close); });
        d.addEventListener('click', function (e) { if (e.target === d) close(); });
        if (d.hasAttribute('data-open-on-load')) open();
    })();
    </script>
@endsection
