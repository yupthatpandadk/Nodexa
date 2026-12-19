@extends('layouts.admin')

@section('title')
    Nodes
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $size = function ($mib) {
        $mib = (int) $mib;
        if ($mib >= 1048576) return rtrim(rtrim(number_format($mib / 1048576, 1, ',', '.'), '0'), ',') . ' TiB';
        if ($mib >= 1024) return rtrim(rtrim(number_format($mib / 1024, 1, ',', '.'), '0'), ',') . ' GiB';
        return $mib . ' MiB';
    };
    $filter = request()->input('filter.name');
@endphp
@include('partials.admin.manage-assets')

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Nodes</span></div>
            <h1>Nodes</h1>
            <p>Maskinerne der kører Nodexa Engine (eller Wings) og kundernes servere.</p>
        </div>
        <a href="{{ route('admin.nodes.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Ny node</a>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-sitemap"></i><span><small>Nodes</small><strong>{{ $nodes->total() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-heartbeat"></i><span><small>Online</small><strong id="nx-nodes-online">…</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-gamepad"></i><span><small>Servere</small><strong>{{ $nodes->sum('servers_count') }}</strong></span></div>
    </div>

    <div class="nx-mg-toolbar">
        <form action="{{ route('admin.nodes') }}" method="GET" class="nx-mg-search" role="search">
            <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" name="filter[name]" value="{{ $filter }}" placeholder="Søg på navn"></div>
            <button type="submit" class="nx-st-btn">Søg</button>
            @if($filter)<a href="{{ route('admin.nodes') }}" class="nx-st-btn nx-st-btn--ghost">Ryd</a>@endif
        </form>
    </div>

    @if($nodes->isEmpty())
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
            <span><i class="fa fa-sitemap"></i></span>
            <h2>{{ $filter ? 'Ingen nodes matcher' : 'Ingen nodes endnu' }}</h2>
            <p>{{ $filter ? 'Prøv et andet navn.' : 'Tilføj din første node for at kunne oprette servere.' }}</p>
            @unless($filter)<a href="{{ route('admin.nodes.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Ny node</a>@endunless
        </div></div></section>
    @else
        <div class="nx-mg-list">
            @foreach($nodes as $node)
                <div class="nx-mg-row nx-mg-row--node">
                    <div class="nx-mg-main">
                        <span class="nx-mg-icon" data-ping="{{ route('admin.nodes.health', $node->id) }}" title="Tjekker…"><span class="nx-mg-dot is-wait"></span></span>
                        <span>
                            <strong><a href="{{ route('admin.nodes.view', $node->id) }}">{{ $node->name }}</a></strong>
                            <small data-ping-text>{{ $node->fqdn }}</small>
                        </span>
                    </div>
                    <div class="nx-mg-cell"><small>Location</small><span>{{ $node->location->short }}</span></div>
                    <div class="nx-mg-cell"><small>RAM · Disk</small><span>{{ $size($node->memory) }} · {{ $size($node->disk) }}</span></div>
                    <div class="nx-mg-cell"><small>Servere</small><a href="{{ route('admin.nodes.view.servers', $node->id) }}">{{ $node->servers_count }}</a></div>
                    <div class="nx-mg-chips">
                        @if($node->maintenance_mode)<span class="nx-mg-pill nx-mg-pill--warn"><i class="fa fa-wrench"></i> Vedligehold</span>@endif
                        <span class="nx-mg-pill nx-mg-pill--{{ $node->scheme === 'https' ? 'good' : 'bad' }}"><i class="fa fa-{{ $node->scheme === 'https' ? 'lock' : 'unlock' }}"></i> {{ $node->scheme === 'https' ? 'SSL' : 'Ingen SSL' }}</span>
                        <span class="nx-mg-pill nx-mg-pill--mute"><i class="fa fa-{{ $node->public ? 'eye' : 'eye-slash' }}"></i> {{ $node->public ? 'Offentlig' : 'Privat' }}</span>
                    </div>
                    <div class="nx-mg-actions"><a href="{{ route('admin.nodes.view', $node->id) }}" class="nx-st-btn nx-st-btn--sm">Åbn <i class="fa fa-angle-right"></i></a></div>
                </div>
            @endforeach
        </div>
        @if($nodes->hasPages())
            <div class="nx-mg-pages">{!! $nodes->appends(['filter' => request()->input('filter')])->render() !!}</div>
        @endif
    @endif
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var cells = document.querySelectorAll('[data-ping]');
        var online = document.getElementById('nx-nodes-online');
        function ping() {
            var done = 0, up = 0;
            if (!cells.length) { online.textContent = '0/0'; return; }
            cells.forEach(function (cell) {
                var dot = cell.querySelector('.nx-mg-dot');
                var text = cell.parentNode.querySelector('[data-ping-text]');
                var fqdn = text.getAttribute('data-fqdn') || text.textContent;
                text.setAttribute('data-fqdn', fqdn);
                $.ajax({ type: 'GET', url: cell.getAttribute('data-ping'), timeout: 7000 })
                    .done(function (data) {
                        up++;
                        dot.className = 'nx-mg-dot is-ok';
                        var daemon = '';
                        if (data.version) {
                            daemon = String(data.version).indexOf('nodexa-') === 0
                                ? 'Engine ' + String(data.version).slice(7)
                                : 'Wings ' + data.version;
                        }
                        cell.title = daemon ? 'Online · ' + daemon : 'Online';
                        text.textContent = fqdn + (daemon ? ' · ' + daemon : '');
                    })
                    .fail(function (error) {
                        var msg = 'Offline · panelet kan ikke nå noden.';
                        try { msg = error.responseJSON.errors[0].detail || msg; } catch (e) {}
                        dot.className = 'nx-mg-dot is-bad';
                        cell.title = msg;
                        text.textContent = 'Offline · ' + fqdn;
                    })
                    .always(function () {
                        if (++done === cells.length) { online.textContent = up + '/' + cells.length; setTimeout(ping, 15000); }
                    });
            });
        }
        ping();
    })();
    </script>
@endsection
