@extends('layouts.admin')
@section('title', 'Support Tickets')
@section('content-header')
@endsection
@section('content')
@php
    $W = \Pterodactyl\Services\Support\TicketWorkflow::class;
    $statusLabel = ['open' => 'Åben', 'customer_reply' => 'Kundesvar', 'waiting_customer' => 'Venter på kunde', 'answered' => 'Besvaret', 'closed' => 'Lukket'];
    $statusTone = ['open' => 'warn', 'customer_reply' => 'warn', 'waiting_customer' => 'mute', 'answered' => 'good', 'closed' => 'mute'];
    $prioLabel = ['low' => 'Lav', 'normal' => 'Normal', 'high' => 'Høj', 'urgent' => 'Akut'];
    $filters = array_filter(request()->only(['q', 'status', 'department', 'assigned_to', 'priority', 'overdue']));
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Support Tickets</span></div>
            <h1>Support Tickets</h1>
            <p>Kundernes henvendelser, sorteret så det vigtigste kommer først.</p>
        </div>
        @if(auth()->user()->root_admin)<a href="{{ route('admin.tickets.settings') }}" class="nx-st-btn"><i class="fa fa-cog"></i> Indstillinger</a>@endif
    </div>

    <div class="nx-sp-kpis">
        <a href="{{ route('admin.tickets', ['status' => 'open']) }}" class="nx-db-kpi"><i class="fa fa-inbox"></i><span><small>Mangler svar</small><strong>{{ $stats['open'] }}</strong></span></a>
        <a href="{{ route('admin.tickets', ['overdue' => 1]) }}" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $stats['overdue'] > 0])><i class="fa fa-clock-o"></i><span><small>Over SLA</small><strong>{{ $stats['overdue'] }}</strong></span></a>
        <a href="{{ route('admin.tickets', ['status' => 'waiting_customer']) }}" class="nx-db-kpi"><i class="fa fa-hourglass-half"></i><span><small>Venter på kunde</small><strong>{{ $stats['waiting'] }}</strong></span></a>
        <div class="nx-db-kpi"><i class="fa fa-star"></i><span><small>Bedømmelse</small><strong>{{ $stats['rating'] ? number_format($stats['rating'], 1, ',', '.') . ' / 5' : '–' }}</strong></span></div>
    </div>

    <form method="GET" class="nx-st-card nx-sp-filters">
        <div class="nx-st-input-icon nx-sp-q"><i class="fa fa-search"></i><input type="search" name="q" value="{{ request('q') }}" placeholder="Ticketnummer, emne eller kunde" aria-label="Søg tickets"></div>
        <select name="status" aria-label="Status"><option value="">Alle statusser</option>@foreach($W::STATUSES as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ $statusLabel[$s] ?? $s }}</option>@endforeach</select>
        <select name="department" aria-label="Afdeling"><option value="">Alle afdelinger</option>@foreach($departments as $d)<option value="{{ $d->key }}" @selected(request('department') === $d->key)>{{ $d->name }}</option>@endforeach</select>
        <select name="assigned_to" aria-label="Medarbejder"><option value="">Alle medarbejdere</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected((string) request('assigned_to') === (string) $u->id)>{{ $u->username }}</option>@endforeach</select>
        <select name="priority" aria-label="Prioritet"><option value="">Alle prioriteter</option>@foreach($W::PRIORITIES as $p)<option value="{{ $p }}" @selected(request('priority') === $p)>{{ $prioLabel[$p] ?? $p }}</option>@endforeach</select>
        <label class="nx-st-chip"><input type="checkbox" name="overdue" value="1" @checked(request()->boolean('overdue'))><span><i class="fa fa-clock-o"></i> Kun over SLA</span></label>
        <div class="nx-st-actions">
            <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-filter"></i> Filtrér</button>
            @if($filters)<a class="nx-st-btn nx-st-btn--ghost nx-st-btn--sm" href="{{ route('admin.tickets') }}">Nulstil</a>@endif
        </div>
    </form>

    @if($tickets->isEmpty())
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
            <span><i class="fa fa-life-ring"></i></span>
            <h2>{{ $filters ? 'Ingen tickets matcher' : 'Ingen tickets endnu' }}</h2>
            <p>{{ $filters ? 'Prøv at fjerne et filter.' : 'Når kunder skriver til support, dukker deres tickets op her.' }}</p>
        </div></div></section>
    @else
        <div class="nx-sp-list">
            @foreach($tickets as $t)
                @php
                    $needsReply = in_array($t->status, ['open', 'customer_reply']);
                    $overdue = $t->due_at && $needsReply && $t->due_at->isPast();
                @endphp
                <a href="{{ route('admin.tickets.show', $t) }}" @class(['nx-sp-ticket', 'is-overdue' => $overdue, 'is-closed' => $t->status === 'closed'])>
                    <span class="nx-sp-prio nx-sp-prio--{{ $t->priority }}" title="Prioritet: {{ $prioLabel[$t->priority] ?? $t->priority }}"></span>
                    <span class="nx-sp-ticket-main">
                        <span class="nx-sp-ticket-top"><span class="nx-st-mono">{{ $t->ticket_number }}</span><span>{{ $t->department }}</span>@if($t->escalated_at)<span class="nx-mg-pill nx-mg-pill--bad"><i class="fa fa-level-up"></i> Eskaleret</span>@endif @if($t->merged_into_id)<span class="nx-mg-pill nx-mg-pill--mute">Flettet</span>@endif</span>
                        <strong>{{ $t->subject }}</strong>
                        <small>{{ $t->user->email ?? 'Slettet bruger' }} · {{ $t->assignee->username ?? 'Ikke tildelt' }}</small>
                    </span>
                    <span class="nx-sp-ticket-side">
                        <span class="nx-mg-pill nx-mg-pill--{{ $statusTone[$t->status] ?? 'mute' }}">{{ $statusLabel[$t->status] ?? $t->status }}</span>
                        @if($t->due_at && $needsReply)
                            <small @class(['nx-sp-due', 'is-bad' => $overdue])><i class="fa fa-clock-o"></i> {{ $overdue ? 'Over SLA ' . $t->due_at->locale('da')->diffForHumans() : 'Svar ' . $t->due_at->locale('da')->diffForHumans() }}</small>
                        @else
                            <small>{{ $t->last_reply_at?->locale('da')->diffForHumans() ?? '–' }}</small>
                        @endif
                        @if($t->rating)<small class="nx-sp-rating">@for($i = 1; $i <= 5; $i++)<i class="fa fa-star{{ $i <= $t->rating ? '' : '-o' }}"></i>@endfor</small>@endif
                    </span>
                </a>
            @endforeach
        </div>
        @if($tickets->hasPages())<div class="nx-mg-pages">{{ $tickets->withQueryString()->links() }}</div>@endif
    @endif
</div>
@endsection
