@extends('layouts.admin')

@section('title', $email ? 'Mail: ' . ($email->subject ?: '(uden emne)') : 'Sendte mails')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php $labels = \Pterodactyl\Http\Controllers\ClientExtrasController::EMAIL_CATEGORIES; @endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.mail') }}">Mail</a><i class="fa fa-angle-right"></i>@if($email)<a href="{{ route('admin.mail.sent') }}">Sendte mails</a><i class="fa fa-angle-right"></i><span>Mail</span>@else<span>Sendte mails</span>@endif</div>
            <h1>{{ $email ? ($email->subject ?: '(uden emne)') : 'Sendte mails' }}</h1>
            <p>
                @if($email)
                    Sendt {{ \Carbon\Carbon::parse($email->sent_at)->format('d.m.Y H:i') }} til {{ $email->recipient }}@if($email->cc) · kopi til {{ $email->cc }}@endif
                    @if($customer ?? null) · <a href="{{ route('admin.users.view', $customer->id) }}">{{ $customer->username }}</a>@endif
                @else
                    Alle mails sendt til kunder. Åbn en mail for at se den eller sende den igen.
                @endif
            </p>
        </div>
        <a class="nx-st-btn" href="{{ $email ? route('admin.mail.sent') : route('admin.mail') }}"><i class="fa fa-arrow-left"></i> {{ $email ? 'Alle mails' : 'Mail Center' }}</a>
    </div>

    @if($email)
        @include('admin.mail.partials.resend', ['email' => $email, 'customerEmail' => ($customer ?? null)?->email])
        @if(!$email->redacted)
            <section class="nx-st-card" style="overflow:hidden">
                <iframe src="{{ route('admin.mail.sent.body', $email->id) }}" sandbox="allow-popups allow-popups-to-escape-sandbox" title="Mailens indhold" referrerpolicy="no-referrer" style="display:block;width:100%;height:75vh;min-height:480px;border:0;background:#080f1c"></iframe>
            </section>
        @endif
    @else
        <section class="nx-st-card">
            <div class="nx-st-card-body">
                <form method="GET" action="{{ route('admin.mail.sent') }}" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px">
                    <input name="q" value="{{ $q }}" placeholder="Søg modtager, emne eller bruger" aria-label="Søg" style="flex:1;min-width:200px">
                    <select name="category" aria-label="Kategori" style="width:auto">
                        <option value="">Alle kategorier</option>
                        @foreach($labels as $k => $l)<option value="{{ $k }}" @selected($category === $k)>{{ $l }}</option>@endforeach
                    </select>
                    <button class="nx-st-btn">Søg</button>
                </form>
                @if($emails->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-envelope-o"></i>Ingen mails fundet.</div>
                @else
                    <div style="overflow-x:auto"><table class="nx-mg-table">
                        <thead><tr><th>Emne</th><th>Modtager</th><th>Kategori</th><th>Sendt</th><th></th></tr></thead>
                        <tbody>
                            @foreach($emails as $m)
                                <tr>
                                    <td>{{ $m->subject ?: '(uden emne)' }}</td>
                                    <td>{{ $m->recipient }}@if($m->username)<br><small style="color:var(--st-dim)">{{ $m->username }}</small>@endif</td>
                                    <td><span class="nx-st-badge">{{ $labels[$m->category] ?? 'Generelt' }}</span>@if($m->redacted) <i class="fa fa-lock" title="Indholdet er ikke gemt" style="color:var(--st-dim)"></i>@endif</td>
                                    <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($m->sent_at)->format('d.m.Y H:i') }}</td>
                                    <td><a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.mail.sent.show', $m->id) }}">Åbn</a></td>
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
