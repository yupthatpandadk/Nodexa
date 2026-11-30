@extends('layouts.admin')
@section('title', 'Proxmox VE')
@section('content-header')
@endsection

@section('content')
@php
    $gb = fn ($b) => number_format(((float) $b) / 1073741824, 1, ',', '.');
    $pct = fn ($used, $total) => $total > 0 ? min(100, round($used / $total * 100)) : 0;
@endphp
@include('partials.admin.manage-assets')

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Proxmox VE</span></div>
            <h1>Proxmox VE</h1>
            <p>Forbind dine egne hypervisorer og se noder, VM'er og containere i Nodexa.</p>
        </div>
    </div>

    <div class="nx-pve-banner">
        <div><strong><i class="fa fa-clone"></i> VM Templates</strong><p>Vælg Ubuntu, Debian, Linux eller Windows Server og opret en ny VM direkte fra Nodexa.</p></div>
        <a href="{{ route('admin.proxmox.templates') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-th-large"></i> Åbn VM Templates</a>
    </div>

    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif
    @if($errors->any())
        <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
    @endif

    @if(!$ready)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-database"></i><p><strong>Databaseopdatering mangler.</strong> Kør Nodexas normale opdatering eller <code>php artisan migrate --force</code> for at aktivere Proxmox.</p></div>
    @else
        <div class="nx-db-kpis">
            <div class="nx-db-kpi"><i class="fa fa-plug"></i><span><small>Forbindelser</small><strong>{{ $connections->count() }}</strong></span></div>
            <div class="nx-db-kpi"><i class="fa fa-sitemap"></i><span><small>Noder</small><strong>{{ $connections->sum(fn ($c) => count($c->nodes ?? [])) }}</strong></span></div>
            <div class="nx-db-kpi"><i class="fa fa-desktop"></i><span><small>VM'er / LXC</small><strong>{{ $connections->sum(fn ($c) => count($c->guests ?? [])) }}</strong></span></div>
        </div>

        <div class="nx-st-cols">
            {{-- Connections --}}
            <div class="nx-st-stack">
                @forelse($connections as $connection)
                    @php
                        [$label, $tone] = !$connection->enabled ? ['Deaktiveret', 'mute']
                            : ($connection->status === 'connected' ? ['Forbundet', 'good']
                            : ($connection->status === 'error' ? ['Forbindelsesfejl', 'bad'] : ['Ikke testet', 'warn']));
                    @endphp
                    <section class="nx-st-card nx-pve-conn" id="proxmox-{{ $connection->id }}">
                        <div class="nx-st-card-head">
                            <span class="nx-st-card-icon"><i class="fa fa-cubes"></i></span>
                            <div><h2>{{ $connection->name }}</h2><p class="nx-st-mono" style="overflow-wrap:anywhere">{{ $connection->endpoint }}</p></div>
                            <span class="nx-mg-pill nx-mg-pill--{{ $tone }}"><span class="nx-mg-dot is-{{ $tone === 'good' ? 'ok' : ($tone === 'mute' ? '' : $tone) }}"></span> {{ $label }}</span>
                        </div>
                        <div class="nx-st-card-body">
                            @if($connection->last_error)
                                <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-triangle"></i><p>{{ $connection->last_error }}</p></div>
                            @endif
                            <div class="nx-pve-facts">
                                <span class="nx-st-badge"><i class="fa fa-key"></i> {{ $connection->token_id }}</span>
                                <span class="nx-st-badge nx-st-badge--{{ $connection->verify_tls ? 'good' : 'warn' }}"><i class="fa fa-{{ $connection->verify_tls ? 'lock' : 'unlock' }}"></i> TLS {{ $connection->verify_tls ? 'tjekkes' : 'tjekkes ikke' }}</span>
                                @if($connection->last_checked_at)<span class="nx-st-badge"><i class="fa fa-clock-o"></i> Testet {{ \Carbon\Carbon::parse($connection->last_checked_at)->format('d.m.Y H:i') }}</span>@endif
                            </div>
                            <div class="nx-st-actions">
                                <form method="POST" action="{{ route('admin.proxmox.sync', $connection->id) }}">
                                    @csrf
                                    <button type="submit" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm" @disabled(!$connection->enabled)><i class="fa fa-refresh"></i> Test og synkronisér</button>
                                </form>
                                <form method="POST" action="{{ route('admin.proxmox.delete', $connection->id) }}" onsubmit="return confirm('Fjern Proxmox-forbindelsen fra Nodexa? Virtuelle maskiner på Proxmox påvirkes ikke.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger"><i class="fa fa-unlink"></i> Fjern</button>
                                </form>
                            </div>

                            @if($connection->snapshot_at)
                                <div class="nx-pve-section">
                                    <p class="nx-st-subhead">Noder · synkroniseret {{ \Carbon\Carbon::parse($connection->snapshot_at)->format('d.m.Y H:i') }}</p>
                                    <div class="nx-mg-scroll">
                                        <table class="nx-mg-table">
                                            <thead><tr><th>Node</th><th>Status</th><th>CPU</th><th>RAM</th></tr></thead>
                                            <tbody>
                                            @forelse($connection->nodes as $node)
                                                <tr>
                                                    <td><strong>{{ $node['name'] }}</strong></td>
                                                    <td><span class="nx-mg-pill nx-mg-pill--{{ $node['status'] === 'online' ? 'good' : 'mute' }}">{{ $node['status'] }}</span></td>
                                                    <td>{{ number_format($node['cpu_percent'], 1, ',', '.') }}%<span class="nx-mg-meter"><i style="width:{{ min(100, (float) $node['cpu_percent']) }}%"></i></span></td>
                                                    <td>{{ $gb($node['memory_used']) }} / {{ $gb($node['memory_total']) }} GB<span class="nx-mg-meter"><i style="width:{{ $pct($node['memory_used'], $node['memory_total']) }}%"></i></span></td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="4">Ingen synlige noder. Kontrollér tokenets Sys.Audit-rettigheder.</td></tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <div class="nx-pve-section">
                                    <p class="nx-st-subhead">VM'er og containere ({{ count($connection->guests) }})</p>
                                    <div class="nx-mg-scroll">
                                        <table class="nx-mg-table">
                                            <thead><tr><th>ID</th><th>Navn</th><th>Node</th><th>Type</th><th>Status</th><th>CPU</th><th>RAM</th></tr></thead>
                                            <tbody>
                                            @forelse($connection->guests as $guest)
                                                <tr>
                                                    <td>{{ $guest['id'] }}</td>
                                                    <td><strong>{{ $guest['name'] }}</strong></td>
                                                    <td>{{ $guest['node'] }}</td>
                                                    <td>{{ $guest['type'] === 'lxc' ? 'LXC' : 'VM' }}</td>
                                                    <td><span class="nx-mg-pill nx-mg-pill--{{ $guest['status'] === 'running' ? 'good' : 'mute' }}">{{ $guest['status'] === 'running' ? 'Kører' : $guest['status'] }}</span></td>
                                                    <td>{{ number_format($guest['cpu_percent'], 1, ',', '.') }}%</td>
                                                    <td>{{ $gb($guest['memory_used']) }} / {{ $gb($guest['memory_total']) }} GB</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="7">Ingen VM'er eller containere synlige. Kontrollér VM.Audit-rettighederne.</td></tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @else
                                <p class="nx-st-note"><i class="fa fa-info-circle"></i> Tryk <strong>Test og synkronisér</strong> for at hente noder og VM'er fra Proxmox.</p>
                            @endif

                            <details class="nx-pve-edit">
                                <summary><i class="fa fa-pencil"></i> Redigér forbindelse</summary>
                                <form method="POST" action="{{ route('admin.proxmox.update', $connection->id) }}" autocomplete="off">
                                    @csrf
                                    @method('PATCH')
                                    <div class="nx-st-grid">
                                        <div class="nx-st-field"><label for="pe-name-{{ $connection->id }}">Navn</label><input id="pe-name-{{ $connection->id }}" type="text" name="name" value="{{ $connection->name }}" maxlength="120" required></div>
                                        <div class="nx-st-field"><label for="pe-url-{{ $connection->id }}">API-adresse</label><input id="pe-url-{{ $connection->id }}" type="url" name="endpoint" value="{{ $connection->endpoint }}" maxlength="255" required></div>
                                        <div class="nx-st-field"><label for="pe-tid-{{ $connection->id }}">Token ID</label><input id="pe-tid-{{ $connection->id }}" type="text" name="token_id" value="{{ $connection->token_id }}" maxlength="255" required spellcheck="false"></div>
                                        <div class="nx-st-field"><label for="pe-sec-{{ $connection->id }}">Nyt token-secret <span class="nx-st-opt">valgfri</span></label><input id="pe-sec-{{ $connection->id }}" type="password" name="token_secret" autocomplete="new-password" placeholder="Tomt = behold nuværende" maxlength="5000"></div>
                                    </div>
                                    <label class="nx-st-switch" style="margin-top:14px"><span><strong>Tjek TLS-certifikat</strong></span><input type="checkbox" name="verify_tls" value="1" @checked($connection->verify_tls)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                                    <label class="nx-st-switch"><span><strong>Forbindelse aktiv</strong></span><input type="checkbox" name="enabled" value="1" @checked($connection->enabled)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                                    <button type="submit" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm" style="margin-top:14px"><i class="fa fa-check"></i> Gem ændringer</button>
                                </form>
                            </details>
                        </div>
                    </section>
                @empty
                    <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-db-empty">
                        <span><i class="fa fa-cubes"></i></span>
                        <h2>Ingen Proxmox-forbindelser endnu</h2>
                        <p>Udfyld formularen for at tilføje din første Proxmox-server.</p>
                    </div></div></section>
                @endforelse
            </div>

            {{-- Connect form + security --}}
            <div class="nx-st-stack">
                <form method="POST" action="{{ route('admin.proxmox.store') }}" autocomplete="off" class="nx-st-card">
                    @csrf
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-plug"></i></span>
                        <div><h2>Tilslut Proxmox</h2><p>Med et API-token med læserettigheder.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pve-name">Navn</label>
                            <input id="pve-name" type="text" name="name" value="{{ old('name') }}" placeholder="Proxmox – Produktion" maxlength="120" required>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pve-endpoint">API-adresse</label>
                            <input id="pve-endpoint" type="url" name="endpoint" value="{{ old('endpoint') }}" placeholder="https://pve.domaene.dk:8006" maxlength="255" required>
                            <p class="nx-st-hint">HTTPS på port 8006 eller en reverse proxy på 443. Private adresser virker, hvis Nodexa kan nå dem.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pve-token-id">Token ID</label>
                            <input id="pve-token-id" type="text" name="token_id" value="{{ old('token_id') }}" placeholder="nodexa@pve!monitoring" maxlength="255" spellcheck="false" required>
                            <p class="nx-st-hint">Opret under <strong>Datacenter → Permissions → API Tokens</strong> med fx rollen <code>PVEAuditor</code>.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pve-token-secret">Token secret</label>
                            <div class="nx-st-secret">
                                <input id="pve-token-secret" type="password" name="token_secret" autocomplete="new-password" placeholder="Indsæt secret" maxlength="5000" required>
                                <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="pve-token-secret" aria-label="Vis eller skjul secret" aria-pressed="false"><i class="fa fa-eye"></i></button>
                            </div>
                            <p class="nx-st-hint"><i class="fa fa-lock"></i> Gemmes krypteret og vises aldrig igen.</p>
                        </div>
                        <label class="nx-st-switch" style="margin-top:14px">
                            <span><strong>Tjek TLS-certifikat</strong><small>Anbefalet. Slå kun fra på et netværk, du stoler på.</small></span>
                            <input type="checkbox" name="verify_tls" value="1" @checked(old('verify_tls', '1'))>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                    </div>
                    <div class="nx-st-card-foot">
                        <span></span>
                        <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem forbindelse</button>
                    </div>
                </form>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-shield"></i></span>
                        <div><h2>Adgang og sikkerhed</h2><p>Godt at vide.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <ul class="nx-ec-covers" style="list-style:none;margin:0;padding:0;display:grid;gap:10px">
                            <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-user-secret" style="color:var(--st-accent);margin-top:3px"></i> Kun ejeren kan se denne side. Eksisterende kunde-VPS'er påvirkes ikke.</li>
                            <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-key" style="color:var(--st-accent);margin-top:3px"></i> Brug et dedikeret token med Privilege Separation og så få rettigheder som muligt, ikke root.</li>
                            <li style="display:flex;gap:10px;color:var(--st-muted)"><i class="fa fa-eye" style="color:var(--st-accent);margin-top:3px"></i> Oversigten er kun læsning: forbindelsestest, noder og VM/LXC.</li>
                        </ul>
                    </div>
                </section>
            </div>
        </div>
    @endif
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=2" defer></script>
@endsection
