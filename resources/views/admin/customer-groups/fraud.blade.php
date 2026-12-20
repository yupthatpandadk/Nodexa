@extends('layouts.admin')

@section('title', 'Svindelkontrol')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php $money = fn ($v) => number_format((float) $v, 2, ',', '.'); $s = $settings; @endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Svindelkontrol</span></div>
            <h1>Svindelkontrol</h1>
            <p>Nye ordrer, der ser mistænkelige ud, venter her. Kunden kan først betale, når du har godkendt ordren.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.customer-groups') }}"><i class="fa fa-users"></i> Kundegrupper</a>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-hourglass-half"></i></span><div><h2>Venter på godkendelse</h2><p>{{ $pending->count() }} {{ $pending->count() === 1 ? 'ordre' : 'ordrer' }}.</p></div></div>
        <div class="nx-st-card-body">
            @if($pending->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-check"></i>Ingen ordrer venter.</div>
            @else
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <thead><tr><th>Ordre</th><th>Kunde</th><th>Beløb</th><th>Hvorfor</th><th></th></tr></thead>
                <tbody>
                @foreach($pending as $c)
                    <tr>
                        <td><strong>{{ $c->number }}</strong><br><small>{{ \Carbon\Carbon::parse($c->created_at)->format('d.m.Y H:i') }}</small></td>
                        <td>{{ $c->email }}<br><small>Konto oprettet {{ $c->user_created_at ? \Carbon\Carbon::parse($c->user_created_at)->diffForHumans() : 'ukendt' }}@if($c->ip) · IP {{ $c->ip }}@endif</small></td>
                        <td style="white-space:nowrap">{{ $money($c->total) }} {{ $c->currency }}</td>
                        <td><ul style="margin:0;padding-left:18px">@foreach((array) json_decode((string) $c->fraud_reasons, true) as $reason)<li>{{ $reason }}</li>@endforeach</ul></td>
                        <td style="white-space:nowrap">
                            <form method="POST" action="{{ route('admin.fraud.review', $c->id) }}" style="display:inline">@csrf<input type="hidden" name="decision" value="approve"><button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary"><i class="fa fa-check"></i> Godkend</button></form>
                            <form method="POST" action="{{ route('admin.fraud.review', $c->id) }}" style="display:inline" onsubmit="return window.confirm('Afvis og annullér ordren?')">@csrf<input type="hidden" name="decision" value="reject"><button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-times"></i> Afvis</button></form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @endif
        </div>
    </section>

    <div class="nx-st-cols">
        <form method="POST" action="{{ route('admin.fraud.update') }}" class="nx-st-card">
            @csrf
            @method('PATCH')
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-sliders"></i></span><div><h2>Regler</h2><p>Kundegrupper med "manuel godkendelse" sendes altid hertil, også når reglerne er slået fra.</p></div></div>
            <div class="nx-st-card-body" style="display:grid;gap:12px">
                <label class="nx-st-switch"><span><strong>Svindelkontrol</strong><small>Tjek nye ordrer med reglerne nedenfor.</small></span><input type="checkbox" name="enabled" value="1" @checked($s['enabled'])><span class="nx-st-toggle" aria-hidden="true"></span></label>
                <label class="nx-st-switch"><span><strong>Engangs-e-mails</strong><small>Fx mailinator.com og 10minutemail.com.</small></span><input type="checkbox" name="disposable" value="1" @checked($s['disposable'])><span class="nx-st-toggle" aria-hidden="true"></span></label>
                <label class="nx-st-switch"><span><strong>Delt IP-adresse</strong><small>Samme IP som andre konti de sidste 30 dage.</small></span><input type="checkbox" name="shared_ip" value="1" @checked($s['shared_ip'])><span class="nx-st-toggle" aria-hidden="true"></span></label>
                <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(160px,1fr))">
                    <div class="nx-st-field"><label for="fr-h">Ny konto (timer)</label><input id="fr-h" name="new_account_hours" type="number" min="0" max="720" value="{{ $s['new_account_hours'] }}"></div>
                    <div class="nx-st-field"><label for="fr-a">…bestiller for mindst (kr.)</label><input id="fr-a" name="new_account_amount" type="number" min="0" value="{{ $s['new_account_amount'] }}"></div>
                    <div class="nx-st-field"><label for="fr-m">Højst ordrer pr. døgn</label><input id="fr-m" name="max_orders_day" type="number" min="0" max="100" value="{{ $s['max_orders_day'] }}"></div>
                </div>
                <p class="nx-st-hint">0 slår en regel fra.</p>
            </div>
            <div class="nx-st-card-foot"><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> Gem regler</button></div>
        </form>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-history"></i></span><div><h2>Senest behandlet</h2></div></div>
            <div class="nx-st-card-body">
                @forelse($recent as $c)
                    <p style="display:flex;justify-content:space-between;gap:10px;margin:0 0 8px"><span><strong>{{ $c->number }}</strong> · {{ $c->email }}</span><span class="nx-mg-pill nx-mg-pill--{{ $c->fraud_status === 'approved' ? 'good' : 'bad' }}">{{ $c->fraud_status === 'approved' ? 'Godkendt' : 'Afvist' }}</span></p>
                @empty
                    <div class="nx-st-empty"><i class="fa fa-history"></i>Intet endnu.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
