@extends('store.client.layout')

@section('client_title', 'Domæner')
@section('client_section', 'services')
@section('client_crumbs')<span>Domæner</span>@endsection

@php
    $money = fn ($v) => number_format((float) $v, 2, ',', '.') . ' kr.';
    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->locale('da')->isoFormat('D. MMM YYYY') : '–';
    $badge = fn ($s) => match ($s) { 'active' => 'nd-badge-good', 'pending', 'awaiting_payment' => 'nd-badge-warn', 'expired' => 'nd-badge-bad', default => 'nd-badge-mute' };
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'globe']) Priser pr. år</h2>
        @if($tlds->isEmpty())
            <p class="nw-note">Vi sælger ikke domæner lige nu.</p>
        @else
            <ul class="nw-dm-prices">
                <li class="is-head"><span>Endelse</span><span>Nyt</span><span>Fornyelse</span></li>
                @foreach($tlds as $t)
                    <li><strong>.{{ $t->tld }}</strong><span>{{ $money($t->register_price) }}</span><span>{{ $money($t->renew_price) }}</span></li>
                @endforeach
            </ul>
            <p class="nw-note">Alle priser er inkl. moms.</p>
        @endif
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Domæner</h1>
            <p>Find et ledigt domæne, eller flyt et, du allerede har.</p>
        </div>
    </div>

    @if($tlds->isNotEmpty())
    <section class="nw-card" id="search">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'search']) Søg efter et domæne</h2>
        <form class="nw-form nw-dm-search" method="GET" action="{{ route('store.client.domains') }}#search">
            <label for="dm-q" class="sr-only">Domænenavn</label>
            <input id="dm-q" name="q" value="{{ $query }}" placeholder="fx mitfirma.dk" maxlength="120" autocomplete="off" autocapitalize="off" spellcheck="false" required>
            <button class="nw-button nw-button-primary" type="submit">Søg</button>
        </form>
        @if($searchError)
            <p class="nw-flash nw-flash-bad" role="alert" style="margin:0 16px 12px">{{ $searchError }}</p>
        @elseif($results)
            <ul class="nw-dm-results" aria-live="polite">
                @foreach($results as $r)
                    <li @class(['is-primary' => $r['primary']])>
                        <div>
                            <strong>{{ $r['domain'] }}</strong>
                            @if($r['status'] === 'available')
                                <span class="nd-badge nd-badge-good">Ledigt</span>
                            @elseif($r['status'] === 'taken')
                                <span class="nd-badge nd-badge-mute">Optaget</span>
                            @else
                                <span class="nd-badge nd-badge-warn">Kunne ikke tjekkes</span>
                            @endif
                        </div>
                        @if($r['status'] !== 'taken')
                            <form method="POST" action="{{ route('store.client.domains.order') }}" class="nw-dm-order">
                                @csrf
                                <input type="hidden" name="domain" value="{{ $r['domain'] }}">
                                <input type="hidden" name="type" value="register">
                                <label class="sr-only" for="dm-y-{{ $loop->index }}">År</label>
                                <select id="dm-y-{{ $loop->index }}" name="years">
                                    @for($y = 1; $y <= \Pterodactyl\Services\Nodexa\DomainService::MAX_YEARS; $y++)
                                        <option value="{{ $y }}">{{ $y }} år · {{ $money($r['register'] + $r['renew'] * ($y - 1)) }}</option>
                                    @endfor
                                </select>
                                <button class="nw-button nw-button-primary" type="submit">Bestil</button>
                            </form>
                        @else
                            <details class="nw-dm-transfer">
                                <summary>Er det dit? Flyt det hertil</summary>
                                <form method="POST" action="{{ route('store.client.domains.order') }}" class="nw-form">
                                    @csrf
                                    <input type="hidden" name="domain" value="{{ $r['domain'] }}">
                                    <input type="hidden" name="type" value="transfer">
                                    @if($r['tld'] === 'dk')
                                        <p class="nw-note">.dk-domæner flyttes gratis. Du godkender flytningen hos DK Hostmaster, når vi har sendt anmodningen.</p>
                                    @else
                                        <label>Autorisationskode (EPP)<input name="epp_code" maxlength="120" required autocomplete="off"></label>
                                        <p class="nw-note">Pris {{ $money($r['transfer']) }} inkl. 1 års fornyelse.</p>
                                    @endif
                                    <button class="nw-button" type="submit">Flyt {{ $r['domain'] }}</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="nw-note">Ledige domæner tjekkes hos registret. Et domæne er først dit, når det er registreret.</p>
        @endif
    </section>
    @endif

    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'globe']) Mine domæner</h2>
        @if($domains->isEmpty())
            <p class="nd-empty">Du har ingen domæner endnu.</p>
        @else
            <ul class="nw-dm-list">
                @foreach($domains as $d)
                    @php $ns = (array) json_decode((string) $d->nameservers, true); @endphp
                    <li>
                        <details>
                            <summary>
                                <span><strong>{{ $d->domain }}</strong><small>{{ $d->status === 'active' ? 'Udløber ' . $date($d->expires_at) : ($d->type === 'transfer' ? 'Flytning' : 'Registrering') }}</small></span>
                                <span class="nd-badge {{ $badge($d->status) }}">{{ $labels[$d->status] ?? $d->status }}</span>
                            </summary>
                            <form method="POST" action="{{ route('store.client.domains.update', $d->id) }}" class="nw-form">
                                @csrf
                                @method('PATCH')
                                @if($d->status === 'awaiting_payment' && $d->invoice_id)
                                    <p class="nw-note">Betal <a href="{{ route('store.client.invoices.show', $d->invoice_id) }}">fakturaen</a>, så registrerer vi domænet.</p>
                                @endif
                                <label class="nw-check"><input type="checkbox" name="auto_renew" value="1" @checked($d->auto_renew)> Forny automatisk (du får en faktura 30 dage før)</label>
                                <div class="nw-form-grid">
                                    @for($i = 0; $i < 4; $i++)
                                        <label>Navneserver {{ $i + 1 }}<input name="nameservers[]" value="{{ $ns[$i] ?? '' }}" placeholder="{{ $i < 2 ? 'ns' . ($i + 1) . '.eksempel.dk' : 'valgfri' }}" autocomplete="off" autocapitalize="off" spellcheck="false"></label>
                                    @endfor
                                </div>
                                <p class="nw-note">Lad felterne stå tomme for at bruge vores navneservere.</p>
                                <div><button class="nw-button" type="submit">Gem</button></div>
                            </form>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
