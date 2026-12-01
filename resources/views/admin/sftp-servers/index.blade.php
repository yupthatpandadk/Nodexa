@extends('layouts.admin')

@section('title', 'SFTP-filhåndtering')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
<div class="nx-st nx-db nx-mg nx-sv">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>SFTP-filhåndtering</span></div>
            <h1>SFTP-filhåndtering</h1>
            <p>Tilknyt eksterne Windows- og Linux-servere, og redigér deres filer direkte fra Nodexa.</p>
        </div>
    </div>
    @include('partials.admin.flash')

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-hdd-o"></i><span><small>Servere</small><strong>{{ $servers->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-check-circle"></i><span><small>Aktive</small><strong>{{ $servers->where('enabled', true)->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-pause-circle"></i><span><small>Deaktiveret</small><strong>{{ $servers->where('enabled', false)->count() }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-folder-open"></i></span>
                <div><h2>Tilknyttede servere</h2><p>Klik på en server for at åbne filhåndteringen.</p></div>
            </div>
            <div class="nx-st-card-body">
                @if($servers->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-folder-open"></i>Ingen SFTP-servere endnu. Tilføj den første i formularen.</div>
                @else
                    <div class="nx-sv-rows">
                        <div class="nx-sv-row nx-sv-row--mount nx-sv-row--head"><span>Navn</span><span>Forbindelse</span><span>Rodmappe</span><span>Status</span><span></span></div>
                        @foreach($servers as $server)
                            <div class="nx-sv-row nx-sv-row--mount">
                                <span><a href="{{ route('admin.sftp-servers.files', $server) }}" style="text-decoration:none"><strong>{{ $server->name }}</strong></a><small>{{ $server->username }}</small></span>
                                <span class="nx-st-mono">{{ $server->host }}:{{ $server->port }}</span>
                                <span class="nx-st-mono" title="{{ $server->root_path }}">{{ $server->root_path }}</span>
                                <span>@if($server->enabled)<span class="nx-mg-pill nx-mg-pill--good">Aktiv</span>@else<span class="nx-mg-pill nx-mg-pill--mute">Deaktiveret</span>@endif</span>
                                <span class="nx-sv-row-act">
                                    <a href="{{ route('admin.sftp-servers.files', $server) }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--primary"><i class="fa fa-folder-open"></i> Filer</a>
                                    <form method="POST" action="{{ route('admin.sftp-servers.test', $server) }}">@csrf<button type="submit" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" title="Test forbindelse" aria-label="Test forbindelse til {{ $server->name }}"><i class="fa fa-plug"></i></button></form>
                                    <form method="POST" action="{{ route('admin.sftp-servers.delete', $server) }}" onsubmit="return confirm('Fjern serveren fra Nodexa? Filerne på serveren slettes ikke.')">@csrf @method('DELETE')<button type="submit" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" title="Fjern" aria-label="Fjern {{ $server->name }}"><i class="fa fa-trash-o"></i></button></form>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <form method="POST" action="{{ route('admin.sftp-servers.store') }}" class="nx-st-card">
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-plus"></i></span>
                <div><h2>Tilføj server</h2><p>Forbindelsen testes, når du gemmer.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-field">
                    <label for="sf-name">Navn</label>
                    <input id="sf-name" type="text" name="name" value="{{ old('name') }}" placeholder="Fx FiveM Windows VM" required>
                </div>
                <div class="nx-st-grid" style="margin-top:14px;grid-template-columns:minmax(0,1fr) 110px">
                    <div class="nx-st-field">
                        <label for="sf-host">Host / IP</label>
                        <input id="sf-host" type="text" name="host" value="{{ old('host') }}" placeholder="10.10.10.25" spellcheck="false" required>
                    </div>
                    <div class="nx-st-field">
                        <label for="sf-port">Port</label>
                        <input id="sf-port" type="number" name="port" value="{{ old('port', 22) }}" min="1" max="65535" required>
                    </div>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="sf-user">Brugernavn</label>
                    <input id="sf-user" type="text" name="username" value="{{ old('username') }}" autocomplete="off" spellcheck="false" required>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="sf-pass">Adgangskode</label>
                    <div class="nx-st-secret">
                        <input id="sf-pass" type="password" name="password" autocomplete="new-password" required>
                        <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="sf-pass" aria-label="Vis eller skjul adgangskoden" aria-pressed="false"><i class="fa fa-eye"></i></button>
                    </div>
                    <p class="nx-st-hint">Gemmes krypteret i databasen.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="sf-root">Rodmappe</label>
                    <input id="sf-root" type="text" name="root_path" class="nx-st-mono" value="{{ old('root_path', '/') }}" placeholder="/C:/FiveM/server-data" spellcheck="false" required>
                    <p class="nx-st-hint">Filhåndteringen kan kun arbejde inden for denne mappe. På Windows OpenSSH fx <code>/C:/FiveM/server-data</code>.</p>
                </div>
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plug"></i> Tilføj og test</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
@endsection
