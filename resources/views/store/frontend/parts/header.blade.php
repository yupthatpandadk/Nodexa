{{-- Each frontend pack has a distinct header structure, not only a palette. --}}
<div class="nx-global-header nx-global-header--{{ $nodexaFrontendLayout }}">
@if($nodexaFrontendLayout === 'ember')
    <header class="nx-head-shell nx-head-ember" role="banner">
        <div class="container nx-ember-bar">
            <a class="nx-head-brand" href="{{route('store.home')}}">@if(!empty($nodexaLogoUrl))<img class="nx-ember-logo-img" src="{{ $nodexaLogoUrl }}" alt="">@else<span class="nx-ember-logo"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" aria-hidden="true"><path d="M5 19V5l14 14V5" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>@endif<span>Node<em>xa</em></span></a>
            <nav class="nx-head-links" aria-label="Hovednavigation">
                <a href="{{route('store.hosting')}}" @class(['is-active' => request()->routeIs('store.hosting', 'store.product')])>Game servere</a>
                <a href="{{route('store.vps')}}" @class(['is-active' => request()->routeIs('store.vps*')])>VPS</a>
                <a href="{{route('store.features')}}" @class(['is-active' => request()->routeIs('store.features')])>Platform</a>
                <a href="{{route('store.docs')}}" @class(['is-active' => request()->routeIs('store.docs')])>Docs</a>
                <a href="{{route('store.support')}}" @class(['is-active' => request()->routeIs('store.support', 'knowledgebase.*')])>Support</a>
                <a href="{{route('store.status')}}" @class(['is-active' => request()->routeIs('store.status')])>Status</a>
            </nav>
            <div class="nx-head-actions">@include('store.frontend.parts.nav-actions')</div>
        </div>
    </header>
@elseif($nodexaFrontendLayout === 'latch')
    <header class="nx-head-shell nx-head-latch" role="banner">
        <div class="container nx-latch-onebar">
            <a class="nx-head-brand" href="{{route('store.home')}}"><span class="nx-head-logo">N</span><span>Nodexa</span></a>
            <nav class="nx-head-links" aria-label="Hovednavigation">
                <a href="{{route('store.hosting')}}">Game Servers</a>
                <a href="{{route('store.vps')}}">VPS Hosting</a>
                <a href="{{route('store.features')}}">Platform</a>
                <a href="{{route('store.support')}}">Support</a>
            </nav>
            <div class="nx-head-actions">@include('store.frontend.parts.nav-actions')</div>
        </div>
    </header>
@elseif($nodexaFrontendLayout === 'xlumia')
    <header class="nx-head-shell nx-head-xl" role="banner">
        <div class="container nx-xl-floating">
            <a class="nx-head-brand" href="{{route('store.home')}}"><span class="nx-head-logo">✦</span><span>Nodexa<small>Cloud & Game Servers</small></span></a>
            <nav class="nx-head-links" aria-label="Hovednavigation">@include('store.frontend.parts.nav-links')</nav>
            <div class="nx-head-actions">@include('store.frontend.parts.nav-actions')</div>
        </div>
    </header>
@elseif($nodexaFrontendLayout === 'horizon')
    <header class="nx-head-shell nx-head-horizon" role="banner">
        <div class="nx-horizon-utility">
            <div class="container"><span>NODEXA // CLOUD INFRASTRUCTURE</span><a href="{{route('store.status')}}">Driftsstatus</a><a href="{{route('store.support')}}">Hjælp & support</a></div>
        </div>
        <div class="container nx-horizon-main">
            <a class="nx-head-brand" href="{{route('store.home')}}"><span class="nx-head-logo">N</span><span>Nodexa<small>GAME SERVER CLOUD</small></span></a>
            <div class="nx-head-actions">@include('store.frontend.parts.nav-actions')</div>
        </div>
        <nav class="nx-horizon-navigation" aria-label="Hovednavigation"><div class="container nx-head-links">@include('store.frontend.parts.nav-links')</div></nav>
    </header>
@elseif($nodexaFrontendLayout === 'dinonode')
    <header class="nx-head-shell nx-head-dino" role="banner">
        <div class="container nx-dino-primary">
            <a class="nx-head-brand" href="{{route('store.home')}}"><span class="nx-head-logo">N</span><span>Nodexa<small>POWERED GAME HOSTING</small></span></a>
            <nav class="nx-head-links" aria-label="Hovednavigation">@include('store.frontend.parts.nav-links')</nav>
            <div class="nx-head-actions">@include('store.frontend.parts.nav-actions')</div>
        </div>
        <div class="nx-dino-games"><div class="container"><span>SERVER KATEGORIER</span><a href="{{route('store.hosting')}}">Minecraft & Games</a><a href="{{route('store.vps')}}">VPS Cloud</a><a href="{{route('store.features')}}">Kontrolpanel</a></div></div>
    </header>
@endif
    <details class="nx-mobile-menu">
        <summary aria-label="Åbn navigation"><span>☰</span> Menu</summary>
        <nav aria-label="Mobilnavigation">@include('store.frontend.parts.nav-links')</nav>
        <div class="nx-mobile-actions">@include('store.frontend.parts.nav-actions')</div>
    </details>
</div>
