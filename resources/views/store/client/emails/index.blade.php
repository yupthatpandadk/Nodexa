@extends('store.client.layout')

@section('client_title', 'E-mailhistorik')
@section('client_section', 'account')
@section('client_crumbs')<span>E-mailhistorik</span>@endsection

@php
    $labels = \Pterodactyl\Http\Controllers\ClientExtrasController::EMAIL_CATEGORIES;
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'list']) Vis</h2>
        <ul class="nw-filter">
            <li><a href="{{ route('store.client.emails') }}" @if(!$category) aria-current="true" @endif>Alle mails</a></li>
            @foreach($labels as $key => $label)
                <li><a href="{{ route('store.client.emails', ['category' => $key]) }}" @if($category === $key) aria-current="true" @endif>{{ $label }}</a></li>
            @endforeach
        </ul>
    </section>
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'contacts']) Kopi til andre</h2>
        <p class="nw-note">Få faktura-, support- eller service-mails sendt til fx din bogholder eller kollega.</p>
        <a class="nw-card-link" href="{{ route('store.client.contacts') }}">Kontakter @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>E-mailhistorik</h1>
            <p>Mails, vi har sendt til {{ auth()->user()->email }}.</p>
        </div>
    </div>

    <section class="nw-card">
        @if($emails->isEmpty())
            <p class="nd-empty">{{ $category ? 'Ingen mails i denne kategori.' : 'Vi har ikke sendt dig nogen mails endnu.' }}</p>
        @else
            <table class="nw-table">
                <thead>
                    <tr>
                        <th scope="col">Emne</th>
                        <th scope="col">Kategori</th>
                        <th scope="col">Sendt</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($emails as $mail)
                        <tr>
                            <td>
                                <a class="nw-rowlink" href="{{ route('store.client.emails.show', $mail->id) }}"><strong>{{ $mail->subject ?: '(uden emne)' }}</strong></a>
                                @if($mail->cc)<small class="nw-sub">Kopi til {{ \Illuminate\Support\Str::limit($mail->cc, 60) }}</small>@endif
                            </td>
                            <td data-label="Kategori"><span class="nd-badge nd-badge-mute">{{ $labels[$mail->category] ?? 'Generelt' }}</span></td>
                            <td class="nw-nowrap" data-label="Sendt">{{ \Illuminate\Support\Carbon::parse($mail->sent_at)->locale('da')->isoFormat('D. MMM YYYY HH:mm') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
    @if($emails->hasPages())<div class="nw-pages">{{ $emails->links() }}</div>@endif
@endsection
