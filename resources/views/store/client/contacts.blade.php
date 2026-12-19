@extends('store.client.layout')

@section('client_title', 'Kontakter')
@section('client_section', 'account')
@section('client_crumbs')<span>Kontakter</span>@endsection

@php
    $max = \Pterodactyl\Http\Controllers\ClientExtrasController::MAX_CONTACTS;
    $form = $edit;
    $types = [
        'notify_billing' => ['Fakturering', 'Nye fakturaer, påmindelser, kvitteringer og tilbud'],
        'notify_support' => ['Support', 'Svar på dine supporttickets'],
        'notify_services' => ['Services', 'Når en server er klar, og andre service-mails'],
    ];
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'shield']) Sådan virker det</h2>
        <p class="nw-note">Kontakter får en kopi af de mails, du vælger. De kan ikke logge ind på din konto.<br><br>Mails med adgangskoder og links til at logge ind sendes altid kun til dig.</p>
    </section>
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'mail']) E-mailhistorik</h2>
        <p class="nw-note">Se de mails, vi har sendt, og hvem der fik en kopi.</p>
        <a class="nw-card-link" href="{{ route('store.client.emails') }}">Åbn historikken @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Kontakter og brugere</h1>
            <p>Send kopier af mails til fx din bogholder, og giv andre adgang til dine servere.</p>
        </div>
    </div>

    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'contacts']) Kontakter <span class="nw-count" style="margin-left:auto">{{ $contacts->count() }} / {{ $max }}</span></h2>
        @if($contacts->isEmpty())
            <p class="nd-empty">Du har ingen kontakter endnu.</p>
        @else
            <table class="nw-table">
                <thead><tr><th scope="col">Navn</th><th scope="col">Får kopi af</th><th scope="col"><span class="sr-only">Handlinger</span></th></tr></thead>
                <tbody>
                    @foreach($contacts as $c)
                        <tr>
                            <td>
                                <strong>{{ $c->name }}</strong>@if($c->title) <span class="nw-dim">· {{ $c->title }}</span>@endif
                                <small class="nw-sub">{{ $c->email }}@if($c->phone) · {{ $c->phone }}@endif</small>
                            </td>
                            <td data-label="Får kopi af">
                                @php $on = collect($types)->filter(fn ($t, $key) => $c->{$key})->map(fn ($t) => $t[0]); @endphp
                                @forelse($on as $label)<span class="nd-badge nd-badge-good">{{ $label }}</span> @empty<span class="nw-dim">Ingen mails</span>@endforelse
                            </td>
                            <td class="nw-num">
                                <div class="nw-row-actions">
                                    <a class="nw-button" href="{{ route('store.client.contacts', ['edit' => $c->id]) }}#kontakt">Redigér</a>
                                    <form method="POST" action="{{ route('store.client.contacts.delete', $c->id) }}" onsubmit="return confirm('Fjern {{ e($c->name) }} som kontakt?')">
                                        @csrf @method('DELETE')
                                        <button class="nw-button nw-button-danger" type="submit">Fjern</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    @if($form || $contacts->count() < $max)
        <section class="nw-card" id="kontakt">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => $form ? 'profile' : 'plus']) {{ $form ? 'Redigér ' . $form->name : 'Tilføj kontakt' }}</h2>
            <form class="nw-form" method="POST" action="{{ $form ? route('store.client.contacts.update', $form->id) : route('store.client.contacts.store') }}">
                @csrf
                @if($form) @method('PATCH') @endif
                <div class="nw-form-grid">
                    <label><span>Navn</span><input name="name" required maxlength="120" value="{{ old('name', $form?->name) }}" autocomplete="off"></label>
                    <label><span>E-mail</span><input name="email" type="email" required maxlength="191" value="{{ old('email', $form?->email) }}" autocomplete="off"></label>
                    <label><span>Telefon <span class="nw-dim">valgfrit</span></span><input name="phone" maxlength="40" value="{{ old('phone', $form?->phone) }}" autocomplete="off"></label>
                    <label><span>Rolle <span class="nw-dim">valgfrit</span></span><input name="title" maxlength="80" value="{{ old('title', $form?->title) }}" placeholder="Fx Bogholder"></label>
                </div>
                <fieldset class="nw-form-checks">
                    <legend>Send en kopi af</legend>
                    @foreach($types as $key => [$label, $hint])
                        <label class="nw-check">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" @checked(old($key, $form ? $form->{$key} : $key === 'notify_billing'))>
                            <span><strong>{{ $label }}</strong><small class="nw-sub">{{ $hint }}</small></span>
                        </label>
                    @endforeach
                </fieldset>
                <div class="nw-form-actions">
                    <button class="nw-button nw-button-primary" type="submit">{{ $form ? 'Gem ændringer' : 'Tilføj kontakt' }}</button>
                    @if($form)<a class="nw-button" href="{{ route('store.client.contacts') }}">Annuller</a>@endif
                </div>
            </form>
        </section>
    @endif

    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'hub']) Brugere med adgang til servere</h2>
        <p class="nw-note">Giv en kollega sit eget login til dine servere med et team i Services Hub. Du vælger selv, hvilke servere og hvilken rolle de får.</p>
        @if($teams->isNotEmpty())
            <table class="nw-table">
                <thead><tr><th scope="col">Team</th><th scope="col">Din rolle</th><th scope="col" class="nw-num">Medlemmer</th><th scope="col" class="nw-num">Servere</th></tr></thead>
                <tbody>
                    @foreach($teams as $t)
                        <tr>
                            <td><strong>{{ $t->name }}</strong></td>
                            <td data-label="Din rolle">{{ ucfirst($t->role) }}</td>
                            <td class="nw-num" data-label="Medlemmer">{{ $t->members }}</td>
                            <td class="nw-num" data-label="Servere">{{ $t->servers }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <a class="nw-card-link" href="{{ route('store.client.hub') }}#teams">{{ $teams->isEmpty() ? 'Opret et team' : 'Administrér teams' }} @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
    </section>
@endsection
