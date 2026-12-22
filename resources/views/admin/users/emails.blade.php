@extends('layouts.admin')

@section('title', 'E-mails · ' . $user->username)

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $labels = \Pterodactyl\Http\Controllers\ClientExtrasController::EMAIL_CATEGORIES;
    $name = trim($user->name_first . ' ' . $user->name_last) ?: $user->username;
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.users') }}">Users</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.users.view', $user->id) }}">{{ $user->username }}</a><i class="fa fa-angle-right"></i><span>E-mails</span></div>
            <h1>{{ $email ? ($email->subject ?: '(uden emne)') : 'E-mails til ' . $name }}</h1>
            <p>{{ $email ? 'Sendt ' . \Carbon\Carbon::parse($email->sent_at)->format('d.m.Y H:i') . ' til ' . $email->recipient . ($email->cc ? ' · kopi til ' . $email->cc : '') : $user->email }}</p>
        </div>
        <a class="nx-st-btn" href="{{ $email ? route('admin.users.emails', $user->id) : route('admin.users.view', $user->id) }}"><i class="fa fa-arrow-left"></i> {{ $email ? 'Alle mails' : 'Brugeren' }}</a>
    </div>

    @if($email)
        @include('admin.mail.partials.resend', ['email' => $email, 'customerEmail' => $user->email])
        <section class="nx-st-card" style="overflow:hidden">
            @if($email->redacted)
                <div class="nx-st-card-body"><div class="nx-st-alert nx-st-alert--info" style="margin:0"><i class="fa fa-lock"></i><p>Indholdet er ikke gemt, fordi mailen indeholdt adgangskoder eller et link til at logge ind.</p></div></div>
            @else
                <iframe src="{{ route('admin.users.emails.body', [$user->id, $email->id]) }}" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Mailens indhold" referrerpolicy="no-referrer" style="display:block;width:100%;height:75vh;min-height:480px;border:0;background:#080f1c"></iframe>
            @endif
        </section>
    @else
        <section class="nx-st-card">
            <div class="nx-st-card-body">
                @if($emails->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-envelope-o"></i>Der er ikke sendt nogen mails til brugeren endnu.</div>
                @else
                    <div style="overflow-x:auto"><table class="nx-mg-table">
                        <thead><tr><th>Emne</th><th>Kategori</th><th>Sendt</th><th></th></tr></thead>
                        <tbody>
                            @foreach($emails as $m)
                                <tr>
                                    <td>{{ $m->subject ?: '(uden emne)' }}@if($m->cc)<br><small style="color:var(--st-dim)">Kopi til {{ \Illuminate\Support\Str::limit($m->cc, 60) }}</small>@endif</td>
                                    <td><span class="nx-st-badge">{{ $labels[$m->category] ?? 'Generelt' }}</span>@if($m->redacted) <i class="fa fa-lock" title="Indholdet er skjult" style="color:var(--st-dim)"></i>@endif</td>
                                    <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($m->sent_at)->format('d.m.Y H:i') }}</td>
                                    <td><a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.users.emails.show', [$user->id, $m->id]) }}">Åbn / send igen</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <div style="margin-top:12px">{{ $emails->links() }}</div>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
