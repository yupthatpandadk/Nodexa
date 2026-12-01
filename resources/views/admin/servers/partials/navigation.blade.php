{{-- Shared header + tabs for admin/servers/view/*. Expects $server; tab is taken from the current route. --}}
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-node-view.css') }}?v=1a">
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
@php
    /** @var \Pterodactyl\Models\Server $server */
    $router = app('router');
    $nxServerTabs = [
        'admin.servers.view' => ['info-circle', 'Oversigt', true],
        'admin.servers.view.details' => ['pencil', 'Detaljer', $server->isInstalled()],
        'admin.servers.view.build' => ['sliders', 'Ressourcer', $server->isInstalled()],
        'admin.servers.view.startup' => ['play-circle-o', 'Opstart', $server->isInstalled()],
        'admin.servers.view.database' => ['database', 'Databaser', $server->isInstalled()],
        'admin.servers.view.mounts' => ['hdd-o', 'Mounts', $server->isInstalled()],
        'admin.servers.view.manage' => ['wrench', 'Administrér', true],
        'admin.servers.view.delete' => ['trash-o', 'Slet', true],
    ];
    if ($server->isSuspended()) {
        [$nxSvState, $nxSvLabel, $nxSvDot] = ['is-warn', 'Suspenderet', 'is-warn'];
    } elseif ($server->status === \Pterodactyl\Models\Server::STATUS_INSTALLING) {
        [$nxSvState, $nxSvLabel, $nxSvDot] = ['is-info', 'Installerer', 'is-wait'];
    } elseif (in_array($server->status, [\Pterodactyl\Models\Server::STATUS_INSTALL_FAILED, \Pterodactyl\Models\Server::STATUS_REINSTALL_FAILED], true)) {
        [$nxSvState, $nxSvLabel, $nxSvDot] = ['is-bad', 'Installation fejlede', 'is-bad'];
    } else {
        [$nxSvState, $nxSvLabel, $nxSvDot] = ['is-ok', 'Installeret', 'is-ok'];
    }
@endphp
<div class="nx-nv-head">
    <div class="nx-nv-id">
        <span class="nx-nv-status {{ $nxSvState }}" title="{{ $nxSvLabel }}">
            <i class="fa fa-gamepad"></i><span class="nx-mg-dot {{ $nxSvDot }}"></span>
        </span>
        <div style="min-width:0">
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.servers') }}">Servere</a><i class="fa fa-angle-right"></i><span>{{ $server->name }}</span></div>
            <h1>{{ $server->name }}</h1>
            <div class="nx-nv-meta">
                <span>{{ $nxSvLabel }}</span>
                <span><i class="fa fa-user"></i> {{ $server->user->username }}</span>
                <span><i class="fa fa-server"></i> {{ $server->node->name }}</span>
                <span><i class="fa fa-cube"></i> {{ $server->egg->name }}</span>
                @if($server->allocation)
                    <span class="nx-st-mono"><i class="fa fa-plug"></i> {{ $server->allocation->alias }}:{{ $server->allocation->port }}</span>
                @endif
            </div>
        </div>
    </div>
    <div class="nx-sv-actions">
        <a href="/server/{{ $server->uuidShort }}" target="_blank" rel="noopener" class="nx-st-btn"><i class="fa fa-external-link"></i> Åbn server</a>
    </div>
</div>
<nav class="nx-st-tabs nx-nv-tabs nx-sv-tabs" aria-label="Server">
    @foreach($nxServerTabs as $route => [$icon, $label, $show])
        @continue(! $show)
        @php $active = $router->currentRouteNamed($route); @endphp
        <a href="{{ route($route, $server->id) }}" @class(['nx-st-tab', 'is-active' => $active, 'nx-sv-tab--danger' => $route === 'admin.servers.view.delete']) @if($active) aria-current="page" @endif>
            <span class="nx-st-tab-icon"><i class="fa fa-{{ $icon }}"></i></span><span><strong>{{ $label }}</strong></span>
        </a>
    @endforeach
</nav>
@if(session('success'))
    <div class="nx-st-alert nx-st-alert--good" role="status"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
@endif
