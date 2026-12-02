@extends('layouts.admin')
@section('title', 'Discord Bot')
@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@include('partials.admin.manage-copy')
@php
    $on = $settings->enabled();
    $botReady = $settings->ready();
    $alerts = $settings->alerts();
    $state = !$on ? ['Slået fra', 'mute'] : ($botReady ? ['Aktiv', 'good'] : ['Mangler oplysninger', 'warn']);
@endphp

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Discord Bot</span></div>
            <h1>Discord Bot</h1>
            <p>Kunder styrer servere, ser konto og skriver tickets fra Discord. Staff får alarmer og svarer på tickets direkte fra en kanal.</p>
        </div>
        <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.discord.giveaways') }}" style="align-self:center;margin-left:auto;margin-right:10px"><i class="fa fa-gift"></i> Giveaways</a>
        <span class="nx-mg-pill nx-mg-pill--{{ $state[1] }}" style="align-self:center"><span class="nx-mg-dot is-{{ $state[1] === 'good' ? 'ok' : ($state[1] === 'mute' ? '' : 'warn') }}"></span> {{ $state[0] }}</span>
    </div>

    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif
    @if($errors->any())
        <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
    @endif
    @if(!$ready)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-database"></i><p><strong>Databaseopdatering mangler.</strong> Kør Nodexas normale opdatering eller <code>php artisan migrate --force</code>.</p></div>
    @endif
    @if(!$sodium)
        <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-lock"></i><p><strong>PHP-udvidelsen sodium mangler.</strong> Den bruges til at bekræfte, at beskeder kommer fra Discord. Installér fx <code>php8.3-sodium</code> og genstart PHP-FPM.</p></div>
    @endif

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-link"></i><span><small>Forbundne kunder</small><strong>{{ $linkedCount }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-terminal"></i><span><small>Kommandoer</small><strong>{{ count($commands) }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-bell"></i><span><small>Staff-alarmer</small><strong>{{ count($alerts) }} / {{ count(\Pterodactyl\Services\Nodexa\Discord\DiscordSettings::ALERTS) }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <form method="POST" action="{{ route('admin.discord.save') }}" autocomplete="off" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-key"></i></span>
                    <div><h2>Forbindelse</h2><p>Fra din app på <a href="https://discord.com/developers/applications" target="_blank" rel="noopener">discord.com/developers</a>.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <label class="nx-st-switch">
                        <span><strong>Bot aktiv</strong><small>Når den er slået fra, svarer botten ikke og sender intet.</small></span>
                        <input type="checkbox" name="enabled" value="1" @checked($on)>
                        <span class="nx-st-toggle" aria-hidden="true"></span>
                    </label>
                    <div class="nx-st-grid" style="margin-top:14px">
                        <div class="nx-st-field">
                            <label for="dc-app">Application ID</label>
                            <input id="dc-app" name="application_id" value="{{ old('application_id', $settings->get('application_id')) }}" inputmode="numeric" spellcheck="false" placeholder="General Information → Application ID">
                        </div>
                        <div class="nx-st-field">
                            <label for="dc-pk">Public key</label>
                            <input id="dc-pk" name="public_key" value="{{ old('public_key', $settings->get('public_key')) }}" spellcheck="false" placeholder="General Information → Public Key">
                        </div>
                        <div class="nx-st-field">
                            <label for="dc-token">Bot token @if($hasToken)<span class="nx-st-opt">gemt</span>@endif</label>
                            <div class="nx-st-secret">
                                <input id="dc-token" type="password" name="bot_token" autocomplete="new-password" placeholder="{{ $hasToken ? 'Tomt = behold nuværende' : 'Bot → Reset Token' }}" maxlength="200">
                                <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="dc-token" aria-label="Vis eller skjul" aria-pressed="false"><i class="fa fa-eye"></i></button>
                            </div>
                        </div>
                        <div class="nx-st-field">
                            <label for="dc-secret">Client secret @if($hasSecret)<span class="nx-st-opt">gemt</span>@endif</label>
                            <div class="nx-st-secret">
                                <input id="dc-secret" type="password" name="client_secret" autocomplete="new-password" placeholder="{{ $hasSecret ? 'Tomt = behold nuværende' : 'OAuth2 → Client Secret' }}" maxlength="200">
                                <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="dc-secret" aria-label="Vis eller skjul" aria-pressed="false"><i class="fa fa-eye"></i></button>
                            </div>
                        </div>
                    </div>
                    <p class="nx-st-hint"><i class="fa fa-lock"></i> Token og secret gemmes krypteret og vises aldrig igen.</p>

                    <p class="nx-st-subhead" style="margin-top:20px">Din Discord-server</p>
                    <div class="nx-st-grid nx-st-grid--3">
                        <div class="nx-st-field">
                            <label for="dc-guild">Server-id</label>
                            <input id="dc-guild" name="guild_id" value="{{ old('guild_id', $settings->get('guild_id')) }}" inputmode="numeric" placeholder="Højreklik serveren → Kopiér id">
                        </div>
                        <div class="nx-st-field">
                            <label for="dc-channel">Staff-kanal-id</label>
                            <input id="dc-channel" name="staff_channel_id" value="{{ old('staff_channel_id', $settings->get('staff_channel_id')) }}" inputmode="numeric" placeholder="Privat kanal til staff">
                        </div>
                        <div class="nx-st-field">
                            <label for="dc-role">Kunde-rolle-id <span class="nx-st-opt">valgfri</span></label>
                            <input id="dc-role" name="customer_role_id" value="{{ old('customer_role_id', $settings->get('customer_role_id')) }}" inputmode="numeric" placeholder="Rolle til aktive kunder">
                        </div>
                    </div>
                    <p class="nx-st-hint">Slå <strong>Udviklertilstand</strong> til under Discord → Indstillinger → Avanceret for at kunne kopiere id'er. Botten skal have en rolle <em>over</em> Kunde-rollen.</p>
                    <label class="nx-st-switch" style="margin-top:14px">
                        <span><strong>Tilføj kunder til Discord-serveren</strong><small>Når en kunde forbinder sin konto, kommer de automatisk ind på din server.</small></span>
                        <input type="checkbox" name="auto_join" value="1" @checked($settings->get('auto_join') === '1')>
                        <span class="nx-st-toggle" aria-hidden="true"></span>
                    </label>

                    <p class="nx-st-subhead" style="margin-top:20px">Staff-alarmer i kanalen</p>
                    @foreach(\Pterodactyl\Services\Nodexa\Discord\DiscordSettings::ALERTS as $key => $label)
                        <label class="nx-st-switch">
                            <span><strong>{{ $label }}</strong></span>
                            <input type="checkbox" name="alerts[]" value="{{ $key }}" @checked(in_array($key, $alerts, true))>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                    @endforeach
                </div>
                <div class="nx-st-card-foot">
                    <span></span>
                    <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button>
                </div>
            </form>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-users"></i></span>
                    <div><h2>Forbundne kunder</h2><p>De seneste 25.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-mg-scroll">
                        <table class="nx-mg-table">
                            <thead><tr><th>Discord</th><th>Konto</th><th>DM</th><th>Rolle</th><th>Forbundet</th></tr></thead>
                            <tbody>
                            @forelse($linked as $link)
                                <tr>
                                    <td><strong>{{ $link->username }}</strong><br><span class="nx-st-mono" style="font-size:11px">{{ $link->discord_id }}</span></td>
                                    <td><a href="{{ route('admin.users.view', $link->user_id) }}">{{ $link->email }}</a></td>
                                    <td><span class="nx-mg-pill nx-mg-pill--{{ $link->dm_enabled ? 'good' : 'mute' }}">{{ $link->dm_enabled ? 'Til' : 'Fra' }}</span></td>
                                    <td><span class="nx-mg-pill nx-mg-pill--{{ $link->has_role ? 'good' : 'mute' }}">{{ $link->has_role ? 'Kunde' : '–' }}</span></td>
                                    <td>{{ $link->linked_at ? \Carbon\Carbon::parse($link->linked_at)->format('d.m.Y H:i') : '–' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5">Ingen kunder har forbundet Discord endnu. De gør det under Services Hub på hjemmesiden eller med <code>/link</code>.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-list-ol"></i></span>
                    <div><h2>Opsætning</h2><p>Gøres én gang.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <ol style="margin:0;padding-left:18px;display:grid;gap:12px;color:var(--st-muted)">
                        <li>Opret en app på <a href="https://discord.com/developers/applications" target="_blank" rel="noopener">Discord Developer Portal</a>, og udfyld felterne til venstre.</li>
                        <li>Indsæt under <strong>General Information → Interactions Endpoint URL</strong>:
                            <div class="nx-st-secret" style="margin-top:6px"><input readonly value="{{ $interactionsUrl }}" class="nx-st-mono" onclick="this.select()"><button type="button" class="nx-st-btn nx-st-btn--icon" data-copy="{{ $interactionsUrl }}" aria-label="Kopiér"><i class="fa fa-clone"></i></button></div>
                            <small>Gem først her, ellers kan Discord ikke bekræfte adressen.</small>
                        </li>
                        <li>Tilføj under <strong>OAuth2 → Redirects</strong>:
                            <div class="nx-st-secret" style="margin-top:6px"><input readonly value="{{ $redirectUrl }}" class="nx-st-mono" onclick="this.select()"><button type="button" class="nx-st-btn nx-st-btn--icon" data-copy="{{ $redirectUrl }}" aria-label="Kopiér"><i class="fa fa-clone"></i></button></div>
                        </li>
                        <li>Invitér botten til din Discord-server:
                            @if($inviteUrl)<div style="margin-top:6px"><a class="nx-st-btn nx-st-btn--sm" href="{{ $inviteUrl }}" target="_blank" rel="noopener"><i class="fa fa-user-plus"></i> Invitér botten</a></div>@else<small> (kræver Application ID)</small>@endif
                        </li>
                        <li>Registrér kommandoerne, og send en testbesked.</li>
                    </ol>
                    <div class="nx-st-actions" style="margin-top:16px">
                        <form method="POST" action="{{ route('admin.discord.commands') }}">@csrf<button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm" @disabled(!$botReady)><i class="fa fa-terminal"></i> Registrér kommandoer</button></form>
                        <form method="POST" action="{{ route('admin.discord.test') }}">@csrf<button class="nx-st-btn nx-st-btn--sm" @disabled(!$botReady)><i class="fa fa-paper-plane"></i> Send testbesked</button></form>
                        <form method="POST" action="{{ route('admin.discord.roles') }}">@csrf<button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" @disabled(!$botReady)><i class="fa fa-refresh"></i> Synkronisér roller</button></form>
                    </div>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-terminal"></i></span>
                    <div><h2>Kommandoer</h2><p>Svar er kun synlige for den, der spørger.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <ul style="list-style:none;margin:0;padding:0;display:grid;gap:8px">
                        @foreach($commands as $command)
                            <li style="display:flex;gap:10px;color:var(--st-muted)"><code style="min-width:78px">/{{ $command['name'] }}</code> {{ $command['description'] }}</li>
                        @endforeach
                    </ul>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-shield"></i></span>
                    <div><h2>Sikkerhed</h2><p>Godt at vide.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <ul style="list-style:none;margin:0;padding:0;display:grid;gap:10px">
                        <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-check" style="color:var(--st-accent);margin-top:3px"></i> Alle beskeder fra Discord bekræftes med appens Public key.</li>
                        <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-check" style="color:var(--st-accent);margin-top:3px"></i> Kunder kan kun bruge botten efter at have forbundet kontoen på hjemmesiden. De får samme rettigheder som i panelet.</li>
                        <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-check" style="color:var(--st-accent);margin-top:3px"></i> Staff kan kun svare på tickets i de afdelinger, deres rolle giver adgang til.</li>
                        <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-check" style="color:var(--st-accent);margin-top:3px"></i> Botten pinger aldrig @everyone eller roller.</li>
                    </ul>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
@endsection
