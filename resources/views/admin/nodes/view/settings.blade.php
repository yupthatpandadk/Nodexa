@extends('layouts.admin')

@section('title')
    {{ $node->name }}: Indstillinger
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $pub = (string) (int) old('public', $node->public);
    $scheme = old('scheme', $node->scheme);
    $proxy = (string) (int) old('behind_proxy', $node->behind_proxy);
    $maint = (string) (int) old('maintenance_mode', $node->maintenance_mode);
@endphp
<div class="nx-st nx-db nx-mg nx-nv">
    @include('partials.admin.node-header', ['nodeTab' => 'settings'])

    <form action="{{ route('admin.nodes.view.settings', $node->id) }}" method="POST" data-nx-dirty>
        @csrf
        @method('PATCH')
        <div class="nx-st-cols nx-st-cols--even">
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-tag"></i></span>
                        <div><h2>Generelt</h2><p>Navn, sted og synlighed.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="ns-name">Navn</label>
                            <input id="ns-name" type="text" name="name" maxlength="100" autocomplete="off" value="{{ old('name', $node->name) }}">
                            <p class="nx-st-hint">Bogstaver, tal, mellemrum og <code>_.-</code>.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="ns-desc">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                            <textarea id="ns-desc" name="description" rows="3" style="min-height:90px">{{ old('description', $node->description) }}</textarea>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="ns-loc">Location</label>
                            <select id="ns-loc" name="location_id">
                                @foreach($locations as $location)
                                    <option value="{{ $location->id }}" @selected((int) old('location_id', $node->location_id) === $location->id)>{{ $location->short }}{{ $location->long ? ' – ' . $location->long : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Automatisk placering</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" name="public" value="1" @checked($pub === '1')><span><i class="fa fa-eye"></i> Offentlig</span></label>
                                <label><input type="radio" name="public" value="0" @checked($pub === '0')><span><i class="fa fa-eye-slash"></i> Privat</span></label>
                            </div>
                            <p class="nx-st-hint">Privat betyder, at nye servere ikke placeres her automatisk.</p>
                        </div>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-wrench"></i></span>
                        <div><h2>Vedligehold</h2><p>Luk midlertidigt for kundernes servere.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-seg nx-st-seg--block">
                            <label><input type="radio" name="maintenance_mode" value="0" @checked($maint === '0')><span><i class="fa fa-check"></i> Normal drift</span></label>
                            <label><input type="radio" name="maintenance_mode" value="1" @checked($maint === '1')><span><i class="fa fa-wrench"></i> Vedligehold</span></label>
                        </div>
                        <p class="nx-st-hint">Under vedligehold kan kunderne ikke bruge servere på noden.</p>
                    </div>
                </section>
            </div>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-plug"></i></span>
                        <div><h2>Forbindelse</h2><p>Hvordan panelet og browsere når Wings.</p></div>
                        <span class="nx-st-badge nx-st-badge--warn" title="Kræver genstart af Wings"><i class="fa fa-power-off"></i> Genstart Wings</span>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="ns-fqdn">Domæne (FQDN)</label>
                            <input id="ns-fqdn" type="text" name="fqdn" autocomplete="off" spellcheck="false" value="{{ old('fqdn', $node->fqdn) }}" placeholder="node.example.com">
                            <p class="nx-st-hint">Brug et domæne. En IP-adresse virker kun uden SSL, fordi der ikke kan udstedes certifikater til IP'er.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Protokol</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" name="scheme" value="https" @checked($scheme === 'https')><span><i class="fa fa-lock"></i> HTTPS (SSL)</span></label>
                                <label><input type="radio" name="scheme" value="http" @checked($scheme !== 'https')><span><i class="fa fa-unlock"></i> HTTP</span></label>
                            </div>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Proxy</span>
                            <div class="nx-st-seg nx-st-seg--block">
                                <label><input type="radio" name="behind_proxy" value="0" @checked($proxy === '0')><span>Ingen proxy</span></label>
                                <label><input type="radio" name="behind_proxy" value="1" @checked($proxy === '1')><span><i class="fa fa-cloud"></i> Bag proxy</span></label>
                            </div>
                            <p class="nx-st-hint">Vælg "Bag proxy" ved fx Cloudflare, så Wings ikke leder efter certifikater ved opstart.</p>
                        </div>
                        <div class="nx-st-grid" style="margin-top:14px">
                            <div class="nx-st-field">
                                <label for="ns-port">Daemon-port</label>
                                <input id="ns-port" type="number" min="1" max="65535" name="daemonListen" value="{{ old('daemonListen', $node->daemonListen) }}">
                            </div>
                            <div class="nx-st-field">
                                <label for="ns-sftp">SFTP-port</label>
                                <input id="ns-sftp" type="number" min="1" max="65535" name="daemonSFTP" value="{{ old('daemonSFTP', $node->daemonSFTP) }}">
                            </div>
                        </div>
                        <p class="nx-st-hint">Wings har sin egen SFTP-server. Brug <strong>ikke</strong> samme port som maskinens SSH.</p>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-tachometer"></i></span>
                        <div><h2>Kapacitet</h2><p>Hvor meget servere må bruge i alt.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-grid">
                            <div class="nx-st-field">
                                <label for="ns-mem">RAM <span class="nx-st-opt">MiB</span></label>
                                <input id="ns-mem" type="text" inputmode="numeric" name="memory" data-multiplicator="true" value="{{ old('memory', $node->memory) }}">
                                <p class="nx-st-hint" data-gib-for="ns-mem"></p>
                            </div>
                            <div class="nx-st-field">
                                <label for="ns-memo">Overallokering <span class="nx-st-opt">%</span></label>
                                <input id="ns-memo" type="text" inputmode="numeric" name="memory_overallocate" value="{{ old('memory_overallocate', $node->memory_overallocate) }}">
                            </div>
                            <div class="nx-st-field">
                                <label for="ns-disk">Disk <span class="nx-st-opt">MiB</span></label>
                                <input id="ns-disk" type="text" inputmode="numeric" name="disk" data-multiplicator="true" value="{{ old('disk', $node->disk) }}">
                                <p class="nx-st-hint" data-gib-for="ns-disk"></p>
                            </div>
                            <div class="nx-st-field">
                                <label for="ns-disko">Overallokering <span class="nx-st-opt">%</span></label>
                                <input id="ns-disko" type="text" inputmode="numeric" name="disk_overallocate" value="{{ old('disk_overallocate', $node->disk_overallocate) }}">
                            </div>
                            <div class="nx-st-field nx-st-span">
                                <label for="ns-upload">Maks. upload i filhåndteringen <span class="nx-st-opt">MiB</span></label>
                                <input id="ns-upload" type="text" inputmode="numeric" name="upload_size" value="{{ old('upload_size', $node->upload_size) }}">
                            </div>
                        </div>
                        <p class="nx-st-hint">Overallokering lader dig tildele mere end grænsen, fx 10 % ekstra. <code>-1</code> slår kontrollen fra.</p>
                    </div>
                </section>
            </div>
        </div>

        <section class="nx-st-card nx-nv-danger" style="margin-top:18px">
            <div class="nx-st-card-body">
                <label class="nx-st-switch" style="border-color:rgba(248,113,113,.3)">
                    <span><strong>Nulstil daemon-nøglen</strong><small>Laver en ny hemmelig nøgle. Wings skal have den nye config bagefter, ellers mister panelet forbindelsen.</small></span>
                    <input type="checkbox" name="reset_secret" id="reset_secret">
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
            </div>
        </section>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem ændringer</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    @stack('nx-node-scripts')
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    (function () {
        document.querySelectorAll('[data-gib-for]').forEach(function (hint) {
            var input = document.getElementById(hint.getAttribute('data-gib-for'));
            function show() { var v = parseInt(input.value, 10); hint.textContent = v > 0 ? '≈ ' + (v / 1024).toLocaleString('da-DK', { maximumFractionDigits: 1 }) + ' GiB' : ''; }
            input.addEventListener('input', show); show();
        });
        var reset = document.getElementById('reset_secret');
        reset.closest('form').addEventListener('submit', function (e) {
            if (reset.checked && !confirm('Nulstil daemon-nøglen? Du skal opdatere config.yml på noden bagefter.')) e.preventDefault();
        });
    })();
    </script>
@endsection
