@extends('layouts.admin')

@section('title')
    Egg: {{ $egg->name }}
@endsection

@section('content-header')
@endsection

@section('content')
@php $json = fn ($v) => ! is_null($v) ? json_encode(json_decode($v), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : ''; @endphp
<div class="nx-st nx-mg nx-skin nx-egg">
    @include('partials.admin.egg-header', ['eggTab' => 'configuration'])

    <form action="{{ route('admin.nests.egg.view', $egg->id) }}" enctype="multipart/form-data" method="POST" class="nx-st-card" style="margin-bottom:18px">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-upload"></i></span>
            <div><h2>Opdatér fra fil</h2><p>Erstat eggets indstillinger med en ny JSON-fil. Eksisterende servere beholder deres startkommando og Docker-image.</p></div>
        </div>
        <div class="nx-st-card-body">
            <label class="nx-st-drop"><input type="file" name="import_file" accept=".json,application/json" required><span><i class="fa fa-file-code-o"></i> <span data-nx-file>Vælg eller træk en egg-fil (.json) hertil</span></span></label>
        </div>
        <div class="nx-st-card-foot">
            <span></span>
            <button type="submit" name="_method" value="PUT" class="nx-st-btn nx-st-btn--danger" onclick="return confirm('Overskriv eggets indstillinger med filen?');"><i class="fa fa-upload"></i> Opdatér egg</button>
        </div>
    </form>

    <form action="{{ route('admin.nests.egg.view', $egg->id) }}" method="POST" data-nx-dirty>
        @csrf
        <div class="nx-st-cols nx-st-cols--even">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-tag"></i></span>
                    <div><h2>Grundoplysninger</h2><p>Navn, beskrivelse og identitet.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="pName">Navn</label>
                        <input type="text" id="pName" name="name" value="{{ old('name', $egg->name) }}" required>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="pDescription">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                        <textarea id="pDescription" name="description" rows="5">{{ old('description', $egg->description) }}</textarea>
                        <p class="nx-st-hint">Vises rundt omkring i panelet.</p>
                    </div>
                    <div class="nx-st-grid" style="margin-top:14px">
                        <div class="nx-st-field">
                            <label for="pUuid">UUID <span class="nx-st-opt">kun visning</span></label>
                            <input type="text" id="pUuid" readonly data-nx-ignore value="{{ $egg->uuid }}" class="nx-st-mono" style="opacity:.75">
                        </div>
                        <div class="nx-st-field">
                            <label for="pAuthor">Forfatter <span class="nx-st-opt">kun visning</span></label>
                            <input type="text" id="pAuthor" readonly data-nx-ignore value="{{ $egg->author }}" style="opacity:.75">
                        </div>
                    </div>
                    <p class="nx-st-hint">Forfatteren skifter, hvis du importerer en fil fra en anden forfatter.</p>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-play-circle-o"></i></span>
                    <div><h2>Opstart og images</h2><p>Standarder for nye servere.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="pStartup">Startkommando</label>
                        <textarea id="pStartup" name="startup" rows="3" class="nx-st-mono" spellcheck="false" required>{{ old('startup', $egg->startup) }}</textarea>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="pDockerImages">Docker-images</label>
                        <textarea id="pDockerImages" name="docker_images" rows="4" class="nx-st-mono" spellcheck="false" required>{{ old('docker_images', implode(PHP_EOL, $images)) }}</textarea>
                        <p class="nx-st-hint">Ét pr. linje. Kunder kan vælge mellem dem, hvis der er flere. Tilføj et visningsnavn med <code>Navn|ghcr.io/org/image</code>.</p>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="pConfigFeatures">Funktioner <span class="nx-st-opt">valgfri</span></label>
                        <select name="features[]" id="pConfigFeatures" multiple>
                            @foreach(($egg->features ?? []) as $feature)
                                <option value="{{ $feature }}" selected>{{ $feature }}</option>
                            @endforeach
                        </select>
                        <p class="nx-st-hint">Ekstra funktioner, fx <code>eula</code> eller <code>java_version</code>. Skriv og tryk Enter.</p>
                    </div>
                    <label class="nx-st-switch" style="margin-top:14px">
                        <span><strong>Tving udgående IP</strong><small>Udgående trafik får serverens hoved-IP. Nødvendigt for nogle spil på noder med flere IP'er. Slår intern netværk mellem servere fra.</small></span>
                        <input id="pForceOutgoingIp" name="force_outgoing_ip" type="checkbox" value="1" @checked(old('force_outgoing_ip', $egg->force_outgoing_ip))>
                        <span class="nx-st-toggle" aria-hidden="true"></span>
                    </label>
                </div>
            </section>
        </div>

        <section class="nx-st-card" style="margin-top:18px">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-cogs"></i></span>
                <div><h2>Processtyring</h2><p>Hvordan Wings starter, stopper og læser serveren.</p></div>
                <span class="nx-st-badge nx-st-badge--warn"><i class="fa fa-exclamation-triangle"></i> Avanceret</span>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-alert nx-st-alert--warn" style="margin:0 0 14px"><i class="fa fa-exclamation-triangle"></i><p>Ret kun her, hvis du ved, hvad det gør. Forkerte værdier kan få Wings til at fejle. Vælger du at kopiere fra et andet egg, kan felterne stå tomme.</p></div>
                <div class="nx-st-grid">
                    <div class="nx-st-field">
                        <label for="pConfigFrom">Kopiér indstillinger fra</label>
                        <select name="config_from" id="pConfigFrom">
                            <option value="">Ingen</option>
                            @foreach($egg->nest->eggs as $o)
                                @continue($o->id === $egg->id)
                                <option value="{{ $o->id }}" @selected($egg->config_from === $o->id)>{{ $o->name }} &lt;{{ $o->author }}&gt;</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="nx-st-field">
                        <label for="pConfigStop">Stopkommando</label>
                        <input type="text" id="pConfigStop" name="config_stop" class="nx-st-mono" value="{{ old('config_stop', $egg->config_stop) }}">
                        <p class="nx-st-hint">Sendes for at stoppe serveren pænt. Brug <code>^C</code> for <code>SIGINT</code>.</p>
                    </div>
                    <div class="nx-st-field">
                        <label for="pConfigStartup">Startkonfiguration <span class="nx-st-opt">JSON</span></label>
                        <textarea data-action="handle-tabs" id="pConfigStartup" name="config_startup" rows="7" class="nx-st-mono" spellcheck="false">{{ old('config_startup', $json($egg->config_startup)) }}</textarea>
                        <p class="nx-st-hint">Hvilken tekst i konsollen der betyder, at serveren er startet.</p>
                    </div>
                    <div class="nx-st-field">
                        <label for="pConfigLogs">Logkonfiguration <span class="nx-st-opt">JSON</span></label>
                        <textarea data-action="handle-tabs" id="pConfigLogs" name="config_logs" rows="7" class="nx-st-mono" spellcheck="false">{{ old('config_logs', $json($egg->config_logs)) }}</textarea>
                        <p class="nx-st-hint">Hvor logfiler ligger, og om Wings skal lave egne logs.</p>
                    </div>
                    <div class="nx-st-field nx-st-span">
                        <label for="pConfigFiles">Konfigurationsfiler <span class="nx-st-opt">JSON</span></label>
                        <textarea data-action="handle-tabs" id="pConfigFiles" name="config_files" rows="8" class="nx-st-mono" spellcheck="false">{{ old('config_files', $json($egg->config_files)) }}</textarea>
                        <p class="nx-st-hint">Hvilke filer Wings retter ved opstart, og hvad der ændres.</p>
                    </div>
                </div>
            </div>
        </section>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions">
                <button id="deleteButton" type="submit" name="_method" value="DELETE" class="nx-st-btn nx-st-btn--ghost nx-st-btn--danger" onclick="return confirm('Slet egget {{ addslashes($egg->name) }}? Det kan ikke fortrydes.');"><i class="fa fa-trash-o"></i> Slet</button>
                <a href="{{ route('admin.nests.egg.export', $egg->id) }}" class="nx-st-btn"><i class="fa fa-download"></i> Eksportér</a>
                <button type="submit" name="_method" value="PATCH" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem egg</button>
            </div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    $('#pConfigFrom').select2({ width: '100%' });
    $('#pConfigFeatures').select2({ tags: true, selectOnClose: false, tokenSeparators: [',', ' '], width: '100%' });
    $('textarea[data-action="handle-tabs"]').on('keydown', function (event) {
        if (event.keyCode === 9) {
            event.preventDefault();
            this.setRangeText('    ', this.selectionStart, this.selectionEnd, 'end');
        }
    });
    </script>
@endsection
