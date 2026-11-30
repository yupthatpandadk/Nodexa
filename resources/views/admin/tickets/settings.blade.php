@extends('layouts.admin')
@section('title', 'Support-indstillinger')
@section('content-header')
@endsection
@section('content')
@php $prioLabel = ['low' => 'Lav', 'normal' => 'Normal', 'high' => 'Høj', 'urgent' => 'Akut']; @endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.tickets') }}">Support Tickets</a><i class="fa fa-angle-right"></i><span>Indstillinger</span></div>
            <h1>Support-indstillinger</h1>
            <p>Afdelinger, svartider, standardsvar og mail.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.tickets') }}"><i class="fa fa-arrow-left"></i> Køen</a>
    </div>

    <div class="nx-st-subtabs" data-nx-tabs aria-label="Indstillinger">
        <button type="button" data-tab="general"><i class="fa fa-sliders"></i> Generelt</button>
        <button type="button" data-tab="departments"><i class="fa fa-sitemap"></i> Afdelinger <span class="nx-st-badge">{{ $departments->count() }}</span></button>
        <button type="button" data-tab="replies"><i class="fa fa-comment-o"></i> Standardsvar <span class="nx-st-badge">{{ $cannedReplies->count() }}</span></button>
        <button type="button" data-tab="mail"><i class="fa fa-envelope-o"></i> Mail</button>
    </div>

    {{-- General --}}
    <div class="nx-st-panel" id="nx-panel-general">
        <form method="POST" action="{{ route('admin.tickets.settings.save') }}" class="nx-st-stack" data-nx-dirty>
            @csrf
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cogs"></i></span><div><h2>Helpdesk</h2><p>Fordeling og genåbning.</p></div></div>
                <div class="nx-st-card-body">
                    <label class="nx-st-switch"><span><strong>Fordel automatisk</strong><small>Ny ticket går til den medarbejder i afdelingen, der har mindst at lave.</small></span><input type="checkbox" name="auto_assign" value="1" @checked($settings['auto_assign'] === '1')><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    <label class="nx-st-switch"><span><strong>Kunder kan genåbne</strong><small>Også ved at svare på mailen.</small></span><input type="checkbox" name="allow_reopen" value="1" @checked($settings['allow_reopen'] === '1')><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    <div class="nx-st-field" style="margin-top:16px">
                        <label for="sp-hook">Discord-webhook <span class="nx-st-opt">valgfri</span></label>
                        <input id="sp-hook" type="url" name="discord_webhook" value="{{ $settings['discord_webhook'] }}" placeholder="https://discord.com/api/webhooks/…">
                        <p class="nx-st-hint">Besked ved nye tickets, svar og eskaleringer.</p>
                    </div>
                </div>
            </section>
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-clock-o"></i></span><div><h2>Svartider (SLA)</h2><p>Hvor hurtigt et svar skal gives, i minutter.</p></div></div>
                <div class="nx-st-card-body">
                    <div class="nx-st-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
                        @foreach(['urgent', 'high', 'normal', 'low'] as $priority)
                            <div class="nx-st-field">
                                <label for="sla-{{ $priority }}"><span class="nx-sp-prio nx-sp-prio--{{ $priority }}" style="height:9px;width:9px;flex:0 0 9px"></span> {{ $prioLabel[$priority] }}</label>
                                <input id="sla-{{ $priority }}" type="number" min="15" max="10080" name="sla_{{ $priority }}" value="{{ $settings['sla_' . $priority] }}" required data-sla>
                                <p class="nx-st-hint" data-sla-for="sla-{{ $priority }}"></p>
                            </div>
                        @endforeach
                    </div>
                    <p class="nx-st-hint">Uret kører, mens ticketen venter på et svar fra jer. Noter og tildeling nulstiller det ikke. Nye mål gælder fra næste kundesvar eller prioritetsskift.</p>
                </div>
            </section>
            <div class="nx-st-savebar">
                <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
                <div class="nx-st-actions"><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button></div>
            </div>
        </form>
    </div>

    {{-- Departments --}}
    <div class="nx-st-panel" id="nx-panel-departments" hidden>
        <p class="nx-st-note" style="margin:0 0 14px"><i class="fa fa-info-circle"></i> Medarbejdere skal både have Tickets-rettighed i deres rolle og være med i afdelingen. Root Admins har adgang til alle afdelinger.</p>
        <div class="nx-st-stack">
            @foreach($departments->concat([null]) as $department)
                <details class="nx-st-card nx-sp-dept" @if(!$department && $departments->isEmpty()) open @endif>
                    <summary>
                        <span class="nx-st-card-icon"><i class="fa fa-{{ $department ? 'folder-o' : 'plus' }}"></i></span>
                        <span><strong>{{ $department?->name ?? 'Ny afdeling' }}</strong><small>{{ $department ? $department->key . ' · ' . $department->staff->count() . ' medarbejdere' : 'Opret en afdeling' }}</small></span>
                        @if($department)
                            @if(!$department->enabled)<span class="nx-mg-pill nx-mg-pill--mute">Lukket</span>@elseif($department->hidden)<span class="nx-mg-pill nx-mg-pill--warn">Skjult</span>@else<span class="nx-mg-pill nx-mg-pill--good">Aktiv</span>@endif
                        @endif
                        <i class="fa fa-angle-down nx-sp-chev"></i>
                    </summary>
                    <form method="POST" action="{{ route('admin.tickets.departments.save') }}">
                        @csrf
                        <div class="nx-st-card-body">
                            <div class="nx-st-grid">
                                <div class="nx-st-field"><label>Nøgle</label><input type="text" name="key" maxlength="40" pattern="[a-z][a-z0-9_]{0,39}" value="{{ $department?->key }}" @readonly($department) required placeholder="fx billing" class="nx-st-mono"><p class="nx-st-hint">Små bogstaver, tal og _. Kan ikke ændres bagefter.</p></div>
                                <div class="nx-st-field"><label>Navn</label><input type="text" name="name" maxlength="100" value="{{ $department?->name }}" required placeholder="fx Fakturering"></div>
                                <div class="nx-st-field nx-st-span"><label>E-mail <span class="nx-st-opt">valgfri</span></label><input type="email" name="email" value="{{ $department?->email }}"><p class="nx-st-hint">Kun til visning. Svar sendes fra den fælles support-postkasse.</p></div>
                                <div class="nx-st-field nx-st-span"><label>Medarbejdere</label>
                                    <select name="staff[]" multiple size="{{ min(6, max(3, $staff->count())) }}">@foreach($staff as $u)<option value="{{ $u->id }}" @selected($department?->staff->contains('id', $u->id))>{{ $u->username }}{{ $u->root_admin ? ' (root, alle afdelinger)' : '' }}</option>@endforeach</select>
                                    <p class="nx-st-hint">Hold Ctrl/⌘ nede for at vælge flere.</p>
                                </div>
                            </div>
                            <div style="margin-top:14px">
                                <label class="nx-st-switch"><span><strong>Modtag nye tickets</strong></span><input type="checkbox" name="enabled" value="1" @checked(!$department || $department->enabled)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                                <label class="nx-st-switch"><span><strong>Skjul for kunder</strong><small>Vises ikke ved nye tickets. Eksisterende tickets virker stadig.</small></span><input type="checkbox" name="hidden" value="1" @checked($department?->hidden)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                                <label class="nx-st-switch"><span><strong>Kun medarbejdere kan lukke</strong></span><input type="checkbox" name="prevent_client_close" value="1" @checked($department?->prevent_client_close)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                            </div>
                            <div class="nx-st-grid nx-st-grid--3" style="margin-top:14px">
                                <div class="nx-st-field"><label>Luk automatisk efter <span class="nx-st-opt">timer</span></label><input type="number" name="auto_close_hours" min="0" max="8760" value="{{ $department?->auto_close_hours ?? 0 }}" required></div>
                                <div class="nx-st-field"><label>Eskalér efter <span class="nx-st-opt">min. over SLA</span></label><input type="number" name="escalation_minutes" min="0" max="43200" value="{{ $department?->escalation_minutes ?? 0 }}" required></div>
                                <div class="nx-st-field"><label>Eskalér til</label><select name="escalation_priority">@foreach(['low', 'normal', 'high', 'urgent'] as $p)<option value="{{ $p }}" @selected(($department?->escalation_priority ?? 'high') === $p)>{{ $prioLabel[$p] }}</option>@endforeach</select></div>
                            </div>
                            <p class="nx-st-hint">0 slår reglen fra. Automatisk lukning sker kun efter jeres svar, mens der ventes på kunden. Eskalering sænker aldrig prioriteten.</p>
                        </div>
                        <div class="nx-st-card-foot"><span></span><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> {{ $department ? 'Gem afdeling' : 'Opret afdeling' }}</button></div>
                    </form>
                </details>
            @endforeach
        </div>
    </div>

    {{-- Canned replies --}}
    <div class="nx-st-panel" id="nx-panel-replies" hidden>
        <p class="nx-st-note" style="margin:0 0 14px"><i class="fa fa-info-circle"></i> Genbrugelige tekster. Medarbejderen ser teksten igennem, før den sendes.</p>
        <div class="nx-st-stack">
            @foreach($cannedReplies->concat([null]) as $reply)
                <details class="nx-st-card nx-sp-dept" @if(!$reply && $cannedReplies->isEmpty()) open @endif>
                    <summary>
                        <span class="nx-st-card-icon"><i class="fa fa-{{ $reply ? 'comment-o' : 'plus' }}"></i></span>
                        <span><strong>{{ $reply?->title ?? 'Nyt standardsvar' }}</strong><small>{{ $reply ? ($departments->firstWhere('id', $reply->department_id)?->name ?? 'Alle afdelinger') . ' · ' . \Illuminate\Support\Str::limit($reply->body, 60) : 'Tilføj et svar' }}</small></span>
                        <i class="fa fa-angle-down nx-sp-chev"></i>
                    </summary>
                    <form method="POST" action="{{ route('admin.tickets.canned.save') }}">
                        @csrf
                        <input type="hidden" name="id" value="{{ $reply?->id }}">
                        <div class="nx-st-card-body">
                            <div class="nx-st-grid">
                                <div class="nx-st-field"><label>Titel</label><input type="text" name="title" value="{{ $reply?->title }}" maxlength="160" required></div>
                                <div class="nx-st-field"><label>Afdeling</label><select name="department_id"><option value="">Alle afdelinger</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected($reply?->department_id === $department->id)>{{ $department->name }}</option>@endforeach</select></div>
                                <div class="nx-st-field nx-st-span"><label>Tekst</label><textarea rows="6" name="body" minlength="2" maxlength="20000" required style="min-height:140px">{{ $reply?->body }}</textarea></div>
                            </div>
                        </div>
                        <div class="nx-st-card-foot">
                            @if($reply)<button type="submit" form="del-reply-{{ $reply->id }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger"><i class="fa fa-trash-o"></i> Slet</button>@else<span></span>@endif
                            <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> {{ $reply ? 'Gem svar' : 'Tilføj svar' }}</button>
                        </div>
                    </form>
                    @if($reply)<form id="del-reply-{{ $reply->id }}" method="POST" action="{{ route('admin.tickets.canned.delete', $reply->id) }}" onsubmit="return confirm('Slet dette standardsvar?')">@csrf @method('DELETE')</form>@endif
                </details>
            @endforeach
        </div>
    </div>

    {{-- Mail --}}
    <div class="nx-st-panel" id="nx-panel-mail" hidden>
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-inbox"></i></span><div><h2>Seneste mailimport</h2><p>Kundesvar hentet fra support-postkassen.</p></div></div>
                <div class="nx-st-card-body">
                    @if($imports->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-inbox"></i>Ingen mails behandlet endnu.</div>
                    @else
                        <div class="nx-mg-scroll" style="max-height:520px"><table class="nx-mg-table"><thead><tr><th>Tid</th><th>Afsender</th><th>Status</th><th>Resultat</th></tr></thead><tbody>
                        @foreach($imports as $mail)<tr><td>{{ $mail->created_at }}</td><td>{{ $mail->sender }}</td><td><span class="nx-mg-pill nx-mg-pill--{{ in_array($mail->status, ['imported', 'processed', 'ok']) ? 'good' : 'mute' }}">{{ $mail->status }}</span></td><td>{{ $mail->reason ?? ($mail->ticket_id ? 'Ticket #' . $mail->ticket_id : '–') }}</td></tr>@endforeach
                        </tbody></table></div>
                    @endif
                </div>
            </section>
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-reply-all"></i></span><div><h2>Svar via mail</h2></div>
                    <span class="nx-mg-pill nx-mg-pill--{{ config('support.mail.enabled') ? 'good' : 'mute' }}">{{ config('support.mail.enabled') ? 'Aktiv' : 'Ikke sat op' }}</span></div>
                <div class="nx-st-card-body">
                    <p style="color:var(--st-muted);margin:0 0 10px">Kunder kan svare direkte på ticket-mails, når en IMAP-postkasse med TLS og plus-adresser er forbundet. Hver ticket får sin egen svaradresse.</p>
                    <p style="color:var(--st-muted);margin:0 0 14px">Sæt <code>SUPPORT_MAIL_ENABLED</code>, <code>SUPPORT_MAIL_ADDRESS</code> og <code>SUPPORT_IMAP_*</code> i serverens miljø. Adgangskoder vises aldrig her.</p>
                    <a class="nx-st-btn" style="width:100%" href="{{ route('admin.settings.mail') }}"><i class="fa fa-paper-plane-o"></i> Udgående mail (SMTP)</a>
                    <p class="nx-st-note"><i class="fa fa-clock-o"></i> Mails hentes hvert minut. Eskalering og automatisk lukning kører hvert 5. minut.</p>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    document.querySelectorAll('[data-sla]').forEach(function (input) {
        var hint = document.querySelector('[data-sla-for="' + input.id + '"]');
        function show() { var m = parseInt(input.value, 10) || 0; hint.textContent = m >= 1440 ? '≈ ' + (m / 1440).toLocaleString('da-DK', { maximumFractionDigits: 1 }) + ' døgn' : (m >= 60 ? '≈ ' + (m / 60).toLocaleString('da-DK', { maximumFractionDigits: 1 }) + ' timer' : ''); }
        input.addEventListener('input', show); show();
    });
    </script>
@endsection
