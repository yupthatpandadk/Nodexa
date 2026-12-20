@extends('layouts.admin')

@section('title', 'Valutaer')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<style>
    .nx-cu-row { display:grid; grid-template-columns: 150px minmax(0,1fr) auto; gap:14px; align-items:center; }
    .nx-cu-row + .nx-cu-row { border-top:1px solid rgba(255,255,255,.08); padding-top:14px; margin-top:14px; }
    .nx-cu-row form { display:flex; flex-wrap:wrap; gap:12px; align-items:center; }
    .nx-cu-row input[type=number] { width:150px; }
    .nx-cu-row label.chk { display:flex; gap:6px; align-items:center; cursor:pointer; }
    @media (max-width: 800px) { .nx-cu-row { grid-template-columns: 1fr; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Valutaer</span></div>
            <h1>Valutaer</h1>
            <p>Priserne i shoppen er i DKK. Kunderne kan se en omregnet pris i deres egen valuta, og du kan lave tilbud og fakturaer i en anden valuta.</p>
        </div>
        <form method="POST" action="{{ route('admin.currencies.refresh') }}">@csrf<button class="nx-st-btn"><i class="fa fa-refresh"></i> Hent dagens kurser</button></form>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-money"></i></span><div><h2>Dine valutaer</h2><p>Kurs = hvor meget 1 DKK er værd. Automatiske kurser opdateres dagligt fra Den Europæiske Centralbank{{ $checked ? ' · sidst ' . \Carbon\Carbon::parse($checked)->format('d.m.Y H:i') : '' }}.</p></div></div>
        <div class="nx-st-card-body">
            <div class="nx-cu-row"><strong>DKK</strong><span>Danske kroner · grundvaluta</span><span class="nx-mg-pill nx-mg-pill--good">Altid til</span></div>
            @foreach($currencies as $c)
                <div class="nx-cu-row">
                    <span><strong>{{ $c->code }}</strong><br><small>{{ $c->name }}</small></span>
                    <form method="POST" action="{{ route('admin.currencies.update', $c->code) }}">
                        @csrf
                        @method('PATCH')
                        <label class="sr-only" for="cu-{{ $c->code }}">Kurs</label>
                        <input id="cu-{{ $c->code }}" name="rate" type="number" step="0.00000001" min="0.00000001" value="{{ rtrim(rtrim(number_format((float) $c->rate, 8, '.', ''), '0'), '.') }}">
                        <small>100 DKK = {{ \Pterodactyl\Services\Nodexa\Currencies::format(100 * (float) $c->rate, $c->code) }}</small>
                        <label class="chk"><input type="checkbox" name="enabled" value="1" @checked($c->enabled)> Slået til</label>
                        <label class="chk"><input type="checkbox" name="auto_update" value="1" @checked($c->auto_update)> Automatisk kurs</label>
                        <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary">Gem</button>
                    </form>
                    <form method="POST" action="{{ route('admin.currencies.delete', $c->code) }}" onsubmit="return window.confirm('Fjern {{ $c->code }}?')">@csrf @method('DELETE')<button class="nx-st-btn nx-st-btn--sm" aria-label="Fjern {{ $c->code }}"><i class="fa fa-trash-o"></i></button></form>
                </div>
            @endforeach
        </div>
    </section>

    @if($available)
    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plus"></i></span><div><h2>Tilføj valuta</h2><p>Lad kursen stå tom for at hente den automatisk.</p></div></div>
        <div class="nx-st-card-body">
            <form method="POST" action="{{ route('admin.currencies.store') }}" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                @csrf
                <select name="code" aria-label="Valuta" style="width:auto;min-width:220px;max-width:320px">
                    @foreach($available as $code => [$name])<option value="{{ $code }}">{{ $code }} · {{ $name }}</option>@endforeach
                </select>
                <input name="rate" type="number" step="0.00000001" min="0" placeholder="Kurs (valgfri)" aria-label="Kurs" style="width:170px">
                <button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Tilføj</button>
            </form>
        </div>
    </section>
    @endif
</div>
@endsection
