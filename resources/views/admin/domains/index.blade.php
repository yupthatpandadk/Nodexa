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
    .nx-dm-edit { display:grid; gap:10px; grid-template-columns: 160px 170px auto minmax(0,1fr) auto; align-items:center; padding:10px 0 4px; }
    @media (max-width: 900px) { .nx-dm-edit { grid-template-columns: 1fr 1fr; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Domæner</span></div>
            <h1>Domæner</h1>
            <p>Domænebestillinger og fornyelser. Indtil en registrar er koblet på, registrerer du domænerne selv og markerer dem som udført her.</p>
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
