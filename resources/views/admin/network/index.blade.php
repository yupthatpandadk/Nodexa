@extends('layouts.admin')

@section('title', "Interne IP'er")

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<style>
    .nx-net-row { display:grid; grid-template-columns: minmax(0,1.2fr) minmax(0,1fr) 200px auto; gap:14px; align-items:center; padding:12px 0; border-top:1px solid rgba(255,255,255,.08); }
    .nx-net-row:first-child { border-top:0; }
    @media (max-width: 900px) { .nx-net-row { grid-template-columns: 1fr; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Interne IP'er</span></div>
            <h1>Interne IP'er</h1>
            <p>Kunder med en BungeeCord- eller Velocity-proxy kan se den interne adresse på deres servere, så proxyen kan forbinde til serverne på samme node. Den vises i kundeområdet og under Netværk i serverpanelet.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.network.save') }}">
        @csrf
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-eye"></i></span><div><h2>Vis for kunder</h2><p>Slå fra for at skjule interne adresser for alle kunder.</p></div>
                <label class="nx-st-chip"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])><span><i class="fa fa-check"></i> Vis interne IP'er</span></label>
            </div>
        </section>

        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-sitemap"></i></span><div><h2>Nodes</h2><p>Allokeringer med en privat IP (10.x, 172.16–31.x, 192.168.x) bruger den. Lytter de på 0.0.0.0, bruges Docker-gatewayen {{ \Pterodactyl\Services\Nodexa\InternalNetwork::DOCKER_GATEWAY }}, medmindre du skriver en intern IP for noden.</p></div></div>
            <div class="nx-st-card-body">
                @forelse($nodes as $node)
                    <div class="nx-net-row">
                        <div><strong>{{ $node->name }}</strong><br><small>{{ $node->fqdn }} · allokeringer på {{ implode(', ', $node->ips) ?: 'ingen' }}</small></div>
                        <div><small>Kunderne ser</small><br>@if(!\Pterodactyl\Services\Nodexa\InternalNetwork::visibleOn((int) $node->id))<span>Skjult</span>@else<span style="font-family:ui-monospace,Menlo,monospace">{{ implode(', ', $node->resolved) ?: 'Ingen intern adresse' }}</span>@endif</div>
                        <div><label class="sr-only" for="net-ip-{{ $node->id }}">Intern IP for {{ $node->name }}</label><input id="net-ip-{{ $node->id }}" name="nodes[{{ $node->id }}][ip]" value="{{ $settings['nodes'][$node->id]['ip'] ?? '' }}" placeholder="Intern IP (valgfri)" inputmode="decimal"></div>
                        <label class="nx-st-chip"><input type="checkbox" name="nodes[{{ $node->id }}][show]" value="1" @checked($settings['nodes'][$node->id]['show'] ?? true)><span>Vis på denne node</span></label>
                    </div>
                @empty
                    <div class="nx-st-empty"><i class="fa fa-sitemap"></i>Ingen nodes endnu.</div>
                @endforelse
            </div>
        </section>
        <button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button>
    </form>

    @php($publicNodes = collect($nodes)->filter(fn ($n) => $n->public > 0))
    @if($publicNodes->isNotEmpty())
        <section class="nx-st-card" style="margin-top:16px">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-random"></i></span><div><h2>Porte på en offentlig IP</h2><p>Disse porte er bundet direkte til en offentlig IP, så serverne har ingen intern adresse, og andre servere på noden skal bruge den offentlige. Flyt dem til 0.0.0.0, så får hver server en intern adresse ({{ \Pterodactyl\Services\Nodexa\InternalNetwork::DOCKER_GATEWAY }}:port). Den offentlige IP bliver alias, så kunder og spillere bruger samme adresse som før. Hver server skifter, næste gang den starter.</p></div></div>
            <div class="nx-st-card-body">
                @foreach($publicNodes as $node)
                    <form method="POST" action="{{ route('admin.network.convert', $node->id) }}" class="nx-net-row" onsubmit="return confirm('Flyt {{ $node->public }} porte på {{ e($node->name) }} til 0.0.0.0? Serverne skal genstartes bagefter.')">
                        @csrf
                        <div><strong>{{ $node->name }}</strong><br><small>{{ $node->public }} porte på {{ implode(', ', array_filter($node->ips, fn ($ip) => !\Pterodactyl\Services\Nodexa\InternalNetwork::isPrivate($ip) && $ip !== '0.0.0.0')) }}</small></div>
                        <div></div><div></div>
                        <button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-random"></i> Flyt til 0.0.0.0</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
