@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Opstart
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv nx-sv nx-skin">
    @include('admin.servers.partials.navigation')

    <form action="{{ route('admin.servers.view.startup', $server->id) }}" method="POST" data-nx-dirty>
        @csrf
        <section class="nx-st-card" style="margin-bottom:18px">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-terminal"></i></span>
                <div><h2>Startkommando</h2><p>Kommandoen Wings kører, når serveren starter.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-field">
                    <label for="pStartup">Startkommando</label>
                    <input id="pStartup" name="startup" type="text" class="nx-st-mono" spellcheck="false" value="{{ old('startup', $server->startup) }}">
                    <p class="nx-st-hint">Tilgængelige variabler: <code>@{{SERVER_MEMORY}}</code>, <code>@{{SERVER_IP}}</code> og <code>@{{SERVER_PORT}}</code>, plus egg-variablerne herunder.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pDefaultStartupCommand">Eggets standardkommando <span class="nx-st-opt">kun visning</span></label>
                    <div style="display:flex;gap:8px">
                        <input id="pDefaultStartupCommand" type="text" class="nx-st-mono" readonly data-nx-ignore style="flex:1;min-width:0;opacity:.75">
                        <button type="button" class="nx-st-btn" id="nx-sv-use-default" title="Brug standardkommandoen"><i class="fa fa-undo"></i> Brug standard</button>
                    </div>
                </div>
            </div>
        </section>

        <div class="nx-st-cols nx-st-cols--even">
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-cube"></i></span>
                        <div><h2>Nest og egg</h2><p>Hvilken type server det er.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-alert nx-st-alert--warn" style="margin:0 0 14px"><i class="fa fa-exclamation-triangle"></i><p><strong>Skifter du egg, stoppes serveren og geninstalleres.</strong> Det kan overskrive filer. Slå installationsscriptet fra herunder, hvis det ikke skal køre.</p></div>
                        <div class="nx-st-field">
                            <label for="pNestId">Nest</label>
                            <select name="nest_id" id="pNestId">
                                @foreach($nests as $nest)
                                    <option value="{{ $nest->id }}" @selected($nest->id === $server->nest_id)>{{ $nest->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pEggId">Egg</label>
                            <select name="egg_id" id="pEggId"></select>
                        </div>
                        <label class="nx-st-switch" style="margin-top:14px">
                            <span><strong>Spring installationsscriptet over</strong><small>Eggets installationsscript køres ikke ved (gen)installation.</small></span>
                            <input id="pSkipScripting" name="skip_scripts" type="checkbox" value="1" @checked($server->skip_scripts)>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-cubes"></i></span>
                        <div><h2>Docker-image</h2><p>Miljøet serveren kører i.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pDockerImage">Image</label>
                            <select id="pDockerImage" name="docker_image"></select>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pDockerImageCustom">Eget image <span class="nx-st-opt">valgfri</span></label>
                            <input id="pDockerImageCustom" type="text" name="custom_docker_image" class="nx-st-mono" spellcheck="false" value="{{ old('custom_docker_image') }}" placeholder="ghcr.io/org/image:tag">
                            <p class="nx-st-hint">Udfyldes feltet, bruges det i stedet for listen.</p>
                        </div>
                    </div>
                </section>
            </div>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-list-ul"></i></span>
                    <div><h2>Variabler</h2><p>Værdier fra det valgte egg.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-sv-vars" id="appendVariablesTo"></div>
                    <div class="nx-st-empty" id="nx-sv-novars" hidden><i class="fa fa-list-ul"></i>Dette egg har ingen variabler.</div>
                </div>
            </section>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem opstart</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    {!! Theme::js('vendor/lodash/lodash.js') !!}
    <script>
    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    $(document).ready(function () {
        $('#pEggId').select2({placeholder: 'Vælg et egg', width: '100%'}).on('change', function () {
            var selectedEgg = _.isNull($(this).val()) ? $(this).find('option').first().val() : $(this).val();
            var parentChain = _.get(Pterodactyl.nests, $("#pNestId").val());
            var objectChain = _.get(parentChain, 'eggs.' + selectedEgg);

            const images = _.get(objectChain, 'docker_images', [])
            $('#pDockerImage').html('');
            const keys = Object.keys(images);
            for (let i = 0; i < keys.length; i++) {
                let opt = document.createElement('option');
                opt.value = images[keys[i]];
                opt.innerText = keys[i] + " (" + images[keys[i]] + ")";
                if (objectChain.id === parseInt(Pterodactyl.server.egg_id) && Pterodactyl.server.image == opt.value) {
                    opt.selected = true
                }
                $('#pDockerImage').append(opt);
            }
            $('#pDockerImage').on('change', function () {
                $('#pDockerImageCustom').val('');
            })

            if (objectChain.id === parseInt(Pterodactyl.server.egg_id)) {
                if ($('#pDockerImage').val() != Pterodactyl.server.image) {
                    $('#pDockerImageCustom').val(Pterodactyl.server.image);
                }
            }

            if (!_.get(objectChain, 'startup', false)) {
                $('#pDefaultStartupCommand').val(_.get(parentChain, 'startup', 'Ingen standardkommando'));
            } else {
                $('#pDefaultStartupCommand').val(_.get(objectChain, 'startup'));
            }

            $('#appendVariablesTo').html('');
            var vars = _.get(objectChain, 'variables', []);
            $('#nx-sv-novars').prop('hidden', _.size(vars) > 0);
            $.each(vars, function (i, item) {
                var setValue = _.get(Pterodactyl.server_variables, item.env_variable, item.default_value);
                var id = 'egg_variable_' + escapeHtml(item.env_variable);
                var req = (item.required === 1 || item.required === true) ? ' <span class="nx-sv-req">Påkrævet</span>' : '';
                var html = '<div class="nx-sv-var">'
                    + '<label for="' + id + '">' + escapeHtml(item.name) + req + '</label>'
                    + '<input name="environment[' + escapeHtml(item.env_variable) + ']" type="text" id="' + id + '" />'
                    + (item.description ? '<p>' + escapeHtml(item.description) + '</p>' : '')
                    + '<div class="nx-sv-var-meta"><span>Variabel: <code>' + escapeHtml(item.env_variable) + '</code></span><span>Regler: <code>' + escapeHtml(item.rules) + '</code></span></div>'
                    + '</div>';
                $('#appendVariablesTo').append(html).find('#' + id).val(setValue);
            });
        });

        $('#pNestId').select2({placeholder: 'Vælg et nest', width: '100%'}).on('change', function () {
            $('#pEggId').html('').select2({
                data: $.map(_.get(Pterodactyl.nests, $(this).val() + '.eggs', []), function (item) {
                    return {
                        id: item.id,
                        text: item.name,
                    };
                }),
            });

            if (_.isObject(_.get(Pterodactyl.nests, $(this).val() + '.eggs.' + Pterodactyl.server.egg_id))) {
                $('#pEggId').val(Pterodactyl.server.egg_id);
            }

            $('#pEggId').change();
        }).change();
    });
    document.getElementById('nx-sv-use-default').addEventListener('click', function () {
        var input = document.getElementById('pStartup');
        input.value = document.getElementById('pDefaultStartupCommand').value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    </script>
@endsection
