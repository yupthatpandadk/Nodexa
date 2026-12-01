@extends('layouts.admin')

@section('title')
    {{ $egg->name }}: Variabler
@endsection

@section('content-header')
@endsection

@section('content')
<style>
.nx-ev-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.nx-ev-env { display: inline-flex; align-items: center; gap: 6px; padding: 3px 8px; border-radius: 7px; background: var(--st-accent-soft); color: var(--st-accent); font: 600 11.5px ui-monospace, SFMono-Regular, Menlo, monospace; }
.nx-ev-perms { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
@media (max-width: 1000px) { .nx-ev-grid, .nx-ev-perms { grid-template-columns: 1fr; } }
</style>
<div class="nx-st nx-db nx-mg nx-skin nx-egg">
    @include('partials.admin.egg-header', ['eggTab' => 'variables'])

    <div class="nx-st-toolbar" style="margin-bottom:16px">
        <p class="nx-st-hint" style="margin:0">{{ $egg->variables->count() }} {{ $egg->variables->count() === 1 ? 'variabel' : 'variabler' }}. Bruges i startkommandoen som <code>@{{VARIABEL}}</code>.</p>
        <button type="button" class="nx-st-btn nx-st-btn--primary" data-dlg-open="newVariableModal"><i class="fa fa-plus"></i> Ny variabel</button>
    </div>

    @if($egg->variables->isEmpty())
        <div class="nx-st-empty"><i class="fa fa-code"></i>Egget har ingen variabler endnu.</div>
    @endif

    <div class="nx-ev-grid">
        @foreach($egg->variables as $variable)
            <form action="{{ route('admin.nests.egg.variables.edit', ['egg' => $egg->id, 'variable' => $variable->id]) }}" method="POST" class="nx-st-card" data-nx-dirty>
                @csrf
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-code"></i></span>
                    <div style="min-width:0"><h2>{{ $variable->name }}</h2><p><span class="nx-ev-env">{{ $variable->env_variable }}</span></p></div>
                    @if(str_contains((string) $variable->rules, 'required'))<span class="nx-st-badge">Påkrævet</span>@endif
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="ev-n-{{ $variable->id }}">Navn</label>
                        <input id="ev-n-{{ $variable->id }}" type="text" name="name" value="{{ $variable->name }}" required>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="ev-d-{{ $variable->id }}">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                        <textarea id="ev-d-{{ $variable->id }}" name="description" rows="2">{{ $variable->description }}</textarea>
                    </div>
                    <div class="nx-st-grid" style="margin-top:14px">
                        <div class="nx-st-field">
                            <label for="ev-e-{{ $variable->id }}">Miljøvariabel</label>
                            <input id="ev-e-{{ $variable->id }}" type="text" name="env_variable" class="nx-st-mono" spellcheck="false" value="{{ $variable->env_variable }}" required>
                        </div>
                        <div class="nx-st-field">
                            <label for="ev-v-{{ $variable->id }}">Standardværdi</label>
                            <input id="ev-v-{{ $variable->id }}" type="text" name="default_value" class="nx-st-mono" spellcheck="false" value="{{ $variable->default_value }}">
                        </div>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="ev-r-{{ $variable->id }}">Valideringsregler</label>
                        <input id="ev-r-{{ $variable->id }}" type="text" name="rules" class="nx-st-mono" spellcheck="false" value="{{ $variable->rules }}">
                        <p class="nx-st-hint">Laravel-regler, fx <code>required|string|max:20</code>. <a href="https://laravel.com/docs/11.x/validation#available-validation-rules" target="_blank" rel="noopener">Se alle regler</a>.</p>
                    </div>
                    <div class="nx-ev-perms" style="margin-top:14px">
                        <label class="nx-st-switch">
                            <span><strong>Kunden kan se</strong></span>
                            <input type="checkbox" name="options[]" value="user_viewable" @checked($variable->user_viewable)>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                        <label class="nx-st-switch">
                            <span><strong>Kunden kan ændre</strong></span>
                            <input type="checkbox" name="options[]" value="user_editable" @checked($variable->user_editable)>
                            <span class="nx-st-toggle" aria-hidden="true"></span>
                        </label>
                    </div>
                </div>
                <div class="nx-st-card-foot">
                    <button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger" name="_method" value="DELETE" type="submit" onclick="return confirm(@js('Slet variablen ' . $variable->name . '? Servere mister værdien.'));"><i class="fa fa-trash-o"></i> Slet</button>
                    <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary" name="_method" value="PATCH" type="submit"><i class="fa fa-check"></i> Gem</button>
                </div>
            </form>
        @endforeach
    </div>
</div>

<dialog class="nx-st nx-db-dialog" id="newVariableModal" aria-labelledby="nx-ev-new-t">
    <form action="{{ route('admin.nests.egg.variables', $egg->id) }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-plus"></i></span>
            <div><h2 id="nx-ev-new-t">Ny variabel</h2><p>Bruges i startkommandoen som <code>@{{MILJOVARIABEL}}</code>.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <div class="nx-st-field">
                <label for="ev-new-n">Navn</label>
                <input id="ev-new-n" type="text" name="name" value="{{ old('name') }}" placeholder="Fx Serverversion" required>
            </div>
            <div class="nx-st-field" style="margin-top:14px">
                <label for="ev-new-d">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                <textarea id="ev-new-d" name="description" rows="2">{{ old('description') }}</textarea>
            </div>
            <div class="nx-st-grid" style="margin-top:14px">
                <div class="nx-st-field">
                    <label for="ev-new-e">Miljøvariabel</label>
                    <input id="ev-new-e" type="text" name="env_variable" class="nx-st-mono" spellcheck="false" value="{{ old('env_variable') }}" placeholder="SERVER_VERSION" required>
                </div>
                <div class="nx-st-field">
                    <label for="ev-new-v">Standardværdi</label>
                    <input id="ev-new-v" type="text" name="default_value" class="nx-st-mono" spellcheck="false" value="{{ old('default_value') }}">
                </div>
            </div>
            <div class="nx-st-field" style="margin-top:14px">
                <label for="ev-new-r">Valideringsregler</label>
                <input id="ev-new-r" type="text" name="rules" class="nx-st-mono" spellcheck="false" value="{{ old('rules', 'required|string|max:20') }}" required>
            </div>
            <div class="nx-ev-perms" style="margin-top:14px">
                <label class="nx-st-switch"><span><strong>Kunden kan se</strong></span><input type="checkbox" name="options[]" value="user_viewable" @checked(in_array('user_viewable', old('options', []), true))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                <label class="nx-st-switch"><span><strong>Kunden kan ændre</strong></span><input type="checkbox" name="options[]" value="user_editable" @checked(in_array('user_editable', old('options', []), true))><span class="nx-st-toggle" aria-hidden="true"></span></label>
            </div>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annullér</button>
            <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Opret variabel</button>
        </div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    (function () {
        var dlg = document.getElementById('newVariableModal');
        document.querySelectorAll('[data-dlg-open]').forEach(function (b) { b.addEventListener('click', function () { dlg.showModal ? dlg.showModal() : dlg.setAttribute('open', ''); }); });
        dlg.querySelectorAll('[data-dlg-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close ? dlg.close() : dlg.removeAttribute('open'); }); });
        @if($errors->any() && old('env_variable') !== null && ! request()->route('variable'))
            dlg.showModal && dlg.showModal();
        @endif
    })();
    </script>
@endsection
