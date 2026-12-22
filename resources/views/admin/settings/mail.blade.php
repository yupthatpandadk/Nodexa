@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'mail'])

@section('title')
    Mail
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $smtpHost = config('mail.mailers.smtp.host');
    $fromAddress = config('mail.from.address');
    $fromName = config('mail.from.name') ?: config('app.name', 'Nodexa');
    $adminCount = $users->where('root_admin', true)->count();
    $encryption = old('mail:mailers:smtp:encryption', config('mail.mailers.smtp.encryption'));
@endphp
<div class="nx-st nx-st-mail">
    @yield('settings::nav')

    <div class="nx-st-status">
        <div @class(['nx-st-stat', 'nx-st-stat--good' => !$disabled && $smtpHost, 'nx-st-stat--warn' => $disabled || !$smtpHost])>
            <i class="fa fa-{{ !$disabled && $smtpHost ? 'check' : 'exclamation' }}"></i>
            <span><small>Mailserver</small><strong>{{ $disabled ? 'Ikke SMTP (' . config('mail.default') . ')' : ($smtpHost ?: 'Ikke sat op') }}</strong></span>
        </div>
        <div class="nx-st-stat">
            <i class="fa fa-at"></i>
            <span><small>Afsender</small><strong>{{ $fromName }} · {{ $fromAddress ?: 'mangler' }}</strong></span>
        </div>
        <div class="nx-st-stat">
            <i class="fa fa-users"></i>
            <span><small>Modtagere</small><strong>{{ $users->count() }} kunder · {{ $adminCount }} admins</strong></span>
        </div>
    </div>

    <div class="nx-st-subtabs" role="tablist" aria-label="Mail">
        <button type="button" role="tab" id="nx-tab-send" aria-controls="nx-panel-send" data-tab="send"><i class="fa fa-paper-plane"></i> Send mail</button>
        <button type="button" role="tab" id="nx-tab-resend" aria-controls="nx-panel-resend" data-tab="resend"><i class="fa fa-repeat"></i> Gensend</button>
        <button type="button" role="tab" id="nx-tab-auto" aria-controls="nx-panel-auto" data-tab="auto"><i class="fa fa-magic"></i> Automatiske mails</button>
        @if($canSmtp)
            <button type="button" role="tab" id="nx-tab-smtp" aria-controls="nx-panel-smtp" data-tab="smtp"><i class="fa fa-server"></i> SMTP</button>
        @endif
    </div>

    {{-- Send --}}
    <div class="nx-st-panel" role="tabpanel" id="nx-panel-send" aria-labelledby="nx-tab-send">
        <div class="nx-st-cols">
            <form method="POST" action="{{ route('admin.mail.send') }}" id="nx-send-form" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-pencil"></i></span>
                    <div><h2>Skriv en mail</h2><p>Vælg en skabelon, tilpas teksten og send.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="mail-template">Skabelon</label>
                        <select id="mail-template">
                            @foreach($templates as $key => $template)
                                <option value="{{ $key }}" data-subject="{{ $template['subject'] }}" data-message="{{ $template['message'] }}">{{ $template['name'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="nx-st-grid" id="maintenance-window" style="margin-top:16px" hidden>
                        <div class="nx-st-field">
                            <label for="maintenance-from">Vedligehold fra</label>
                            <input type="datetime-local" id="maintenance-from">
                        </div>
                        <div class="nx-st-field">
                            <label for="maintenance-to">Vedligehold til</label>
                            <input type="datetime-local" id="maintenance-to">
                        </div>
                        <p class="nx-st-hint nx-st-span" style="margin-top:-8px">Perioden sættes automatisk ind i mailen.</p>
                    </div>

                    <hr class="nx-st-sep">

                    <div class="nx-st-field">
                        <span class="nx-st-label">Modtagere</span>
                        <div class="nx-st-seg nx-st-seg--block nx-st-seg--wrap" role="radiogroup" aria-label="Modtagere">
                            <label><input type="radio" name="audience" value="single" checked><span><i class="fa fa-user"></i> Én kunde</span></label>
                            <label><input type="radio" name="audience" value="admins"><span><i class="fa fa-user-secret"></i> Admins ({{ $adminCount }})</span></label>
                            <label><input type="radio" name="audience" value="all"><span><i class="fa fa-users"></i> Alle ({{ $users->count() }})</span></label>
                        </div>
                    </div>
                    <div class="nx-st-field" id="user-select" style="margin-top:14px">
                        <label for="nx-user-filter">Kunde</label>
                        <div class="nx-st-input-icon" style="margin-bottom:8px"><i class="fa fa-search"></i><input type="search" id="nx-user-filter" placeholder="Søg på navn eller e-mail" autocomplete="off"></div>
                        <select name="user_id" id="nx-user-id" size="5" style="min-height:150px">
                            @foreach($users as $user)
                                <option value="{{ $user->id }}" @selected($loop->first)>{{ $user->email }} — {{ $user->username }}</option>
                            @endforeach
                        </select>
                    </div>

                    <hr class="nx-st-sep">

                    <div class="nx-st-field">
                        <label for="mail-subject">Emne</label>
                        <input type="text" id="mail-subject" name="subject" maxlength="191" required placeholder="Vigtig besked fra {{ config('app.name', 'Nodexa') }}">
                    </div>
                    <div class="nx-st-field" style="margin-top:16px">
                        <label for="mail-message">Besked</label>
                        <textarea id="mail-message" name="message" rows="12" required placeholder="Hej @{{name}},&#10;&#10;Skriv din besked her…"></textarea>
                        <div class="nx-st-vars" aria-label="Indsæt variabel">
                            @foreach(['name', 'username', 'email', 'app_name'] as $var)
                                @php $token = '{' . '{' . $var . '}' . '}'; @endphp
                                <button type="button" data-var="{{ $token }}">{{ $token }}</button>
                            @endforeach
                        </div>
                        <p class="nx-st-hint">Tryk på en variabel for at indsætte den. Den bliver skiftet ud med kundens oplysninger.</p>
                    </div>
                </div>
                <div class="nx-st-card-foot">
                    <p class="nx-st-note" id="nx-send-summary"></p>
                    <button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled(!$canManageMail)><i class="fa fa-paper-plane"></i> Send mail</button>
                </div>
            </form>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-eye"></i></span>
                        <div><h2>Forhåndsvisning</h2><p>Sådan ser mailen ud for kunden.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-preview">
                            <div class="nx-st-preview-top">Fra {{ $fromName }} &lt;{{ $fromAddress }}&gt;<strong id="nx-preview-subject">Intet emne</strong></div>
                            <div class="nx-st-preview-body"><div class="nx-st-preview-brand"><span>{{ mb_substr(config('app.name', 'N'), 0, 1) }}</span>{{ config('app.name', 'Nodexa') }}</div><div id="nx-preview-body"></div></div>
                        </div>
                    </div>
                </section>

                <form method="POST" action="{{ route('admin.mail.test') }}" id="test-mail-form" class="nx-st-card">
                    @csrf
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-flask"></i></span>
                        <div><h2>Send en test</h2><p>Kun til dig. Kunderne får intet.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="nx-test-email">Testmodtager</label>
                            <input type="email" id="nx-test-email" name="test_email" value="{{ auth()->user()->email }}" required>
                        </div>
                        <input type="hidden" name="subject" id="test-subject">
                        <input type="hidden" name="message" id="test-message">
                        <button type="submit" class="nx-st-btn" style="width:100%;margin-top:12px" @disabled(!$canManageMail)><i class="fa fa-paper-plane-o"></i> Send test</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Resend --}}
    <div class="nx-st-panel" role="tabpanel" id="nx-panel-resend" aria-labelledby="nx-tab-resend" hidden>
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-repeat"></i></span>
                <div><h2>Gensend mails</h2><p>Send velkomst-, server- eller VPS-mailen igen til ejeren.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-toolbar">
                    <div class="nx-st-seg nx-st-seg--wrap" role="radiogroup" aria-label="Type">
                        <label><input type="radio" name="nx-resend-kind" value="welcome" checked><span><i class="fa fa-hand-peace-o"></i> Velkomst</span></label>
                        <label><input type="radio" name="nx-resend-kind" value="server"><span><i class="fa fa-gamepad"></i> Server</span></label>
                        @if($canManageMail)<label><input type="radio" name="nx-resend-kind" value="vps"><span><i class="fa fa-cloud"></i> VPS</span></label>@endif
                    </div>
                    <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-resend-search" placeholder="Søg på navn, e-mail, ID eller hostname" autocomplete="off"></div>
                </div>

                <div class="nx-st-list" data-kind="welcome">
                    @forelse($users as $user)
                        <form method="POST" action="{{ route('admin.mail.resend-welcome', $user->id) }}" class="nx-st-row" data-search="{{ mb_strtolower($user->username . ' ' . $user->email . ' ' . $user->name_first . ' ' . $user->name_last) }}">
                            @csrf
                            <span class="nx-st-row-avatar">@if(\Pterodactyl\Services\Nodexa\UserAvatar::hasUpload($user))<img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url($user) }}" alt="" loading="lazy">@else{{ mb_substr($user->username, 0, 1) }}@endif</span>
                            <span class="nx-st-row-main"><strong>{{ $user->username }}</strong><small>{{ $user->email }}</small></span>
                            <button class="nx-st-btn nx-st-btn--sm" @disabled(!$canManageMail)><i class="fa fa-repeat"></i> Gensend</button>
                        </form>
                    @empty
                        <div class="nx-st-empty"><i class="fa fa-users"></i>Ingen kunder endnu.</div>
                    @endforelse
                </div>

                <div class="nx-st-list" data-kind="server" hidden>
                    <p class="nx-st-hint" style="margin:0 0 4px">De 50 nyeste servere.</p>
                    @forelse($recentServers as $server)
                        <form method="POST" action="{{ route('admin.mail.resend-server', $server->id) }}" class="nx-st-row" data-search="{{ mb_strtolower($server->id . ' ' . $server->name . ' ' . ($server->user->email ?? '') . ' ' . ($server->user->username ?? '')) }}">
                            @csrf
                            <span class="nx-st-row-avatar"><i class="fa fa-gamepad"></i></span>
                            <span class="nx-st-row-main"><strong>#{{ $server->id }} · {{ $server->name }}</strong><small>{{ $server->user ? $server->user->email : 'Ingen ejer' }}</small></span>
                            <button class="nx-st-btn nx-st-btn--sm" @disabled(!$server->user || !$canManageMail)><i class="fa fa-repeat"></i> Gensend</button>
                        </form>
                    @empty
                        <div class="nx-st-empty"><i class="fa fa-gamepad"></i>Ingen servere fundet.</div>
                    @endforelse
                </div>

                @if($canManageMail)
                    <div class="nx-st-list" data-kind="vps" hidden>
                        <p class="nx-st-hint" style="margin:0 0 4px">Aktive, leverede VPS'er. Adgangskoden kommer kun med, hvis det er slået til under Automatiske mails.</p>
                        @forelse($recentVps as $vps)
                            <form method="POST" action="{{ route('admin.mail.resend-vps', $vps->id) }}" class="nx-st-row" data-search="{{ mb_strtolower($vps->id . ' ' . $vps->hostname . ' ' . $vps->username . ' ' . $vps->email) }}" onsubmit="return confirm('Gensend VPS-leveringsmailen til ejeren?');">
                                @csrf
                                <span class="nx-st-row-avatar"><i class="fa fa-cloud"></i></span>
                                <span class="nx-st-row-main"><strong>#{{ $vps->id }} · {{ $vps->hostname }}</strong><small>{{ $vps->username }} · {{ $vps->email }}</small></span>
                                <button class="nx-st-btn nx-st-btn--sm" type="submit"><i class="fa fa-repeat"></i> Gensend</button>
                            </form>
                        @empty
                            <div class="nx-st-empty"><i class="fa fa-cloud"></i>Ingen aktive VPS'er.</div>
                        @endforelse
                    </div>
                @endif
                <div class="nx-st-empty" id="nx-resend-none" hidden><i class="fa fa-search"></i>Intet matcher din søgning.</div>
            </div>
        </section>
    </div>

    {{-- Automatic --}}
    <div class="nx-st-panel" role="tabpanel" id="nx-panel-auto" aria-labelledby="nx-tab-auto" hidden>
        <div class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-file-text-o"></i></span>
                <div><h2>Mailskabeloner</h2><p>Ret teksterne i fakturamails, tilbud, velkomstmail og server klar.</p></div>
                <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.mail.templates') }}"><i class="fa fa-pencil"></i> Redigér skabeloner</a>
            </div>
        </div>
        <div class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-paper-plane"></i></span>
                <div><h2>Sendte mails</h2><p>Se alle mails, kunderne har fået, og send dem igen.</p></div>
                <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.mail.sent') }}"><i class="fa fa-inbox"></i> Sendte mails</a>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.mail.vps-delivery') }}" class="nx-st-card" data-nx-dirty>
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-cloud"></i></span>
                <div><h2>VPS-levering</h2><p>Sendes automatisk til ejeren, når en VPS er klar.</p></div>
                @if($vpsDeliveryPreferences['enabled'])<span class="nx-st-badge nx-st-badge--good"><i class="fa fa-check"></i> Til</span>@else<span class="nx-st-badge">Fra</span>@endif
            </div>
            <div class="nx-st-card-body">
                <label class="nx-st-switch">
                    <span><strong>Send leveringsmail</strong><small>Sendes via SMTP efter en vellykket levering.</small></span>
                    <input type="checkbox" name="enabled" value="1" @checked($vpsDeliveryPreferences['enabled']) @disabled(!$canManageMail)>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
                <label class="nx-st-switch">
                    <span><strong>Medtag adgangskode</strong><small>Kun hvis den er tilgængelig. Ellers linker mailen til kundens VPS-panel.</small></span>
                    <input type="checkbox" name="credentials" value="1" @checked($vpsDeliveryPreferences['credentials']) @disabled(!$canManageMail)>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
                <div class="nx-st-alert nx-st-alert--info" style="margin:14px 0 0">
                    <i class="fa fa-info-circle"></i>
                    <p>Brugernavnet kommer med, når styresystemet genkendes. Adgangskoder i mails kan blive liggende i indbakken, så bed kunderne skifte den efter første login.</p>
                </div>
            </div>
            @if($canManageMail)
                <div class="nx-st-card-foot">
                    <p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Ændret. Husk at gemme">Indstillingerne er gemt.</span></p>
                    <button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> Gem</button>
                </div>
            @endif
        </form>
        <p class="nx-st-note"><i class="fa fa-info-circle"></i> Velkomst- og servermails sendes af panelet selv. Du kan gensende dem under <strong>Gensend</strong>.</p>
    </div>

    {{-- SMTP (owner only) --}}
    @if($canSmtp)
        <div class="nx-st-panel" role="tabpanel" id="nx-panel-smtp" aria-labelledby="nx-tab-smtp" hidden>
            @if($disabled)
                <div class="nx-st-alert nx-st-alert--warn">
                    <i class="fa fa-exclamation-triangle"></i>
                    <p><strong>Panelet bruger ikke SMTP.</strong> Kør <code>php artisan nodexa:environment:mail</code> eller sæt <code>MAIL_MAILER=smtp</code> i <code>.env</code> for at styre mailserveren her.</p>
                </div>
            @else
                <form id="nx-smtp-form" class="nx-st-stack" onsubmit="return false">
                    @csrf
                    <section class="nx-st-card">
                        <div class="nx-st-card-head">
                            <span class="nx-st-card-icon"><i class="fa fa-server"></i></span>
                            <div><h2>Mailserver</h2><p>Den SMTP-server, alle mails sendes igennem.</p></div>
                        </div>
                        <div class="nx-st-card-body">
                            <div class="nx-st-grid nx-st-grid--3">
                                <div class="nx-st-field">
                                    <label for="nx-smtp-host">Host</label>
                                    <input required type="text" id="nx-smtp-host" name="mail:mailers:smtp:host" value="{{ old('mail:mailers:smtp:host', config('mail.mailers.smtp.host')) }}" placeholder="smtp.gmail.com">
                                </div>
                                <div class="nx-st-field">
                                    <label for="nx-smtp-port">Port</label>
                                    <input required type="number" id="nx-smtp-port" name="mail:mailers:smtp:port" value="{{ old('mail:mailers:smtp:port', config('mail.mailers.smtp.port')) }}" placeholder="587">
                                </div>
                                <div class="nx-st-field">
                                    <label for="nx-smtp-enc">Kryptering</label>
                                    <select id="nx-smtp-enc" name="mail:mailers:smtp:encryption">
                                        <option value="" @selected($encryption === '' || $encryption === null)>Ingen</option>
                                        <option value="tls" @selected($encryption === 'tls')>TLS (port 587)</option>
                                        <option value="ssl" @selected($encryption === 'ssl')>SSL (port 465)</option>
                                    </select>
                                </div>
                                <div class="nx-st-field">
                                    <label for="nx-smtp-user">Brugernavn <span class="nx-st-opt">valgfri</span></label>
                                    <input type="text" id="nx-smtp-user" name="mail:mailers:smtp:username" value="{{ old('mail:mailers:smtp:username', config('mail.mailers.smtp.username')) }}" autocomplete="off">
                                </div>
                                <div class="nx-st-field" style="grid-column:span 2">
                                    <label for="nx-smtp-pass">Adgangskode <span class="nx-st-opt">valgfri</span></label>
                                    <div class="nx-st-secret">
                                        <input type="password" id="nx-smtp-pass" name="mail:mailers:smtp:password" placeholder="Uændret" autocomplete="new-password">
                                        <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="nx-smtp-pass" aria-label="Vis eller skjul adgangskoden" aria-pressed="false"><i class="fa fa-eye"></i></button>
                                    </div>
                                    <p class="nx-st-hint">Lad feltet være tomt for at beholde den nuværende. Skriv <code>!e</code> for at fjerne den.</p>
                                </div>
                            </div>
                        </div>
                    </section>
                    <section class="nx-st-card">
                        <div class="nx-st-card-head">
                            <span class="nx-st-card-icon"><i class="fa fa-at"></i></span>
                            <div><h2>Afsender</h2><p>Hvem mails ser ud til at komme fra.</p></div>
                        </div>
                        <div class="nx-st-card-body">
                            <div class="nx-st-grid">
                                <div class="nx-st-field">
                                    <label for="nx-from-address">Afsenderadresse</label>
                                    <input required type="email" id="nx-from-address" name="mail:from:address" value="{{ old('mail:from:address', config('mail.from.address')) }}">
                                </div>
                                <div class="nx-st-field">
                                    <label for="nx-from-name">Afsendernavn <span class="nx-st-opt">valgfri</span></label>
                                    <input type="text" id="nx-from-name" name="mail:from:name" value="{{ old('mail:from:name', config('mail.from.name')) }}">
                                </div>
                            </div>
                        </div>
                    </section>
                    <div class="nx-st-savebar">
                        <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Køen genstartes automatisk, når du gemmer.</span></p>
                        <div class="nx-st-actions">
                            <button type="button" id="testButton" class="nx-st-btn"><i class="fa fa-flask"></i> Gem og test</button>
                            <button type="button" id="saveButton" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    @endif
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    $(function () {
        // Sub-tabs, kept in the URL hash so redirects land on the right tab.
        var tabs = $('.nx-st-subtabs [role=tab]');
        function show(name) {
            if (!tabs.filter('[data-tab="' + name + '"]').length) name = 'send';
            tabs.each(function () {
                var on = $(this).data('tab') === name;
                $(this).attr('aria-selected', on ? 'true' : 'false').attr('tabindex', on ? 0 : -1);
                $('#nx-panel-' + $(this).data('tab')).prop('hidden', !on);
            });
        }
        tabs.on('click', function () {
            var name = $(this).data('tab');
            show(name);
            if (history.replaceState) history.replaceState(null, '', '#' + name);
        });
        tabs.on('keydown', function (e) {
            var i = tabs.index(this);
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                var next = tabs.eq((i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length);
                next.trigger('click').trigger('focus');
            }
        });
        show((location.hash || '#send').slice(1));

        // Compose
        var subject = $('#mail-subject'), message = $('#mail-message'), base = '';
        var sample = { name: @json(trim((auth()->user()->name_first ?? '') . ' ' . (auth()->user()->name_last ?? '')) ?: auth()->user()->username), username: @json(auth()->user()->username), email: @json(auth()->user()->email), app_name: @json(config('app.name', 'Nodexa')) };
        function fill(text) { return String(text || '').replace(/\{\{\s*(name|username|email|app_name)\s*\}\}/g, function (m, k) { return sample[k]; }); }
        function preview() {
            $('#nx-preview-subject').text(fill(subject.val()) || 'Intet emne');
            $('#nx-preview-body').text(fill(message.val()) || 'Beskeden vises her, mens du skriver.');
        }
        function fmt(value) {
            if (!value) return '';
            var d = new Date(value);
            return isNaN(d.getTime()) ? value : new Intl.DateTimeFormat('da-DK', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(d);
        }
        function maintenance() {
            if ($('#mail-template').val() !== 'maintenance') return;
            var from = fmt($('#maintenance-from').val()), to = fmt($('#maintenance-to').val()), period = '';
            if (from && to) period = '\n\nMaintenance window: ' + from + ' - ' + to;
            else if (from) period = '\n\nMaintenance starts: ' + from;
            else if (to) period = '\n\nMaintenance is expected to end: ' + to;
            var text = base.indexOf('[[MAINTENANCE_WINDOW]]') !== -1
                ? base.replace('[[MAINTENANCE_WINDOW]]', period)
                : base.replace(/(\n\nRegards,)/, period + '$1');
            if (text === base && period) text = base + period;
            message.val(text);
            preview();
        }
        $('#mail-template').on('change', function () {
            var opt = $(this).find(':selected');
            subject.val(opt.data('subject') || '');
            base = opt.data('message') || '';
            var isMaint = $(this).val() === 'maintenance';
            $('#maintenance-window').prop('hidden', !isMaint);
            if (isMaint) maintenance(); else message.val(base);
            preview();
        }).trigger('change');
        $('#maintenance-from, #maintenance-to').on('change input', maintenance);
        subject.add(message).on('input', preview);

        $('.nx-st-vars button').on('click', function () {
            var el = message[0], v = $(this).data('var'), s = el.selectionStart || 0, e = el.selectionEnd || 0;
            el.value = el.value.slice(0, s) + v + el.value.slice(e);
            el.focus(); el.selectionStart = el.selectionEnd = s + v.length;
            preview();
        });

        // Recipients
        var counts = { single: 1, admins: {{ $adminCount }}, all: {{ $users->count() }} };
        function audience() {
            var a = $('input[name=audience]:checked').val();
            $('#user-select').toggle(a === 'single');
            $('#nx-user-id').prop('required', a === 'single');
            var label = a === 'single' ? ($('#nx-user-id option:selected').text().split(' — ')[0] || 'ingen valgt') : counts[a] + ' modtagere';
            $('#nx-send-summary').html('<i class="fa fa-paper-plane-o"></i> Sendes til ' + $('<span>').text(label).html());
        }
        $('input[name=audience], #nx-user-id').on('change', audience); audience();
        $('#nx-user-filter').on('input', function () {
            var term = $(this).val().trim().toLowerCase();
            $('#nx-user-id option').each(function () { $(this).prop('hidden', term && $(this).text().toLowerCase().indexOf(term) === -1); });
        });
        $('#nx-send-form').on('submit', function () {
            var a = $('input[name=audience]:checked').val();
            if (a !== 'single' && !confirm('Send mailen til ' + counts[a] + ' modtagere nu?')) return false;
        });
        $('#test-mail-form').on('submit', function () {
            $('#test-subject').val(subject.val());
            $('#test-message').val(message.val());
        });

        // Resend lists
        function resendFilter() {
            var kind = $('input[name=nx-resend-kind]:checked').val(), term = $('#nx-resend-search').val().trim().toLowerCase(), list = $('.nx-st-list[data-kind="' + kind + '"]'), matches = 0, rows = list.find('.nx-st-row');
            $('.nx-st-list[data-kind]').prop('hidden', true); list.prop('hidden', false);
            rows.each(function () { var on = !term || String($(this).data('search')).indexOf(term) !== -1; $(this).toggle(on); if (on) matches++; });
            $('#nx-resend-none').prop('hidden', !(rows.length && !matches));
        }
        $('input[name=nx-resend-kind]').on('change', resendFilter);
        $('#nx-resend-search').on('input', resendFilter);
        resendFilter();

        // SMTP
        function smtpData() {
            var data = {};
            $('#nx-smtp-form').find('input[name^="mail:"], select[name^="mail:"]').each(function () { data[this.name] = $(this).val(); });
            return data;
        }
        function smtpError(xhr, verb) {
            var text = '';
            if (!xhr.responseJSON) text = xhr.responseText;
            else if (xhr.responseJSON.error) text = xhr.responseJSON.error;
            else if (xhr.responseJSON.errors) $.each(xhr.responseJSON.errors, function (i, v) { if (v.detail) text += v.detail + ' '; });
            swal({ title: 'Noget gik galt', text: 'Kunne ikke ' + verb + ' mailindstillingerne: ' + text, type: 'error' });
        }
        function saveSmtp() {
            return $.ajax({ method: 'PATCH', url: @json(route('admin.settings.mail')), contentType: 'application/json', data: JSON.stringify(smtpData()), headers: { 'X-CSRF-Token': $('#nx-smtp-form input[name="_token"]').val() } })
                .fail(function (xhr) { smtpError(xhr, 'gemme'); });
        }
        function testSmtp() {
            swal({ type: 'info', title: 'Test mailserveren', text: 'Vi sender en testmail til ' + @json(auth()->user()->email) + '.', showCancelButton: true, confirmButtonText: 'Send test', cancelButtonText: 'Annuller', closeOnConfirm: false, showLoaderOnConfirm: true }, function () {
                $.ajax({ method: 'POST', url: @json(route('admin.settings.mail.test')), headers: { 'X-CSRF-TOKEN': $('#nx-smtp-form input[name="_token"]').val() } })
                    .fail(function (xhr) { smtpError(xhr, 'teste'); })
                    .done(function () { swal({ title: 'Sendt', text: 'Testmailen blev sendt. Tjek din indbakke.', type: 'success' }); });
            });
        }
        function markSaved() { $('#nx-smtp-form .nx-st-savebar').removeClass('is-dirty').find('[data-nx-dirty-text]').text('Gemt. Køen er genstartet.'); }
        $('#testButton').on('click', function () { saveSmtp().done(function () { markSaved(); testSmtp(); }); });
        $('#saveButton').on('click', function () { saveSmtp().done(function () { markSaved(); swal({ title: 'Gemt', text: 'Mailindstillingerne er opdateret, og køen er genstartet.', type: 'success' }); }); });
    });
    </script>
@endsection
