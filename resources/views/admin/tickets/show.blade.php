@extends('layouts.admin')
@section('title', $ticket->ticket_number)
@section('content-header')
@endsection
@section('content')
@php
    $W = \Pterodactyl\Services\Support\TicketWorkflow::class;
    $statusLabel = ['open' => 'Åben', 'customer_reply' => 'Kundesvar', 'waiting_customer' => 'Venter på kunde', 'answered' => 'Besvaret', 'closed' => 'Lukket'];
    $statusTone = ['open' => 'warn', 'customer_reply' => 'warn', 'waiting_customer' => 'mute', 'answered' => 'good', 'closed' => 'mute'];
    $prioLabel = ['low' => 'Lav', 'normal' => 'Normal', 'high' => 'Høj', 'urgent' => 'Akut'];
    $canManage = auth()->user()->hasPermission('tickets.manage');
    $initials = fn ($name) => mb_strtoupper(collect(preg_split('/\s+/', trim((string) $name)))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('')) ?: '?';
    $overdue = $ticket->due_at && in_array($ticket->status, ['open', 'customer_reply']) && $ticket->due_at->isPast();
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.tickets') }}">Support Tickets</a><i class="fa fa-angle-right"></i><span>{{ $ticket->ticket_number }}</span></div>
            <h1>{{ $ticket->subject }}</h1>
            <div class="nx-nv-meta" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                <span class="nx-st-mono" style="color:var(--st-muted)">{{ $ticket->ticket_number }}</span>
                <span class="nx-mg-pill nx-mg-pill--{{ $statusTone[$ticket->status] ?? 'mute' }}">{{ $statusLabel[$ticket->status] ?? $ticket->status }}</span>
                <span class="nx-mg-pill nx-mg-pill--mute"><span class="nx-sp-prio nx-sp-prio--{{ $ticket->priority }}" style="height:9px;width:9px;flex:0 0 9px"></span> {{ $prioLabel[$ticket->priority] ?? $ticket->priority }}</span>
                @if($ticket->escalated_at)<span class="nx-mg-pill nx-mg-pill--bad"><i class="fa fa-level-up"></i> Eskaleret {{ $ticket->escalated_at->locale('da')->diffForHumans() }}</span>@endif
                @if($overdue)<span class="nx-mg-pill nx-mg-pill--bad"><i class="fa fa-clock-o"></i> Over SLA</span>@endif
            </div>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.tickets') }}"><i class="fa fa-arrow-left"></i> Køen</a>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-body nx-sp-thread">
                    @foreach($ticket->messages as $m)
                        @php $who = $m->staff ? ($m->user->name ?? 'Support') : ($m->user->name ?? 'Kunde'); @endphp
                        <article @class(['nx-sp-msg', 'is-staff' => $m->staff && !$m->internal, 'is-note' => $m->internal])>
                            <span class="nx-sp-avatar" aria-hidden="true">@if(\Pterodactyl\Services\Nodexa\UserAvatar::hasUpload($m->user))<img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url($m->user) }}" alt="" loading="lazy">@else{{ $initials($who) }}@endif</span>
                            <div class="nx-sp-bubble">
                                <header>
                                    <strong>{{ $who }}</strong>
                                    @if($m->internal)<span class="nx-mg-pill nx-mg-pill--warn"><i class="fa fa-lock"></i> Intern note</span>@elseif($m->staff)<span class="nx-mg-pill nx-mg-pill--mute">Support</span>@endif
                                    <time datetime="{{ $m->created_at->toIso8601String() }}" title="{{ $m->created_at->format('d.m.Y H:i') }}">{{ $m->created_at->locale('da')->diffForHumans() }}</time>
                                </header>
                                <div class="nx-sp-text">{{ $m->message }}</div>
                                @if($m->attachments->isNotEmpty())
                                    <div class="nx-sp-files">
                                        @foreach($m->attachments as $a)<a href="{{ route('admin.tickets.attachment', [$ticket, $a->id]) }}"><i class="fa fa-paperclip"></i> {{ $a->original_name }}</a>@endforeach
                                    </div>
                                @endif
                                @if($m->rating)<p class="nx-sp-rating">@for($i = 1; $i <= 5; $i++)<i class="fa fa-star{{ $i <= $m->rating ? '' : '-o' }}"></i>@endfor</p>@endif
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

            @if($canManage && $ticket->status !== 'closed')
                <form method="POST" enctype="multipart/form-data" action="{{ route('admin.tickets.reply', $ticket) }}" class="nx-st-card nx-sp-composer" id="nx-sp-composer">
                    @csrf
                    <div class="nx-st-card-body">
                        <div class="nx-st-seg" role="radiogroup" aria-label="Type" style="margin-bottom:12px">
                            <label><input type="radio" name="internal" value="0" checked><span><i class="fa fa-reply"></i> Svar kunden</span></label>
                            <label><input type="radio" name="internal" value="1"><span><i class="fa fa-lock"></i> Intern note</span></label>
                        </div>
                        <textarea id="ticket-message" name="message" rows="7" minlength="2" maxlength="20000" required placeholder="Skriv dit svar…" style="min-height:160px">{{ old('message') }}</textarea>
                        <div class="nx-sp-composer-tools">
                            <select id="canned-reply" aria-label="Indsæt standardsvar" @disabled($cannedReplies->isEmpty())><option value="">{{ $cannedReplies->isEmpty() ? 'Ingen standardsvar endnu' : 'Indsæt standardsvar…' }}</option>@foreach($cannedReplies as $reply)<option value="{{ $reply->id }}">{{ $reply->title }}</option>@endforeach</select>
                            <label class="nx-st-btn nx-st-btn--sm nx-sp-attach"><i class="fa fa-paperclip"></i> <span data-files>Vedhæft filer</span><input id="ticket-files" type="file" name="attachments[]" multiple aria-label="Vedhæft filer"></label>
                        </div>
                        <p class="nx-st-hint">Op til 10 filer på maks. 10 MB: billeder, PDF, txt, log eller zip.</p>
                    </div>
                    <div class="nx-st-card-foot">
                        <div class="nx-sp-after">
                            <label for="reply-status">Bagefter:</label>
                            <select id="reply-status" name="status">
                                <option value="answered">Besvaret</option>
                                <option value="waiting_customer">Venter på kunde</option>
                                <option value="open">Åben</option>
                                <option value="closed">Luk ticket</option>
                            </select>
                        </div>
                        <button class="nx-st-btn nx-st-btn--primary" id="nx-sp-send"><i class="fa fa-paper-plane"></i> <span>Send svar</span></button>
                    </div>
                </form>
            @elseif($ticket->status === 'closed')
                <div class="nx-st-alert nx-st-alert--info"><i class="fa fa-lock"></i><p>Ticketen er lukket. Skift status til <strong>Åben</strong> for at fortsætte samtalen.</p></div>
            @endif

            @if($ticket->rating)
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-star"></i></span><div><h2>Kundens bedømmelse</h2><p class="nx-sp-rating">@for($i = 1; $i <= 5; $i++)<i class="fa fa-star{{ $i <= $ticket->rating ? '' : '-o' }}"></i>@endfor</p></div></div>
                    <div class="nx-st-card-body"><p style="margin:0;white-space:pre-wrap;color:var(--st-muted)">{{ $ticket->feedback ?: 'Ingen skriftlig feedback.' }}</p></div>
                </section>
            @endif

            <details class="nx-st-card nx-sp-log">
                <summary><i class="fa fa-history"></i> Aktivitetslog <span class="nx-st-badge">{{ min(100, $ticket->events->count()) }}</span></summary>
                <div class="nx-st-card-body">
                    @foreach($ticket->events->sortByDesc('created_at')->take(100) as $event)
                        <details class="nx-sp-event">
                            <summary><span class="nx-st-mono">{{ $event->created_at->format('d.m H:i') }}</span> <strong>{{ $event->event }}</strong> · {{ $event->user->username ?? 'System' }}</summary>
                            <pre>{{ $event->details }}</pre>
                        </details>
                    @endforeach
                </div>
            </details>
        </div>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-mg-avatar" style="background:var(--st-accent)">@if(\Pterodactyl\Services\Nodexa\UserAvatar::hasUpload($ticket->user))<img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url($ticket->user) }}" alt="" loading="lazy">@else{{ $initials($ticket->user->name ?? 'K') }}@endif</span>
                    <div><h2>{{ $ticket->user->name ?? 'Kunde' }}</h2><p>{{ $ticket->user->email ?? '' }}</p></div>
                </div>
                <div class="nx-st-card-body">
                    <dl class="nx-nv-facts" style="grid-template-columns:1fr">
                        @if($ticket->server)<div><dt>Server</dt><dd><i class="fa fa-gamepad" style="color:var(--st-dim)"></i> {{ $ticket->server->name }}</dd></div>@endif
                        @if($ticket->due_at)<div><dt>SLA-mål</dt><dd @if($overdue) style="color:var(--st-bad)" @endif>{{ $ticket->due_at->format('d.m.Y H:i') }} ({{ $ticket->due_at->locale('da')->diffForHumans() }})</dd></div>@endif
                        @if($ticket->user)<div><dt>Konto</dt><dd><a href="{{ route('admin.users.view', $ticket->user->id) }}" style="color:var(--st-accent)">Åbn bruger <i class="fa fa-arrow-right"></i></a></dd></div>@endif
                    </dl>
                </div>
            </section>

            @if($canManage)
                <form method="POST" action="{{ route('admin.tickets.update', $ticket) }}" class="nx-st-card" data-nx-dirty>
                    @csrf
                    @method('PATCH')
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-sliders"></i></span><div><h2>Ticket</h2><p>Status, prioritet og ansvarlig.</p></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:14px">
                        <div class="nx-st-field"><label for="tk-status">Status</label><select id="tk-status" name="status">@foreach($W::STATUSES as $s)<option value="{{ $s }}" @selected($ticket->status === $s)>{{ $statusLabel[$s] ?? $s }}</option>@endforeach</select></div>
                        <div class="nx-st-field"><span class="nx-st-label">Prioritet</span>
                            <div class="nx-st-seg nx-st-seg--block">@foreach($W::PRIORITIES as $p)<label><input type="radio" name="priority" value="{{ $p }}" @checked($ticket->priority === $p)><span>{{ $prioLabel[$p] ?? $p }}</span></label>@endforeach</div>
                        </div>
                        <div class="nx-st-field"><label for="ticket-department">Afdeling</label><select name="department" id="ticket-department">@foreach($departments as $d)<option value="{{ $d->key }}" @selected($ticket->department === $d->key)>{{ $d->name }}{{ $d->enabled ? '' : ' (slået fra)' }}</option>@endforeach</select>
                            <p class="nx-st-hint">Ved flytning: gem først, og vælg derefter en medarbejder i den nye afdeling.</p></div>
                        <div class="nx-st-field"><label for="ticket-assignee">Ansvarlig</label><select name="assigned_to" id="ticket-assignee"><option value="">Ikke tildelt</option>@foreach($staff as $u)<option value="{{ $u->id }}" @selected($ticket->assigned_to === $u->id)>{{ $u->username }}</option>@endforeach</select></div>
                        <div class="nx-st-field"><label for="tk-tags">Tags <span class="nx-st-opt">valgfri</span></label><input type="text" id="tk-tags" name="tags" value="{{ $ticket->tags }}" maxlength="500" placeholder="fx betaling, minecraft"></div>
                    </div>
                    <div class="nx-st-card-foot"><p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Ikke gemt">Gemt</span></p><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Opdatér</button></div>
                </form>
            @endif

            @if($canManage && $mergeTargets->isNotEmpty())
                <form method="POST" action="{{ route('admin.tickets.merge', $ticket) }}" class="nx-st-card" onsubmit="return confirm('Flyt samtalen og vedhæftningerne over i den valgte ticket?')">
                    @csrf
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-compress"></i></span><div><h2>Flet ticket</h2><p>Med en anden åben ticket fra samme kunde.</p></div></div>
                    <div class="nx-st-card-body">
                        <select name="target_id" required aria-label="Flet ind i"><option value="">Vælg ticket…</option>@foreach($mergeTargets as $target)<option value="{{ $target->id }}">{{ $target->ticket_number }} · {{ $target->subject }}</option>@endforeach</select>
                        <p class="nx-st-hint">Gamle links og mailsvar følger med over i den samlede samtale.</p>
                        <button class="nx-st-btn" style="width:100%;margin-top:8px"><i class="fa fa-compress"></i> Flet ind</button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var replies = @json($cannedReplies->mapWithKeys(fn ($reply) => [$reply->id => $reply->body]));
        var picker = document.getElementById('canned-reply'), editor = document.getElementById('ticket-message');
        if (picker) picker.addEventListener('change', function () {
            if (!replies[this.value]) return;
            editor.value += (editor.value ? '\n\n' : '') + replies[this.value]; editor.focus(); this.value = '';
        });
        var department = document.getElementById('ticket-department');
        if (department) department.addEventListener('change', function () { document.getElementById('ticket-assignee').value = ''; });

        var composer = document.getElementById('nx-sp-composer');
        if (composer) {
            var send = document.querySelector('#nx-sp-send span');
            composer.querySelectorAll('input[name="internal"]').forEach(function (r) {
                r.addEventListener('change', function () {
                    var note = r.value === '1' && r.checked;
                    composer.classList.toggle('is-note', note);
                    send.textContent = note ? 'Gem note' : 'Send svar';
                    editor.placeholder = note ? 'Kun synlig for medarbejdere…' : 'Skriv dit svar…';
                });
            });
            var files = document.getElementById('ticket-files'), label = composer.querySelector('[data-files]');
            files.addEventListener('change', function () { label.textContent = files.files.length ? files.files.length + ' fil(er) valgt' : 'Vedhæft filer'; });
            var thread = document.querySelector('.nx-sp-thread');
            if (thread) thread.scrollTop = thread.scrollHeight;
        }
    });
    </script>
@endsection
