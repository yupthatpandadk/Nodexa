@extends('layouts.admin')

@section('title')
    Database Hosts &rarr; {{ $host->name }}
@endsection

@section('content-header')
@endsection

@section('content')
@php $node = $host->node_id ? $locations->flatMap->nodes->firstWhere('id', $host->node_id) : null; @endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent1">
<link rel="stylesheet" href="{{ asset('css/nodexa-databases.css') }}?v=1a">

<div class="nx-st nx-db">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.databases') }}">Database Hosts</a><i class="fa fa-angle-right"></i><span>{{ $host->name }}</span></div>
            <h1>{{ $host->name }}</h1>
            <p>Forbindelse, login og de databaser, der ligger på denne host.</p>
        </div>
        <a href="{{ route('admin.databases') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle hosts</a>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-plug"></i><span><small>Adresse</small><strong class="nx-st-mono">{{ $host->host }}:{{ $host->port }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-user"></i><span><small>Bruger</small><strong>{{ $host->username }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-database"></i><span><small>Databaser</small><strong>{{ $databases->total() }}</strong></span></div>
    </div>

    <form action="{{ route('admin.databases.view', $host->id) }}" method="POST" data-nx-dirty>
        @csrf
        <div class="nx-st-cols nx-st-cols--even">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-plug"></i></span>
                    <div><h2>Forbindelse</h2><p>Hvordan panelet når MySQL-serveren.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="pName">Navn</label>
                        <input type="text" id="pName" name="name" maxlength="60" value="{{ old('name', $host->name) }}">
                    </div>
                    <div class="nx-db-hostport" style="margin-top:14px">
                        <div class="nx-st-field">
                            <label for="pHost">Host</label>
                            <input type="text" id="pHost" name="host" value="{{ old('host', $host->host) }}" spellcheck="false">
                        </div>
                        <div class="nx-st-field">
                            <label for="pPort">Port</label>
                            <input type="number" id="pPort" name="port" min="1" max="65535" value="{{ old('port', $host->port) }}">
                        </div>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="pNodeId">Node <span class="nx-st-opt">valgfri</span></label>
                        <select name="node_id" id="pNodeId">
                            <option value="">Ingen</option>
                            @foreach($locations as $location)
                                <optgroup label="{{ $location->short }}">
                                    @foreach($location->nodes as $n)
                                        <option value="{{ $n->id }}" @selected((string) old('node_id', $host->node_id) === (string) $n->id)>{{ $n->name }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <p class="nx-st-hint">Standard-host for nye databaser på servere på denne node.</p>
                    </div>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-key"></i></span>
                    <div><h2>Login</h2><p>Kontoen der opretter databaser og brugere.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="pUsername">Brugernavn</label>
                        <input type="text" name="username" id="pUsername" value="{{ old('username', $host->username) }}" autocomplete="off" spellcheck="false">
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="pPassword">Adgangskode</label>
                        <div class="nx-st-secret">
                            <input type="password" name="password" id="pPassword" placeholder="Uændret" autocomplete="new-password">
                            <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="pPassword" aria-label="Vis eller skjul adgangskoden" aria-pressed="false"><i class="fa fa-eye"></i></button>
                        </div>
                        <p class="nx-st-hint">Lad feltet være tomt for at beholde den nuværende.</p>
                    </div>
                    <div class="nx-db-warn" style="margin-top:16px">
                        <p><i class="fa fa-exclamation-triangle"></i> Kontoen skal have <code>WITH GRANT OPTION</code>. Brug ikke panelets egen MySQL-konto.</p>
                    </div>
                </div>
            </section>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Ændringer testes mod hosten, når du gemmer.</span></p>
            <div class="nx-st-actions">
                <button name="_method" value="DELETE" class="nx-st-btn nx-st-btn--ghost nx-st-btn--danger"
                        @if($databases->total() > 0) disabled title="Flyt eller slet de {{ $databases->total() }} databaser først" @else onclick="return confirm('Slet database hosten {{ addslashes($host->name) }}?');" @endif>
                    <i class="fa fa-trash-o"></i> Slet host
                </button>
                <button name="_method" value="PATCH" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button>
            </div>
        </div>
    </form>

    <section class="nx-st-card" style="margin-top:18px">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-database"></i></span>
            <div><h2>Databaser</h2><p>Kundedatabaser på denne host.</p></div>
            <span class="nx-st-badge">{{ $databases->total() }}</span>
        </div>
        <div class="nx-st-card-body">
            @if($databases->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-database"></i>Der er ingen databaser på denne host endnu.</div>
            @else
                <div class="nx-db-table" role="table" aria-label="Databaser">
                    <div class="nx-db-tr nx-db-tr--head" role="row">
                        <span role="columnheader">Server</span><span role="columnheader">Database</span><span role="columnheader">Bruger</span><span role="columnheader">Adgang fra</span><span role="columnheader">Forbindelser</span><span></span>
                    </div>
                    @foreach($databases as $database)
                        @php $server = $database->getRelation('server'); @endphp
                        <div class="nx-db-tr" role="row">
                            <span role="cell" class="nx-db-server"><a href="{{ route('admin.servers.view', $server->id) }}"><i class="fa fa-gamepad"></i> {{ $server->name }}</a></span>
                            <span role="cell" data-label="Database"><code>{{ $database->database }}</code></span>
                            <span role="cell" data-label="Bruger"><code>{{ $database->username }}</code></span>
                            <span role="cell" data-label="Adgang fra">{{ $database->remote === '%' ? 'Alle (%)' : $database->remote }}</span>
                            <span role="cell" data-label="Forbindelser">{{ $database->max_connections ?: 'Ubegrænset' }}</span>
                            <span role="cell"><a href="{{ route('admin.servers.view.database', $server->id) }}" class="nx-st-btn nx-st-btn--sm">Administrer</a></span>
                        </div>
                    @endforeach
                </div>
                @if($databases->hasPages())
                    <div class="nx-db-pages">{!! $databases->render() !!}</div>
                @endif
            @endif
        </div>
    </section>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
@endsection
