@extends('layouts.admin')

@section('title')
    Ny node
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $secure = request()->isSecure();
    $pub = (string) old('public', '1');
    $scheme = old('scheme', 'https');
    $proxy = (string) old('behind_proxy', '0');
@endphp
<div class="nx-st nx-mg nx-skin">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.nodes') }}">Noder</a><i class="fa fa-angle-right"></i><span>Ny</span></div>
            <h1>Ny node</h1>
            <p>Tilføj en maskine, der kører Nodexa Engine eller Wings. Bagefter får du konfigurationen til noden.</p>
        </div>
        <a href="{{ route('admin.nodes') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Tilbage</a>
    </div>

    @if($locations->isEmpty())
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-map-marker"></i><p><strong>Der er ingen locations endnu.</strong> En node skal høre til en location. <a href="{{ route('admin.locations') }}">Opret en location</a> først.</p></div>
    @endif

    <form action="{{ route('admin.nodes.new') }}" method="POST" data-nx-dirty>
        @csrf
        <div class="nx-st-cols nx-st-cols--even">
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-tag"></i></span>
                        <div><h2>Generelt</h2><p>Navn, sted og synlighed.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pName">Navn</label>
                            <input type="text" name="name" id="pName" maxlength="100" autocomplete="off" value="{{ old('name') }}" placeholder="Fx DE-01" required>
                            <p class="nx-st-hint">Bogstaver, tal, mellemrum og <code>_.-</code>. 1 til 100 tegn.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pDescription">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                            <textarea name="description" id="pDescription" rows="3" style="min-height:90px">{{ old('description') }}</textarea>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pLocationId">Location</label>
                            <select name="location_id" id="pLocationId">
                                @foreach($locations as $location)
                                    <option value="{{ $location->id }}" @selected((int) old('location_id') === $location->id)>{{ $location->short }}{{ $location->long ? ' – ' . $location->long : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Automatisk placering</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" id="pPublicTrue" name="public" value="1" @checked($pub === '1')><span><i class="fa fa-eye"></i> Offentlig</span></label>
                                <label><input type="radio" id="pPublicFalse" name="public" value="0" @checked($pub === '0')><span><i class="fa fa-eye-slash"></i> Privat</span></label>
                            </div>
                            <p class="nx-st-hint">Privat betyder, at nye servere ikke placeres her automatisk.</p>
                        </div>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-plug"></i></span>
                        <div><h2>Forbindelse</h2><p>Hvordan panelet og browsere når Wings.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pFQDN">Domæne (FQDN)</label>
                            <input type="text" name="fqdn" id="pFQDN" autocomplete="off" spellcheck="false" value="{{ old('fqdn') }}" placeholder="node.example.com" required>
                            <p class="nx-st-hint">Brug et domæne. En IP-adresse virker kun uden SSL.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Protokol</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" id="pSSLTrue" name="scheme" value="https" @checked($scheme === 'https' || $secure)><span><i class="fa fa-lock"></i> HTTPS (SSL)</span></label>
                                <label><input type="radio" id="pSSLFalse" name="scheme" value="http" @checked($scheme === 'http' && ! $secure) @disabled($secure)><span><i class="fa fa-unlock"></i> HTTP</span></label>
                            </div>
                            @if($secure)
                                <p class="nx-st-hint" style="color:var(--st-warn)">Panelet kører på HTTPS, så browsere kan kun forbinde til noden med SSL.</p>
                            @else
                                <p class="nx-st-hint">Vælg HTTPS i de fleste tilfælde. HTTP bruges kun med en IP-adresse eller helt uden SSL.</p>
                            @endif
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Proxy</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" id="pProxyFalse" name="behind_proxy" value="0" @checked($proxy === '0')><span>Ingen proxy</span></label>
                                <label><input type="radio" id="pProxyTrue" name="behind_proxy" value="1" @checked($proxy === '1')><span><i class="fa fa-cloud"></i> Bag proxy</span></label>
                            </div>
                            <p class="nx-st-hint">Vælg "Bag proxy" ved fx Cloudflare, så Wings ikke leder efter certifikater ved opstart.</p>
                        </div>
                        <div class="nx-st-grid" style="margin-top:14px">
                            <div class="nx-st-field">
                                <label for="pDaemonListen">Daemon-port</label>
                                <input type="number" min="1" max="65535" name="daemonListen" id="pDaemonListen" value="{{ old('daemonListen', 8080) }}">
                            </div>
                            <div class="nx-st-field">
                                <label for="pDaemonSFTP">SFTP-port</label>
                                <input type="number" min="1" max="65535" name="daemonSFTP" id="pDaemonSFTP" value="{{ old('daemonSFTP', 2022) }}">
                            </div>
                        </div>
                        <p class="nx-st-hint">Wings har sin egen SFTP-server. Brug <strong>ikke</strong> samme port som maskinens SSH. Bag Cloudflare bør daemon-porten være <code>8443</code>.</p>
                    </div>
                </section>
            </div>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-tachometer"></i></span>
                        <div><h2>Kapacitet</h2><p>Hvor meget servere må bruge i alt.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-grid">
                            <div class="nx-st-field">
                                <label for="pMemory">RAM <span class="nx-st-opt">MiB</span></label>
                                <input type="text" inputmode="numeric" name="memory" data-multiplicator="true" id="pMemory" value="{{ old('memory') }}" placeholder="Fx 16384" required>
                                <p class="nx-st-hint" data-gib-for="pMemory"></p>
                            </div>
                            <div class="nx-st-field">
                                <label for="pMemoryOverallocate">Overallokering <span class="nx-st-opt">%</span></label>
                                <input type="text" inputmode="numeric" name="memory_overallocate" id="pMemoryOverallocate" value="{{ old('memory_overallocate', 0) }}">
                            </div>
                            <div class="nx-st-field">
                                <label for="pDisk">Disk <span class="nx-st-opt">MiB</span></label>
                                <input type="text" inputmode="numeric" name="disk" data-multiplicator="true" id="pDisk" value="{{ old('disk') }}" placeholder="Fx 204800" required>
                                <p class="nx-st-hint" data-gib-for="pDisk"></p>
                            </div>
                            <div class="nx-st-field">
                                <label for="pDiskOverallocate">Overallokering <span class="nx-st-opt">%</span></label>
                                <input type="text" inputmode="numeric" name="disk_overallocate" id="pDiskOverallocate" value="{{ old('disk_overallocate', 0) }}">
                            </div>
                        </div>
                        <p class="nx-st-hint">Overallokering: <code>0</code> stopper nye servere, når grænsen er nået. <code>-1</code> slår tjekket fra. Fx <code>20</code> tillader 20 % mere end grænsen.</p>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-folder-open"></i></span>
                        <div><h2>Lagring</h2><p>Hvor serverfilerne gemmes på maskinen.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pDaemonBase">Mappe til serverfiler</label>
                            <input type="text" name="daemonBase" id="pDaemonBase" class="nx-st-mono" spellcheck="false" value="{{ old('daemonBase', '/var/lib/pterodactyl/volumes') }}">
                            <p class="nx-st-hint">Tjek partitionerne hos fx OVH. Her kan det være nødvendigt at bruge <code>/home/daemon-data</code> for at få plads nok.</p>
                        </div>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-list-ol"></i></span>
                        <div><h2>Næste skridt</h2></div>
                    </div>
                    <div class="nx-st-card-body">
                        <ol style="margin:0;padding-left:18px;display:grid;gap:6px;color:var(--st-muted);line-height:1.55">
                            <li>Opret noden her.</li>
                            <li>Kopiér konfigurationen fra fanen <strong>Konfiguration</strong> til noden.</li>
                            <li>Tilføj IP'er og porte under <strong>Porte</strong>.</li>
                        </ol>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Udfyld formularen og opret noden">Udfyld formularen og opret noden.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled($locations->isEmpty())><i class="fa fa-plus"></i> Opret node</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    $('#pLocationId').select2({ width: '100%' });
    document.querySelectorAll('[data-gib-for]').forEach(function (hint) {
        var input = document.getElementById(hint.getAttribute('data-gib-for'));
        function show() { var v = parseInt(input.value, 10); hint.textContent = v > 0 ? '≈ ' + (v / 1024).toLocaleString('da-DK', { maximumFractionDigits: 1 }) + ' GiB' : ''; }
        input.addEventListener('input', show); show();
    });
    </script>
@endsection
