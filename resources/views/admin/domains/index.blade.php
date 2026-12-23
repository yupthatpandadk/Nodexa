@extends('layouts.admin')

@section('title', 'Domæner')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $money = fn ($v) => number_format((float) $v, 2, ',', '.');
    $labels = \Pterodactyl\Http\Controllers\ClientDomainsController::STATUSES;
    $tone = fn ($s) => match ($s) { 'active' => 'good', 'pending', 'awaiting_payment' => 'warn', 'expired', 'cancelled' => 'bad', default => '' };
@endphp
<style>
    .nx-dm-tld input[type=number] { width:110px; }
    .nx-dm-edit { display:grid; gap:10px; grid-template-columns: 160px 170px auto 140px minmax(0,1fr) auto; align-items:center; padding:10px 0 4px; }
    @media (max-width: 900px) { .nx-dm-edit { grid-template-columns: 1fr 1fr; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Domæner</span></div>
            <h1>Domæner</h1>
            <p>Domænebestillinger og fornyelser. @if($registrarOn)Openprovider registrerer, flytter og fornyer automatisk.@else Indtil Openprovider er slået til, registrerer du domænerne selv og markerer dem som udført her.@endif</p>
        </div>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-tasks"></i></span><div><h2>Skal gøres hos registraren</h2><p>Betalte registreringer, flytninger og fornyelser.</p></div></div>
        <div class="nx-st-card-body">
            @php $todo = collect($actions); @endphp
            @if($todo->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-check"></i>Intet at gøre lige nu.</div>
            @else
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <thead><tr><th>Domæne</th><th>Kunde</th><th>Opgave</th><th>Navneservere</th><th></th></tr></thead>
                <tbody>
                @foreach($todo as $d)
                    <tr>
                        <td><strong>{{ $d->domain }}</strong><br><small>{{ $d->years }} år · bestilt {{ \Carbon\Carbon::parse($d->created_at)->format('d.m.Y') }}</small></td>
                        <td>{{ $d->email }}</td>
                        <td>{{ ['register' => 'Registrér', 'transfer' => 'Flyt', 'renew' => 'Forny 1 år'][$d->action_required] ?? $d->action_required }}@if($d->action_required === 'renew')<br><small>Ny udløbsdato {{ $d->expires_at ? \Carbon\Carbon::parse($d->expires_at)->format('d.m.Y') : '–' }}</small>@endif</td>
                        <td><small>{{ implode(', ', (array) json_decode((string) $d->nameservers, true)) ?: 'Vores' }}</small></td>
                        <td style="white-space:nowrap">
                            @if($registrarOn)
                                @if($d->registrar_error ?? null)<div style="white-space:normal;max-width:340px;color:#fca5a5;font-size:12px;margin-bottom:6px">{{ $d->registrar_error }}</div>@elseif(($d->registrar_status ?? null) && $d->action_required === 'transfer')<div style="font-size:12px;margin-bottom:6px">Venter på godkendelse ({{ $d->registrar_status }})</div>@endif
                                <form method="POST" action="{{ route('admin.domains.process', $d->id) }}" style="display:inline" onsubmit="if (this.dataset.ok) return true; this.dataset.ok = 1; return true;">@csrf<button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-cloud-upload"></i> {{ ($d->registrar_attempts ?? 0) || ($d->registrar_error ?? null) ? 'Prøv igen' : 'Kør nu' }}</button></form>
                            @endif
                            @if($d->epp_code)
                                <form method="POST" action="{{ route('admin.domains.epp', $d->id) }}" style="display:inline">@csrf<button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-key"></i> EPP-kode</button></form>
                            @endif
                            <form method="POST" action="{{ route('admin.domains.done', $d->id) }}" style="display:inline-flex;gap:6px;align-items:center">
                                @csrf
                                @if($d->action_required !== 'renew')<label class="sr-only" for="dm-exp-{{ $d->id }}">Udløber</label><input id="dm-exp-{{ $d->id }}" type="date" name="expires_at" title="Udløbsdato hos registraren (valgfri)" style="width:150px">@endif
                                <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary"><i class="fa fa-check"></i> Udført</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @endif
        </div>
    </section>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-globe"></i></span><div><h2>Alle domæner</h2></div>
            <form method="GET" action="{{ route('admin.domains') }}" style="display:flex;gap:6px"><input name="q" value="{{ $q }}" placeholder="Søg domæne eller e-mail" aria-label="Søg"><button class="nx-st-btn nx-st-btn--sm">Søg</button></form>
        </div>
        <div class="nx-st-card-body">
            @forelse($domains as $d)
                <details style="border-bottom:1px solid rgba(255,255,255,.08);padding:10px 0">
                    <summary style="display:flex;justify-content:space-between;gap:10px;cursor:pointer;list-style:none">
                        <span><strong>{{ $d->domain }}</strong> · <small>{{ $d->email }}</small></span>
                        <span><small>{{ $d->expires_at ? 'Udløber ' . \Carbon\Carbon::parse($d->expires_at)->format('d.m.Y') : '' }}</small> <span class="nx-mg-pill nx-mg-pill--{{ $tone($d->status) }}">{{ $labels[$d->status] ?? $d->status }}</span></span>
                    </summary>
                    <form method="POST" action="{{ route('admin.domains.update', $d->id) }}" class="nx-dm-edit">
                        @csrf
                        @method('PATCH')
                        <select name="status" aria-label="Status">@foreach($labels as $k => $l)<option value="{{ $k }}" @selected($d->status === $k)>{{ $l }}</option>@endforeach</select>
                        <input type="date" name="expires_at" value="{{ $d->expires_at ? \Carbon\Carbon::parse($d->expires_at)->format('Y-m-d') : '' }}" aria-label="Udløber">
                        <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="auto_renew" value="1" @checked($d->auto_renew)> Auto-forny</label>
                        <input name="owner_handle" value="{{ $d->owner_handle ?? '' }}" maxlength="40" placeholder="Ejer-handle" title="Kundens handle hos Openprovider. Tom = jeres standard-handle." aria-label="Ejer-handle">
                        <input name="notes" value="{{ $d->notes }}" maxlength="1000" placeholder="Noter" aria-label="Noter">
                        <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary">Gem</button>
                    </form>
                </details>
            @empty
                <div class="nx-st-empty"><i class="fa fa-globe"></i>Ingen domæner{{ $q !== '' ? ' fundet' : ' endnu' }}.</div>
            @endforelse
            <div style="margin-top:12px">{{ $domains->links() }}</div>
        </div>
    </section>

    @if(Auth::user()->root_admin)
    <form method="POST" action="{{ route('admin.domains.registrar') }}" class="nx-st-card" id="registrar">
        @csrf
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plug"></i></span><div><h2>Registrar: Openprovider</h2><p>Slå til for at registrere, flytte og forny domæner automatisk, når de er betalt. Fejler noget, står domænet under "Skal gøres hos registraren".</p></div>@if($registrarOn)<span class="nx-mg-pill nx-mg-pill--good">Aktiv</span>@endif</div>
        <div class="nx-st-card-body" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(210px,1fr))">
            <label style="grid-column:1/-1;display:flex;gap:8px;align-items:center"><input type="checkbox" name="enabled" value="1" @checked($registrar['enabled'])> Brug Openprovider automatisk</label>
            <div><label for="rg-mode">Miljø</label><select id="rg-mode" name="mode"><option value="live" @selected($registrar['mode'] === 'live')>Live</option><option value="sandbox" @selected($registrar['mode'] === 'sandbox')>Sandbox (test)</option></select></div>
            <div><label for="rg-user">Brugernavn</label><input id="rg-user" name="username" value="{{ $registrar['username'] }}" autocomplete="off"></div>
            <div><label for="rg-pass">Adgangskode</label><input id="rg-pass" name="password" type="password" autocomplete="new-password" placeholder="{{ $registrar['password'] !== '' ? 'Gemt · lad stå tom for at beholde' : '' }}"></div>
            <div><label for="rg-handle">Standard-handle</label><input id="rg-handle" name="handle" value="{{ $registrar['handle'] }}" placeholder="fx AB123456-DK" title="Bruges som admin-, teknisk og betalingskontakt, og som ejer når domænet ikke har sin egen."></div>
            <div style="grid-column:1/-1"><label for="rg-ns">Standard-navneservere</label><input id="rg-ns" name="nameservers" value="{{ $registrar['nameservers'] }}" placeholder="ns1.openprovider.nl, ns2.openprovider.be, ns3.openprovider.eu"><small>Bruges, når kunden ikke har valgt sine egne. Mindst to, adskilt med komma.</small></div>
            <div style="grid-column:1/-1"><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem og test forbindelsen</button></div>
        </div>
    </form>
    @endif

    <form method="POST" action="{{ route('admin.domains.tlds') }}" class="nx-st-card" id="tlds">
        @csrf
        @method('PATCH')
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-tags"></i></span><div><h2>Endelser og priser</h2><p>Priser inkl. moms pr. år. Kun endelser, der er slået til, kan bestilles.</p></div></div>
        <div class="nx-st-card-body">
            <div style="overflow-x:auto"><table class="nx-mg-table nx-dm-tld">
                <thead><tr><th>Endelse</th><th>Registrering</th><th>Fornyelse</th><th>Flytning</th><th>Til salg</th></tr></thead>
                <tbody>
                @foreach($tlds as $t)
                    <tr>
                        <td><strong>.{{ $t->tld }}</strong></td>
                        <td><input type="number" step="0.01" min="0" name="tlds[{{ $t->tld }}][register_price]" value="{{ $t->register_price }}" aria-label="Registrering .{{ $t->tld }}"></td>
                        <td><input type="number" step="0.01" min="0" name="tlds[{{ $t->tld }}][renew_price]" value="{{ $t->renew_price }}" aria-label="Fornyelse .{{ $t->tld }}"></td>
                        <td><input type="number" step="0.01" min="0" name="tlds[{{ $t->tld }}][transfer_price]" value="{{ $t->transfer_price }}" aria-label="Flytning .{{ $t->tld }}"></td>
                        <td><input type="checkbox" name="tlds[{{ $t->tld }}][enabled]" value="1" @checked($t->enabled) aria-label=".{{ $t->tld }} til salg"></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="nx-st-field" style="max-width:260px;margin-top:12px"><label for="dm-new">Tilføj endelse</label><input id="dm-new" name="new_tld" placeholder="fx .io"></div>
            <p class="nx-st-hint">.dk-flytninger er gratis hos DK Hostmaster, så prisen kan stå på 0.</p>
        </div>
        <div class="nx-st-card-foot"><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> Gem priser</button></div>
    </form>
</div>
@endsection
