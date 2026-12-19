@extends('store.client.layout')

@section('client_title', $email->subject ?: 'E-mail')
@section('client_section', 'account')
@section('client_wide', '1')
@section('client_crumbs')
    <a href="{{ route('store.client.emails') }}">E-mailhistorik</a>
    <span>{{ \Illuminate\Support\Str::limit($email->subject ?: 'E-mail', 50) }}</span>
@endsection

@section('client_content')
    <article class="nw-card nw-mail">
        <header class="nw-mail-head">
            <h1>{{ $email->subject ?: '(uden emne)' }}</h1>
            <dl>
                <div><dt>Til</dt><dd>{{ $email->recipient }}</dd></div>
                @if($email->cc)<div><dt>Kopi</dt><dd>{{ $email->cc }}</dd></div>@endif
                <div><dt>Sendt</dt><dd>{{ \Illuminate\Support\Carbon::parse($email->sent_at)->locale('da')->isoFormat('dddd D. MMMM YYYY [kl.] HH:mm') }}</dd></div>
            </dl>
        </header>
        @if($email->redacted)
            <p class="nw-flash nw-flash-warn" style="margin:16px">
                Indholdet vises ikke, fordi mailen indeholdt adgangskoder eller et link til at logge ind. Find dine oplysninger i kontrolpanelet, eller nulstil adgangskoden.
            </p>
        @else
            <iframe class="nw-mail-frame" src="{{ route('store.client.emails.body', $email->id) }}" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Mailens indhold" loading="lazy" referrerpolicy="no-referrer"></iframe>
        @endif
        <footer class="nw-mail-foot">
            <a class="nw-button" href="{{ route('store.client.emails') }}">@include('store.client.dashboard.icon', ['icon' => 'list']) Tilbage til listen</a>
        </footer>
    </article>
@endsection
