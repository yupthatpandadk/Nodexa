@extends('layouts.admin')

@section('title')
    Servers
@endsection

@section('content-header')
@endsection

@section('content')
@php $filter = request()->input('filter')['*'] ?? ''; $filters = request()->input('filter', []); @endphp
@include('partials.admin.manage-assets')

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Servers</span></div>
            <h1>Servers</h1>
            <p>Alle kundeservere på dine nodes.</p>
        </div>
        <a href="{{ route('admin.servers.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Ny server</a>
    </div>

    <div class="nx-mg-toolbar">
        <form action="{{ route('admin.servers') }}" method="GET" class="nx-mg-search" role="search">
            <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" name="filter[*]" value="{{ $filter }}" placeholder="Søg på navn, UUID, ejer eller IP"></div>
            <button type="submit" class="nx-st-btn">Søg</button>
            @if(count(array_filter((array) $filters)))<a href="{{ route('admin.servers') }}" class="nx-st-btn nx-st-btn--ghost">Ryd</a>@endif
        </form>
        <span class="nx-mg-count">{{ $servers->total() }} {{ $servers->total() === 1 ? 'server' : 'servere' }}</span>
    </div>

    @if($servers->isEmpty())
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
            <span><i class="fa fa-gamepad"></i></span>
            <h2>{{ count(array_filter((array) $filters)) ? 'Ingen servere matcher' : 'Ingen servere endnu' }}</h2>
            <p>{{ count(array_filter((array) $filters)) ? 'Prøv en anden søgning.' : 'Opret den første server til en kunde.' }}</p>
        </div></div></section>
    @else
        <div class="nx-mg-list">
            @foreach($servers as $server)
                @php
                    [$state, $tone, $icon] = $server->isSuspended() ? ['Suspenderet', 'bad', 'ban']
                        : (! $server->isInstalled() ? ['Installerer', 'warn', 'spinner'] : ['Aktiv', 'good', 'check']);
                    $conn = ($server->allocation->alias ?? '?') . ':' . ($server->allocation->port ?? '?');
                @endphp
                <div class="nx-mg-row nx-mg-row--server" data-server="{{ $server->uuidShort }}">
                    <div class="nx-mg-main">
                        <span class="nx-mg-icon"><span class="nx-mg-dot is-{{ $tone === 'good' ? 'ok' : $tone }}"></span></span>
                        <span>
                            <strong><a href="{{ route('admin.servers.view', $server->id) }}">{{ $server->name }}</a></strong>
                            <small title="{{ $server->uuid }}">{{ $server->uuidShort }} · ID {{ $server->id }}</small>
                        </span>
                    </div>
                    <div class="nx-mg-cell"><small>Ejer</small>@if($server->user)<a href="{{ route('admin.users.view', $server->user->id) }}">{{ $server->user->username }}</a>@else<span>–</span>@endif</div>
                    <div class="nx-mg-cell nx-mg-cell--node"><small>Node</small><a href="{{ route('admin.nodes.view', $server->node->id) }}">{{ $server->node->name }}</a></div>
                    <div class="nx-mg-cell nx-mg-wide"><small>Forbindelse</small><button type="button" class="nx-mg-copy" data-copy="{{ $conn }}" title="Kopiér"><span>{{ $conn }}</span><i class="fa fa-clone"></i></button></div>
                    <div><span class="nx-mg-pill nx-mg-pill--{{ $tone }}"><i class="fa fa-{{ $icon }}"></i> {{ $state }}</span></div>
                    <div class="nx-mg-actions">
                        <a class="nx-st-btn nx-st-btn--sm" href="/server/{{ $server->uuidShort }}" title="Åbn i kontrolpanelet"><i class="fa fa-terminal"></i><span class="sr-only"> Konsol</span></a>
                        <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.servers.view', $server->id) }}">Administrer</a>
                    </div>
                </div>
            @endforeach
        </div>
        @if($servers->hasPages())
            <div class="nx-mg-pages">{!! $servers->appends(['filter' => request()->input('filter')])->render() !!}</div>
        @endif
    @endif
</div>
@endsection

@section('footer-scripts')
    @parent
    @include('partials.admin.manage-copy')
@endsection
