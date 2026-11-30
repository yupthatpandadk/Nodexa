@extends('layouts.admin')

@section('title')
    {{ $node->name }}: Servere
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv">
    @include('partials.admin.node-header', ['nodeTab' => 'servers'])

    @if($servers->isEmpty())
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
            <span><i class="fa fa-gamepad"></i></span>
            <h2>Ingen servere på denne node</h2>
            <p>Servere, du opretter på {{ $node->name }}, vises her.</p>
            <a href="{{ route('admin.servers.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Opret server</a>
        </div></div></section>
    @else
        <div class="nx-mg-toolbar">
            <div class="nx-mg-search"><div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-nv-search" placeholder="Søg på navn, ejer eller spil (denne side)" autocomplete="off"></div></div>
            <span class="nx-mg-count">{{ $servers->total() }} {{ $servers->total() === 1 ? 'server' : 'servere' }}</span>
        </div>
        <div class="nx-mg-list" id="nx-nv-list">
            @foreach($servers as $server)
                <div class="nx-mg-row nx-mg-row--server" data-server="{{ $server->uuid }}" data-search="{{ mb_strtolower($server->name . ' ' . ($server->user->username ?? '') . ' ' . $server->nest->name . ' ' . $server->egg->name . ' ' . $server->uuidShort) }}">
                    <div class="nx-mg-main">
                        <span class="nx-mg-icon"><i class="fa fa-gamepad"></i></span>
                        <span>
                            <strong><a href="{{ route('admin.servers.view', $server->id) }}">{{ $server->name }}</a></strong>
                            <small title="{{ $server->uuid }}">{{ $server->uuidShort }}</small>
                        </span>
                    </div>
                    <div class="nx-mg-cell"><small>Ejer</small>@if($server->user)<a href="{{ route('admin.users.view', $server->owner_id) }}">{{ $server->user->username }}</a>@else<span>–</span>@endif</div>
                    <div class="nx-mg-cell nx-mg-cell--node"><small>Nest</small><span>{{ $server->nest->name }}</span></div>
                    <div class="nx-mg-cell nx-mg-wide"><small>Egg</small><span>{{ $server->egg->name }}</span></div>
                    <div></div>
                    <div class="nx-mg-actions"><a href="{{ route('admin.servers.view', $server->id) }}" class="nx-st-btn nx-st-btn--sm">Administrer</a></div>
                </div>
            @endforeach
        </div>
        <div class="nx-st-empty" id="nx-nv-none" hidden style="margin-top:10px"><i class="fa fa-search"></i>Ingen servere matcher.</div>
        @if($servers->hasPages())
            <div class="nx-mg-pages">{!! $servers->render() !!}</div>
        @endif
    @endif
</div>
@endsection

@section('footer-scripts')
    @parent
    @stack('nx-node-scripts')
    <script>
    (function () {
        var s = document.getElementById('nx-nv-search'); if (!s) return;
        s.addEventListener('input', function () {
            var t = s.value.trim().toLowerCase(), n = 0;
            document.querySelectorAll('#nx-nv-list .nx-mg-row').forEach(function (r) { var on = !t || r.getAttribute('data-search').indexOf(t) !== -1; r.hidden = !on; if (on) n++; });
            document.getElementById('nx-nv-none').hidden = n > 0;
        });
    })();
    </script>
@endsection
