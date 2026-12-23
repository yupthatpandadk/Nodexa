@extends('layouts.admin')

@section('title', 'Addon Manager')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php $active = collect($addons)->where('enabled', true)->count(); @endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Addon Manager</span></div>
            <h1>Addon Manager</h1>
            <p>Ekstra funktioner, kunderne kan bruge på deres servere.</p>
        </div>
        <span class="nx-st-badge nx-st-badge--good"><i class="fa fa-check"></i> {{ $active }} af {{ count($addons) }} aktive</span>
    </div>

    <div class="nx-ad-grid">
        @foreach($addons as $name => $addon)
            @php $meta = $definitions[$name]; @endphp
            <a href="{{ route('admin.addons.show', $addon->id) }}" @class(['nx-ad-card', 'is-off' => !$addon->enabled]) style="--ad-c:{{ $meta['color'] }};--ad-bg:{{ $meta['background'] }}">
                <div class="nx-ad-top">
                    <span class="nx-ad-icon"><i class="fa {{ $meta['icon'] }}"></i></span>
                    <span class="nx-mg-pill nx-mg-pill--{{ $addon->enabled ? 'good' : 'mute' }}">{{ $addon->enabled ? 'Aktiv' : 'Slået fra' }}</span>
                </div>
                <h2>{{ $meta['title'] }}</h2>
                <p>{{ $meta['description'] }}</p>
                <div class="nx-ad-foot"><span><i class="fa fa-cube"></i> {{ \Pterodactyl\Services\Nodexa\Addons\AddonRegistry::gameLabel($name) }}</span><span class="nx-ad-go">Administrer <i class="fa fa-arrow-right"></i></span></div>
            </a>
        @endforeach
    </div>
</div>
@endsection
