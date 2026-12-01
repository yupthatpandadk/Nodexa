@extends('layouts.admin')

@section('title')
    Nyt egg
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<div class="nx-st nx-mg nx-skin nx-egg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.nests') }}">Nests</a><i class="fa fa-angle-right"></i><span>Nyt egg</span></div>
            <h1>Nyt egg</h1>
            <p>Lav et egg fra bunden. Det er ofte nemmere at importere et færdigt egg som JSON.</p>
        </div>
        <a href="{{ route('admin.nests') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Nests</a>
    </div>
<form action="{{ route('admin.nests.egg.new') }}" method="POST" data-nx-dirty>
    @csrf
    <div class="nx-st-cols nx-st-cols--even">
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-tag"></i></span>
                <div><h2>Grundoplysninger</h2><p>Hvad kunderne ser som servertype.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-field">
                    <label for="pNestId">Nest</label>
                    <select name="nest_id" id="pNestId">
                        @foreach($nests as $nest)
                            <option value="{{ $nest->id }}" @selected((int) old('nest_id') === $nest->id)>{{ $nest->name }} &lt;{{ $nest->author }}&gt;</option>
                        @endforeach
                    </select>
                    <p class="nx-st-hint">En nest er en kategori. Saml eggs, der hører sammen, i samme nest.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pName">Navn</label>
                    <input type="text" id="pName" name="name" value="{{ old('name') }}" placeholder="Fx Paper" required>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pDescription">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                    <textarea id="pDescription" name="description" rows="5">{{ old('description') }}</textarea>
                </div>
                <label class="nx-st-switch" style="margin-top:14px">
                    <span><strong>Tving udgående IP</strong><small>Udgående trafik får serverens hoved-IP. Nødvendigt for nogle spil på noder med flere IP'er. Slår intern netværk mellem servere fra.</small></span>
                    <input id="pForceOutgoingIp" name="force_outgoing_ip" type="checkbox" value="1" @checked(old('force_outgoing_ip'))>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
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
                    <textarea id="pStartup" name="startup" rows="3" class="nx-st-mono" spellcheck="false" required>{{ old('startup') }}</textarea>
                    <p class="nx-st-hint">Kan ændres pr. server bagefter.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pDockerImages">Docker-images</label>
                    <textarea id="pDockerImages" name="docker_images" rows="4" class="nx-st-mono" spellcheck="false" placeholder="ghcr.io/pterodactyl/yolks:java_21" required>{{ old('docker_images') }}</textarea>
                    <p class="nx-st-hint">Ét pr. linje. Tilføj et visningsnavn med <code>Navn|ghcr.io/org/image</code>.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pConfigFeatures">Funktioner <span class="nx-st-opt">valgfri</span></label>
                    <select name="features[]" id="pConfigFeatures" multiple></select>
                    <p class="nx-st-hint">Fx <code>eula</code> eller <code>java_version</code>. Skriv og tryk Enter.</p>
                </div>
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
            <div class="nx-st-alert nx-st-alert--info" style="margin:0 0 14px"><i class="fa fa-info-circle"></i><p>Alle felter skal udfyldes, medmindre du kopierer indstillinger fra et andet egg. Så kan felterne stå tomme.</p></div>
            <div class="nx-st-grid">
                <div class="nx-st-field">
                    <label for="pConfigFrom">Kopiér indstillinger fra</label>
                    <select name="config_from" id="pConfigFrom"><option value="">Ingen</option></select>
                </div>
                <div class="nx-st-field">
                    <label for="pConfigStop">Stopkommando</label>
                    <input type="text" id="pConfigStop" name="config_stop" class="nx-st-mono" value="{{ old('config_stop') }}" placeholder="stop">
                    <p class="nx-st-hint">Brug <code>^C</code> for <code>SIGINT</code>.</p>
                </div>
                <div class="nx-st-field">
                    <label for="pConfigStartup">Startkonfiguration <span class="nx-st-opt">JSON</span></label>
                    <textarea data-action="handle-tabs" id="pConfigStartup" name="config_startup" rows="6" class="nx-st-mono" spellcheck="false" placeholder='{"done": ")! For help, type "}'>{{ old('config_startup') }}</textarea>
                </div>
                <div class="nx-st-field">
                    <label for="pConfigLogs">Logkonfiguration <span class="nx-st-opt">JSON</span></label>
                    <textarea data-action="handle-tabs" id="pConfigLogs" name="config_logs" rows="6" class="nx-st-mono" spellcheck="false" placeholder="{}">{{ old('config_logs') }}</textarea>
                </div>
                <div class="nx-st-field nx-st-span">
                    <label for="pConfigFiles">Konfigurationsfiler <span class="nx-st-opt">JSON</span></label>
                    <textarea data-action="handle-tabs" id="pConfigFiles" name="config_files" rows="7" class="nx-st-mono" spellcheck="false" placeholder="{}">{{ old('config_files') }}</textarea>
                </div>
            </div>
        </div>
    </section>

    <div class="nx-st-savebar">
        <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Udfyld formularen og opret egget">Udfyld formularen og opret egget.</span></p>
        <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Opret egg</button></div>
    </div>
</form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    {!! Theme::js('vendor/lodash/lodash.js') !!}
    <script>
    $('#pNestId').on('change', function () {
        $('#pConfigFrom').html('<option value="">Ingen</option>').select2({
            width: '100%',
            data: $.map(_.get(Pterodactyl.nests, $(this).val() + '.eggs', []), function (item) {
                return { id: item.id, text: item.name + ' <' + item.author + '>' };
            }),
        });
    });
    $(document).ready(function () {
        $('#pNestId').select2({ width: '100%' }).change();
    });
    $('textarea[data-action="handle-tabs"]').on('keydown', function (event) {
        if (event.keyCode === 9) {
            event.preventDefault();
            this.setRangeText('    ', this.selectionStart, this.selectionEnd, 'end');
        }
    });
    $('#pConfigFeatures').select2({ tags: true, selectOnClose: false, tokenSeparators: [',', ' '], width: '100%' });
    </script>
@endsection
