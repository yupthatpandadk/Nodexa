@extends('layouts.admin')

@section('title')
    Users
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $filter = request()->input('filter.email');
    $palette = ['#f97316', '#60a5fa', '#4ade80', '#facc15', '#c084fc', '#f472b6', '#2dd4bf', '#fb7185'];
@endphp
@include('partials.admin.manage-assets')

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Users</span></div>
            <h1>Users</h1>
            <p>Alle konti på panelet. Tryk på en bruger for at redigere eller tildele roller.</p>
        </div>
        <a href="{{ route('admin.users.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-user-plus"></i> Ny bruger</a>
    </div>

    <div class="nx-mg-toolbar">
        <form action="{{ route('admin.users') }}" method="GET" class="nx-mg-search" role="search">
            <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" name="filter[email]" value="{{ $filter }}" placeholder="Søg på e-mail"></div>
            <button type="submit" class="nx-st-btn">Søg</button>
            @if($filter)<a href="{{ route('admin.users') }}" class="nx-st-btn nx-st-btn--ghost">Ryd</a>@endif
        </form>
        <span class="nx-mg-count">{{ $users->total() }} {{ $users->total() === 1 ? 'bruger' : 'brugere' }}</span>
    </div>

    @if($users->isEmpty())
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
            <span><i class="fa fa-users"></i></span>
            <h2>{{ $filter ? 'Ingen brugere matcher' : 'Ingen brugere endnu' }}</h2>
            <p>{{ $filter ? 'Prøv en anden e-mail.' : 'Opret den første bruger.' }}</p>
        </div></div></section>
    @else
        <div class="nx-mg-list">
            @foreach($users as $user)
                @php $full = trim($user->name_first . ' ' . $user->name_last); @endphp
                <div class="nx-mg-row nx-mg-row--user">
                    <div class="nx-mg-main">
                        <span class="nx-mg-avatar" style="background:{{ $palette[$user->id % count($palette)] }}">@if(\Pterodactyl\Services\Nodexa\UserAvatar::hasUpload($user))<img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url($user) }}" alt="" loading="lazy">@else{{ mb_substr($user->name_first ?: $user->username, 0, 1) }}{{ mb_substr($user->name_last, 0, 1) }}@endif</span>
                        <span>
                            <strong><a href="{{ route('admin.users.view', $user->id) }}">{{ $full ?: $user->username }}</a></strong>
                            <small>{{ $user->email }}</small>
                        </span>
                    </div>
                    <div class="nx-mg-cell"><small>Brugernavn</small><span>{{ $user->username }}</span></div>
                    <div class="nx-mg-chips">
                        @if($user->root_admin)<span class="nx-mg-pill nx-mg-pill--warn"><i class="fa fa-star"></i> Admin</span>@endif
                        @if($user->use_totp)<span class="nx-mg-pill nx-mg-pill--good"><i class="fa fa-lock"></i> 2FA</span>@else<span class="nx-mg-pill nx-mg-pill--mute" title="Totrinsbekræftelse er ikke slået til"><i class="fa fa-unlock"></i> Ingen 2FA</span>@endif
                    </div>
                    <div class="nx-mg-cell" title="Servere brugeren ejer"><small>Ejer</small><a href="{{ route('admin.servers', ['filter[owner_id]' => $user->id]) }}">{{ $user->servers_count }}</a></div>
                    <div class="nx-mg-cell" title="Servere brugeren har adgang til som subuser"><small>Adgang</small><span>{{ $user->subuser_of_count }}</span></div>
                    <div class="nx-mg-actions"><a href="{{ route('admin.users.view', $user->id) }}" class="nx-st-btn nx-st-btn--sm">Åbn <i class="fa fa-angle-right"></i></a></div>
                </div>
            @endforeach
        </div>
        @if($users->hasPages())
            <div class="nx-mg-pages">{!! $users->appends(['filter' => request()->input('filter')])->render() !!}</div>
        @endif
    @endif
</div>
@endsection
