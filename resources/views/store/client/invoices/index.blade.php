@extends('store.client.layout')

@section('client_title', 'Fakturaer')
@section('client_section', 'billing')
@section('client_crumbs')<span>Fakturaer</span>@endsection

@php
    $money = fn ($value, $currency = 'DKK') => number_format((float) $value, 2, ',', '.') . ($currency === 'DKK' ? ' kr.' : ' ' . $currency);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMM YYYY') : '–';
    $badge = fn ($status) => match ($status) {
        'paid' => 'nd-badge-good',
        'unpaid' => 'nd-badge-warn',
        'overdue' => 'nd-badge-bad',
        default => 'nd-badge-mute',
    };
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'list']) Vis</h2>
        <ul class="nw-filter">
            @foreach($filters as $key => [$label, $count])
                <li>
                    <a href="{{ route('store.client.invoices', $key !== '' ? ['status' => $key] : []) }}" @if($status === $key) aria-current="true" @endif>
                        {{ $label }} <span class="nw-count">{{ $count }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Fakturering</h2>
        <ul class="nw-actions">
            <li><a href="{{ route('store.client.billing') }}#abonnementer">@include('store.client.dashboard.icon', ['icon' => 'calendar']) Abonnementer</a></li>
            <li><a href="{{ route('store.client.billing') }}#ordrer">@include('store.client.dashboard.icon', ['icon' => 'list']) Ordrehistorik</a></li>
            <li><a href="{{ route('store.client.wallet') }}">@include('store.client.dashboard.icon', ['icon' => 'wallet']) Wallet og kredit</a></li>
        </ul>
    </section>
    @if($autopay)
        @php $pm = $autopay['method']; @endphp
        <section class="nw-card" id="automatisk-betaling">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'card']) Automatisk betaling</h2>
            <div class="nw-card-body" style="gap:10px">
            @if($pm && $pm->autopay)
                <span>Fakturaer trækkes automatisk på forfaldsdagen.</span>
                <span><strong style="color:var(--text)">{{ \Pterodactyl\Services\Nodexa\AutoPayService::label($pm) }}</strong>@if($pm->exp_month)<br><small class="nw-dim">Udløber {{ sprintf('%02d', $pm->exp_month) }}/{{ substr((string) $pm->exp_year, -2) }}</small>@endif</span>
                @if(\Pterodactyl\Services\Nodexa\AutoPayService::expired($pm))<p class="nw-flash nw-flash-bad">Kortet er udløbet. Tilføj et nyt kort.</p>@endif
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <form method="POST" action="{{ route('store.client.autopay.setup') }}">@csrf<button class="nw-button" type="submit">Skift kort</button></form>
                    <form method="POST" action="{{ route('store.client.autopay.disable') }}" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Slå automatisk betaling fra og fjern kortet?')) return false; this.dataset.ok = 1; return true;">@csrf<button class="nw-button" type="submit">Slå fra</button></form>
                </div>
            @else
                <span>Gem et kort, så dine fakturaer bliver betalt automatisk på forfaldsdagen. Du kan slå det fra når som helst.</span>
                <form method="POST" action="{{ route('store.client.autopay.setup') }}">@csrf<button class="nw-button nw-button-primary" type="submit">Slå automatisk betaling til</button></form>
                <small class="nw-dim">Kun betalingskort. Kortet gemmes hos Stripe, ikke hos os.</small>
            @endif
            </div>
        </section>
    @endif
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Fakturaer</h1>
            <p>
                @if($due->isNotEmpty())
                    Du har {{ $due->map(fn ($d) => $money($d->amount, $d->currency))->implode(' og ') }} til betaling.
                @else
                    Alle dine fakturaer er betalt.
                @endif
            </p>
        </div>
    </div>

    <section class="nw-card">
        @if($invoices->isEmpty())
            <p class="nd-empty">{{ $status !== '' ? 'Ingen fakturaer i denne visning.' : 'Du har ingen fakturaer endnu.' }}</p>
        @else
            <table class="nw-table">
                <thead>
                    <tr>
                        <th scope="col">Faktura</th>
                        <th scope="col">Fakturadato</th>
                        <th scope="col">Forfald</th>
                        <th scope="col" class="nw-num">Beløb</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Handling</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoices as $invoice)
                        <tr>
                            <td><a class="nw-rowlink" href="{{ route('store.client.invoices.show', $invoice->id) }}"><strong class="nw-mono">{{ $invoice->number }}</strong></a></td>
                            <td class="nw-nowrap" data-label="Fakturadato">{{ $date($invoice->created_at) }}</td>
                            <td class="nw-nowrap" data-label="Forfald">{{ $date($invoice->due_at) }}</td>
                            <td class="nw-num" data-label="Beløb">{{ $money($invoice->total, $invoice->currency) }}</td>
                            <td data-label="Status"><span class="nd-badge {{ $badge($invoice->status) }}">{{ $labels[$invoice->status] ?? $invoice->status }}</span></td>
                            <td class="nw-num">
                                <a class="nw-button {{ in_array($invoice->status, ['unpaid', 'overdue'], true) ? 'nw-button-primary' : '' }}" href="{{ route('store.client.invoices.show', $invoice->id) }}">
                                    {{ in_array($invoice->status, ['unpaid', 'overdue'], true) ? 'Betal nu' : 'Vis' }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    @if($invoices->hasPages())
        <div class="nw-pages">{{ $invoices->links() }}</div>
    @endif
@endsection
