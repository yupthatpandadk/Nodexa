@extends('layouts.admin')

@section('title')
    {{ $egg->name }}: Installationsscript
@endsection

@section('content-header')
@endsection

@section('content')
<style>
.nx-es-editor { border: 1px solid var(--st-line); border-radius: 14px; overflow: hidden; }
.nx-es-editor #editor_install { height: 460px; font-size: 13px; filter: invert(.92) hue-rotate(180deg); }
.nx-es-rely { display: flex; flex-wrap: wrap; gap: 6px; }
.nx-es-rely a { padding: 4px 10px; border: 1px solid var(--st-line); border-radius: 99px; background: var(--st-field); color: var(--st-text); font-size: 12.5px; text-decoration: none; }
.nx-es-rely a:hover { border-color: var(--st-accent); }
</style>
<div class="nx-st nx-mg nx-skin nx-egg">
    @include('partials.admin.egg-header', ['eggTab' => 'scripts'])

    <form action="{{ route('admin.nests.egg.scripts', $egg->id) }}" method="POST" data-nx-dirty>
        @csrf
        <textarea name="script_install" hidden></textarea>

        @if(! is_null($egg->copyFrom))
            <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-clone"></i><p>Egget bruger scriptet fra <a href="{{ route('admin.nests.egg.view', $egg->copyFrom->id) }}">{{ $egg->copyFrom->name }}</a>. Ændringer herunder bruges først, når du vælger "Ingen" under <strong>Kopiér script fra</strong>.</p></div>
        @endif

        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-terminal"></i></span>
                    <div><h2>Installationsscript</h2><p>Køres i en container, når en server installeres eller geninstalleres.</p></div>
                    <span class="nx-st-badge nx-st-mono">bash</span>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-es-editor"><div id="editor_install">{{ $egg->script_install }}</div></div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-cubes"></i></span>
                        <div><h2>Container</h2><p>Hvor scriptet køres.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="es-container">Script-container</label>
                            <input id="es-container" type="text" name="script_container" class="nx-st-mono" spellcheck="false" value="{{ old('script_container', $egg->script_container) }}">
                            <p class="nx-st-hint">Docker-image, fx <code>ghcr.io/pterodactyl/installers:debian</code>.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="es-entry">Entrypoint</label>
                            <input id="es-entry" type="text" name="script_entry" class="nx-st-mono" spellcheck="false" value="{{ old('script_entry', $egg->script_entry) }}">
                            <p class="nx-st-hint">Kommandoen, der kører scriptet, fx <code>bash</code>.</p>
                        </div>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-clone"></i></span>
                        <div><h2>Genbrug</h2><p>Del script mellem eggs.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pCopyScriptFrom">Kopiér script fra</label>
                            <select id="pCopyScriptFrom" name="copy_script_from">
                                <option value="">Ingen</option>
                                @foreach($copyFromOptions as $opt)
                                    <option value="{{ $opt->id }}" @selected($egg->copy_script_from === $opt->id)>{{ $opt->name }}</option>
                                @endforeach
                            </select>
                            <p class="nx-st-hint">Vælger du et egg, ignoreres scriptet til venstre.</p>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <span class="nx-st-label">Bruges af</span>
                            @if(count($relyOnScript) > 0)
                                <div class="nx-es-rely">
                                    @foreach($relyOnScript as $rely)
                                        <a href="{{ route('admin.nests.egg.view', $rely->id) }}"><i class="fa fa-cube"></i> {{ $rely->name }}</a>
                                    @endforeach
                                </div>
                            @else
                                <p class="nx-st-hint" style="margin:0">Ingen andre eggs bruger dette script.</p>
                            @endif
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button type="submit" name="_method" value="PATCH" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem script</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    {!! Theme::js('vendor/ace/ace.js') !!}
    {!! Theme::js('vendor/ace/ext-modelist.js') !!}
    <script>
    $(document).ready(function () {
        $('#pCopyScriptFrom').select2({ width: '100%' });

        const InstallEditor = ace.edit('editor_install');
        InstallEditor.setTheme('ace/theme/chrome');
        InstallEditor.getSession().setMode('ace/mode/sh');
        InstallEditor.getSession().setUseWrapMode(true);
        InstallEditor.setShowPrintMargin(false);

        const form = document.querySelector('form[data-nx-dirty]');
        InstallEditor.on('change', function () {
            form.querySelector('textarea[name="script_install"]').dispatchEvent(new Event('input', { bubbles: true }));
        });
        $(form).on('submit', function () {
            $('textarea[name="script_install"]').val(InstallEditor.getValue());
        });
    });
    </script>
@endsection
