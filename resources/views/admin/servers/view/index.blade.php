@extends('layouts.admin')

@section('title')
    {{ $server->name }}
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $gib = fn (int $mib) => $mib >= 1024 ? rtrim(rtrim(number_format($mib / 1024, 1, ',', '.'), '0'), ',') . ' GiB' : $mib . ' MiB';
    $swap = $server->swap === -1 ? 'Ubegrænset' : ($server->swap === 0 ? 'Slået fra' : $gib($server->swap));
@endphp
<div class="nx-st nx-db nx-mg nx-nv nx-sv">
    @include('admin.servers.partials.navigation')

    @if($server->isSuspended())
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-pause-circle"></i><p><strong>Serveren er suspenderet.</strong> Ejeren kan ikke starte den eller se filerne. Ophæv det under <a href="{{ route('admin.servers.view.manage', $server->id) }}">Administrér</a>.</p></div>
    @elseif(! $server->isInstalled())
        <div class="nx-st-alert nx-st-alert--info"><i class="fa fa-refresh fa-spin"></i><p><strong>Serveren installeres.</strong> De fleste faner bliver tilgængelige, når installationen er færdig.</p></div>
    @endif

    <div class="nx-nv-meters nx-sv-meters">
        <div class="nx-nv-meter"><div class="nx-nv-meter-top"><span>RAM</span><i class="fa fa-microchip"></i></div><strong>{{ $server->memory === 0 ? 'Ubegrænset' : $gib($server->memory) }}</strong><p>Swap: {{ $swap }}</p></div>
        <div class="nx-nv-meter"><div class="nx-nv-meter-top"><span>Disk</span><i class="fa fa-hdd-o"></i></div><strong>{{ $server->disk === 0 ? 'Ubegrænset' : $gib($server->disk) }}</strong><p>Block IO-vægt: {{ $server->io }}</p></div>
        <div class="nx-nv-meter"><div class="nx-nv-meter-top"><span>CPU</span><i class="fa fa-tachometer"></i></div><strong>{{ $server->cpu === 0 ? 'Ubegrænset' : $server->cpu . '%' }}</strong><p>{{ $server->cpu > 0 ? '≈ ' . rtrim(rtrim(number_format($server->cpu / 100, 2, ',', ''), '0'), ',') . ' tråde' : 'Ingen grænse sat' }}{{ $server->threads ? ' · fastlåst til ' . $server->threads : '' }}</p></div>
        <div class="nx-nv-meter"><div class="nx-nv-meter-top"><span>Grænser</span><i class="fa fa-th-large"></i></div><strong>{{ $server->database_limit ?? 0 }} · {{ $server->allocation_limit ?? 0 }} · {{ $server->backup_limit ?? 0 }}</strong><p>Databaser · porte · backups</p></div>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-id-card-o"></i></span>
                    <div><h2>Identitet</h2><p>Id'er og forbindelse. Klik for at kopiere.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <dl class="nx-nv-facts">
                        <div><dt>Internt id</dt><dd><button type="button" class="nx-mg-copy" data-copy="{{ $server->id }}"><span>{{ $server->id }}</span><i class="fa fa-clone"></i></button></dd></div>
                        <div><dt>Eksternt id</dt><dd>@if(is_null($server->external_id))<span class="nx-sv-none">Ikke sat</span>@else<button type="button" class="nx-mg-copy" data-copy="{{ $server->external_id }}"><span>{{ $server->external_id }}</span><i class="fa fa-clone"></i></button>@endif</dd></div>
                        <div style="grid-column:1/-1"><dt>UUID / Docker-container</dt><dd><button type="button" class="nx-mg-copy" data-copy="{{ $server->uuid }}"><span>{{ $server->uuid }}</span><i class="fa fa-clone"></i></button></dd></div>
                        <div><dt>Adresse</dt><dd>@if($server->allocation)<button type="button" class="nx-mg-copy" data-copy="{{ $server->allocation->ip }}:{{ $server->allocation->port }}"><span>{{ $server->allocation->ip }}:{{ $server->allocation->port }}</span><i class="fa fa-clone"></i></button>@else<span class="nx-sv-none">Ingen</span>@endif</dd></div>
                        <div><dt>Alias</dt><dd>@if($server->allocation && $server->allocation->alias !== $server->allocation->ip)<button type="button" class="nx-mg-copy" data-copy="{{ $server->allocation->alias }}:{{ $server->allocation->port }}"><span>{{ $server->allocation->alias }}:{{ $server->allocation->port }}</span><i class="fa fa-clone"></i></button>@else<span class="nx-sv-none">Intet alias</span>@endif</dd></div>
                        <div style="grid-column:1/-1"><dt>Egg</dt><dd><a href="{{ route('admin.nests.view', $server->nest_id) }}" style="color:var(--st-muted)">{{ $server->nest->name }}</a> <i class="fa fa-angle-right" style="color:var(--st-dim)"></i> <a href="{{ route('admin.nests.egg.view', $server->egg_id) }}" style="color:var(--st-text)">{{ $server->egg->name }}</a></dd></div>
                    </dl>
                </div>
            </section>
            @if($server->description)
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-align-left"></i></span>
                        <div><h2>Beskrivelse</h2></div>
                    </div>
                    <div class="nx-st-card-body"><p class="nx-nv-desc">{{ $server->description }}</p></div>
                </section>
            @endif
        </div>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-link"></i></span>
                    <div><h2>Tilknyttet</h2></div>
                </div>
                <div class="nx-st-card-body" style="display:grid;gap:10px">
                    <a href="{{ route('admin.users.view', $server->user->id) }}" class="nx-sv-person">
                        <img src="https://www.gravatar.com/avatar/{{ md5(strtolower($server->user->email)) }}?s=80&d=identicon" alt="" loading="lazy">
                        <span><small>Ejer</small><strong>{{ $server->user->username }}</strong><small>{{ $server->user->email }}</small></span>
                        <i class="fa fa-angle-right"></i>
                    </a>
                    <a href="{{ route('admin.nodes.view', $server->node->id) }}" class="nx-sv-person">
                        <span class="nx-sv-ico"><i class="fa fa-server"></i></span>
                        <span><small>Node</small><strong>{{ $server->node->name }}</strong><small>{{ $server->node->fqdn }}</small></span>
                        <i class="fa fa-angle-right"></i>
                    </a>
                </div>
            </section>
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-bolt"></i></span>
                    <div><h2>Genveje</h2></div>
                </div>
                <div class="nx-st-card-body" style="display:grid;gap:8px">
                    <a href="/server/{{ $server->uuidShort }}" target="_blank" rel="noopener" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-terminal"></i> Åbn konsollen</a>
                    @if($server->isInstalled())
                        <a href="{{ route('admin.servers.view.build', $server->id) }}" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-sliders"></i> Ændr ressourcer</a>
                        <a href="{{ route('admin.servers.view.startup', $server->id) }}" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-play-circle-o"></i> Opstart og variabler</a>
                    @endif
                    <a href="{{ route('admin.servers.view.manage', $server->id) }}" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-wrench"></i> Suspendér, geninstallér eller flyt</a>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    @include('partials.admin.manage-copy')
@endsection
