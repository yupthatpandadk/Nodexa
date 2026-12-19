@extends('store.client.layout')

@section('client_title', 'Tilbud')
@section('client_section', 'billing')
@section('client_crumbs')<span>Tilbud</span>@endsection

@php
    $labels = \Pterodactyl\Services\Nodexa\QuoteService::STATUSES;
    $badge = fn ($s) => match ($s) { 'accepted' => 'nd-badge-good', 'sent' => 'nd-badge-warn', 'declined' => 'nd-badge-bad', default => 'nd-badge-mute' };
    $money = fn ($v, $c) => number_format((float) $v, 2, ',', '.') . ($c === 'DKK' ? ' kr.' : ' ' . $c);
    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->locale('da')->isoFormat('D. MMM YYYY') : '–';
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'quote']) Om tilbud</h2>
        <p class="nw-note">Har du brug for noget særligt, fx en større server eller hjælp til opsætning? Skriv til os, så sender vi et tilbud. Accepterer du det, får du en faktura med det samme.</p>
        <a class="nw-card-link" href="{{ route('store.client.tickets.create') }}">Bed om et tilbud @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Tilbud</h1>
            @php $waiting = $quotes->where('status', 'sent')->count(); @endphp
            <p>{{ $waiting ? ($waiting === 1 ? 'Ét tilbud venter på dit svar.' : $waiting . ' tilbud venter på dit svar.') : 'Tilbud, vi har sendt til dig.' }}</p>
        </div>
    </div>

    <section class="nw-card">
        @if($quotes->isEmpty())
            <p class="nd-empty">Du har ingen tilbud endnu.</p>
        @else
            <table class="nw-table">
                <thead>
                    <tr>
                        <th scope="col">Tilbud</th>
                        <th scope="col">Emne</th>
                        <th scope="col">Gælder til</th>
                        <th scope="col" class="nw-num">Beløb</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Handling</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($quotes as $q)
                        <tr>
                            <td><a class="nw-rowlink" href="{{ route('store.client.quotes.show', $q->id) }}"><strong class="nw-mono">{{ $q->number }}</strong></a></td>
                            <td data-label="Emne">{{ $q->subject }}</td>
                            <td class="nw-nowrap" data-label="Gælder til">{{ $date($q->valid_until) }}</td>
                            <td class="nw-num" data-label="Beløb">{{ $money($q->total, $q->currency) }}</td>
                            <td data-label="Status"><span class="nd-badge {{ $badge($q->status) }}">{{ $labels[$q->status] ?? $q->status }}</span></td>
                            <td class="nw-num"><a class="nw-button {{ $q->status === 'sent' ? 'nw-button-primary' : '' }}" href="{{ route('store.client.quotes.show', $q->id) }}">{{ $q->status === 'sent' ? 'Se og svar' : 'Vis' }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    @if($quotes->hasPages())<div class="nw-pages">{{ $quotes->links() }}</div>@endif
@endsection
