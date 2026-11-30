@extends('layouts.admin')

@section('title')
    Mounts
@endsection

@section('content-header')
@endsection

@section('content')
@php $reopen = $errors->any() || old('name') !== null; @endphp
@include('partials.admin.manage-assets')

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Mounts</span></div>
            <h1>Mounts</h1>
            <p>Mapper fra noden, der deles ind i servernes containere.</p>
        </div>
        <button type="button" class="nx-st-btn nx-st-btn--primary" data-dlg-open><i class="fa fa-plus"></i> Nyt mount</button>
    </div>

    @if($mounts->isEmpty())
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
            <span><i class="fa fa-magic"></i></span>
            <h2>Ingen mounts endnu</h2>
            <p>Et mount gør en mappe på noden, fx <code>/srv/shared</code>, tilgængelig inde i serverne, fx som <code>/home/container/shared</code>.</p>
            <button type="button" class="nx-st-btn nx-st-btn--primary" data-dlg-open><i class="fa fa-plus"></i> Opret mount</button>
        </div></div></section>
    @else
        <div class="nx-db-grid">
            @foreach($mounts as $mount)
                <a href="{{ route('admin.mounts.view', $mount->id) }}" class="nx-db-host">
                    <div class="nx-db-host-top">
                        <span class="nx-db-host-icon"><i class="fa fa-folder-open"></i></span>
                        <span class="nx-db-host-name"><strong>{{ $mount->name }}</strong><small>ID {{ $mount->id }}</small></span>
                        @if($mount->read_only)<span class="nx-st-badge"><i class="fa fa-lock"></i> Kun læse</span>@endif
                        @if($mount->user_mountable)<span class="nx-st-badge nx-st-badge--accent"><i class="fa fa-user"></i> Kunder</span>@endif
                    </div>
                    <div class="nx-mt-path">
                        <code title="Kilde på noden">{{ $mount->source }}</code>
                        <i class="fa fa-long-arrow-right"></i>
                        <code title="Mål i containeren">{{ $mount->target }}</code>
                    </div>
                    <dl class="nx-db-facts" style="grid-template-columns:repeat(3,1fr)">
                        <div><dt>Eggs</dt><dd>{{ $mount->eggs_count }}</dd></div>
                        <div><dt>Nodes</dt><dd>{{ $mount->nodes_count }}</dd></div>
                        <div><dt>Servere</dt><dd>{{ $mount->servers_count }}</dd></div>
                    </dl>
                    <span class="nx-db-host-open">Åbn mount <i class="fa fa-arrow-right"></i></span>
                </a>
            @endforeach
        </div>
    @endif
</div>

<dialog class="nx-st nx-db-dialog" id="nx-mt-dialog" aria-labelledby="nx-mt-title" @if($reopen) data-open-on-load @endif>
    <form action="{{ route('admin.mounts') }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-folder-open"></i></span>
            <div><h2 id="nx-mt-title">Nyt mount</h2><p>Del en mappe fra noden med serverne.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body" style="display:grid;gap:14px">
            @if($errors->any())<div class="nx-st-alert nx-st-alert--bad" style="margin:0"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>@endif
            <div class="nx-st-field"><label for="pName">Navn</label><input type="text" id="pName" name="name" value="{{ old('name') }}" required placeholder="fx Delte maps"><p class="nx-st-hint">Unikt navn.</p></div>
            <div class="nx-st-field"><label for="pDescription">Beskrivelse <span class="nx-st-opt">valgfri</span></label><textarea id="pDescription" name="description" rows="2" maxlength="190" style="min-height:70px">{{ old('description') }}</textarea></div>
            <div class="nx-st-grid">
                <div class="nx-st-field"><label for="pSource">Kilde <span class="nx-st-opt">på noden</span></label><input type="text" id="pSource" name="source" value="{{ old('source') }}" required class="nx-st-mono" placeholder="/srv/shared"></div>
                <div class="nx-st-field"><label for="pTarget">Mål <span class="nx-st-opt">i containeren</span></label><input type="text" id="pTarget" name="target" value="{{ old('target') }}" required class="nx-st-mono" placeholder="/home/container/shared"></div>
            </div>
            <div class="nx-st-grid">
                <div class="nx-st-field"><span class="nx-st-label">Adgang</span>
                    <div class="nx-st-seg nx-st-seg--block">
                        <label><input type="radio" name="read_only" value="0" @checked(old('read_only', '0') === '0')><span>Læs og skriv</span></label>
                        <label><input type="radio" name="read_only" value="1" @checked(old('read_only') === '1')><span><i class="fa fa-lock"></i> Kun læse</span></label>
                    </div>
                </div>
                <div class="nx-st-field"><span class="nx-st-label">Kan kunder selv tilføje det?</span>
                    <div class="nx-st-seg nx-st-seg--block">
                        <label><input type="radio" name="user_mountable" value="0" @checked(old('user_mountable', '0') === '0')><span>Nej</span></label>
                        <label><input type="radio" name="user_mountable" value="1" @checked(old('user_mountable') === '1')><span>Ja</span></label>
                    </div>
                </div>
            </div>
            <p class="nx-st-hint" style="margin:0">Bagefter vælger du, hvilke eggs og nodes mountet gælder for.</p>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annuller</button>
            <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Opret mount</button>
        </div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var d = document.getElementById('nx-mt-dialog');
        function open() { d.showModal ? d.showModal() : d.setAttribute('open', ''); setTimeout(function () { document.getElementById('pName').focus(); }, 30); }
        function close() { d.close ? d.close() : d.removeAttribute('open'); }
        document.querySelectorAll('[data-dlg-open]').forEach(function (b) { b.addEventListener('click', open); });
        d.querySelectorAll('[data-dlg-close]').forEach(function (b) { b.addEventListener('click', close); });
        d.addEventListener('click', function (e) { if (e.target === d) close(); });
        if (d.hasAttribute('data-open-on-load')) open();
    })();
    </script>
@endsection
