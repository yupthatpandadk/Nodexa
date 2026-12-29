{{-- Each frontend pack has a distinct header structure, not only a palette. --}}
@php($nodexaNavItems = app(\Pterodactyl\Services\Nodexa\NavigationService::class)->visible())
<div class="nx-global-header nx-global-header--{{ $nodexaFrontendLayout }}">
@if($nodexaFrontendLayout === 'ember')
    <header class="nx-head-shell nx-head-ember" role="banner">
        <div class="container nx-ember-bar">
            <a class="nx-head-brand" href="{{route('store.home')}}">@if(!empty($nodexaLogoUrl))<img class="nx-ember-logo-img" src="{{ $nodexaLogoUrl }}" alt="">@else<span class="nx-ember-logo"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" aria-hidden="true"><path d="M5 19V5l14 14V5" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>@endif<span>Node<em>xa</em></span></a>
            <nav class="nx-head-links" aria-label="Hovednavigation">
                @foreach($nodexaNavItems as $navItem)
                    <a href="{{ $navItem['url'] }}" @class(['is-active' => \Pterodactyl\Services\Nodexa\NavigationService::isActive($navItem, request()->path())]) @if($navItem['new_tab']) target="_blank" rel="noopener" @endif>{{ $navItem['label'] }}</a>
                @endforeach
            </nav>
            <div class="nx-head-actions">@include('store.frontend.parts.nav-actions')</div>
            <details class="nx-ember-burger">
                <summary aria-label="Åbn menu"><span class="nx-ember-burger-icon" aria-hidden="true"><i></i><i></i><i></i></span></summary>
                <div class="nx-ember-drawer">
                    <nav aria-label="Mobilnavigation">
                        @foreach($nodexaNavItems as $navItem)
                            <a href="{{ $navItem['url'] }}" @class(['is-active' => \Pterodactyl\Services\Nodexa\NavigationService::isActive($navItem, request()->path())]) @if($navItem['new_tab']) target="_blank" rel="noopener" @endif>{{ $navItem['label'] }}<span aria-hidden="true">→</span></a>
                        @endforeach
                    </nav>
                    @if(count(\Pterodactyl\Services\Nodexa\Currencies::enabled()) > 1)
                        <div class="nx-ember-drawer-currency"><span>Vis priser i</span>@include('store.partials.currency-picker')</div>
                    @endif
                    @auth
                        <div class="nx-ember-drawer-wallet">
                            <span>Wallet</span>
                            <strong>{{ number_format($nodexaWalletBalanceCents / 100, 2, ',', '.') }} kr.</strong>
                        </div>
                        <div class="nx-ember-drawer-grid">
                            <a href="{{ route('store.client') }}">Kundeområde</a>
                            <a href="{{ route('store.client.platform') }}">Nodexa Workspace</a>
                            @if(auth()->user()->hasAdminAccess())<a href="{{ route('admin.platform') }}">Administration</a>@endif
                            <a href="{{ route('store.client.servers') }}">Mine servere</a>
                            <a href="{{ route('store.orders') }}">Ordrer</a>
                            <a href="{{ route('store.client.billing') }}">Fakturaer</a>
                            <a href="/cart">Kurv @if($nodexaCartCount > 0)<b>{{ $nodexaCartCount }}</b>@endif</a>
                            <a href="{{ route('store.client.tickets') }}">Tickets</a>
                        </div>
                        <a class="nx-ember-drawer-primary" href="{{ route('store.client.platform') }}">Åbn Workspace ↗</a>
                        <form method="POST" action="{{ route('auth.logout') }}">@csrf<button type="submit" class="nx-ember-drawer-logout">Log ud</button></form>
                    @else
                        <div class="nx-ember-drawer-grid">
                            <a href="/auth/login">Log ind</a>
                            <a href="/auth/register">Opret konto</a>
                        </div>
                        <a class="nx-ember-drawer-primary" href="{{ route('store.hosting') }}">Se serverpakker →</a>
                    @endauth
                </div>
            </details>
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
@if($nodexaFrontendLayout !== 'ember')
    <details class="nx-mobile-menu">
        <summary aria-label="Åbn navigation"><span>☰</span> Menu</summary>
        <nav aria-label="Mobilnavigation">@include('store.frontend.parts.nav-links')</nav>
        <div class="nx-mobile-actions">@include('store.frontend.parts.nav-actions')</div>
    </details>
@endif
</div>
