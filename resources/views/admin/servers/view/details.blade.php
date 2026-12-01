@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Detaljer
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv nx-sv nx-skin">
    @include('admin.servers.partials.navigation')

    <form action="{{ route('admin.servers.view.details', $server->id) }}" method="POST" data-nx-dirty>
        @csrf
        @method('PATCH')
        <div class="nx-st-cols nx-st-cols--even">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-tag"></i></span>
                    <div><h2>Grundoplysninger</h2><p>Navn og beskrivelse, som ejeren også ser.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="sd-name">Servernavn</label>
                        <input id="sd-name" type="text" name="name" maxlength="191" autocomplete="off" value="{{ old('name', $server->name) }}">
                        <p class="nx-st-hint">Bogstaver, tal, mellemrum og <code>_-</code>.</p>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="sd-desc">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                        <textarea id="sd-desc" name="description" rows="4" style="min-height:110px">{{ old('description', $server->description) }}</textarea>
                    </div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-user"></i></span>
                        <div><h2>Ejer</h2><p>Hvem serveren tilhører.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="pUserId">Ejer</label>
                            <select name="owner_id" id="pUserId">
                                <option value="{{ $server->owner_id }}" selected>{{ $server->user->email }}</option>
                            </select>
                            <p class="nx-st-hint">Søg efter en e-mail. Skifter du ejer, laves en ny sikkerhedsnøgle til serveren automatisk.</p>
                        </div>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-link"></i></span>
                        <div><h2>Eksternt id</h2><p>Bruges af integrationer, fx en butik.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="sd-ext">Eksternt id <span class="nx-st-opt">valgfri</span></label>
                            <input id="sd-ext" type="text" name="external_id" autocomplete="off" spellcheck="false" value="{{ old('external_id', $server->external_id) }}">
                            <p class="nx-st-hint">Skal være unikt. Lad feltet stå tomt, hvis serveren ikke har et.</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem detaljer</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    $('#pUserId').select2({
        ajax: {
            url: '/admin/users/accounts.json',
            dataType: 'json',
            delay: 250,
            data: function (params) {
                return {
                    filter: { email: params.term },
                    page: params.page,
                };
            },
            processResults: function (data, params) {
                return { results: data };
            },
            cache: true,
        },
        escapeMarkup: function (markup) { return markup; },
        minimumInputLength: 2,
        templateResult: function (data) {
            if (data.loading) return escapeHtml(data.text);

            return '<div class="user-block"> \
                <img class="img-circle img-bordered-xs" src="https://www.gravatar.com/avatar/' + escapeHtml(data.md5) + '?s=120" alt="User Image"> \
                <span class="username"> \
                    <a href="#">' + escapeHtml(data.name_first) + ' ' + escapeHtml(data.name_last) +'</a> \
                </span> \
                <span class="description"><strong>' + escapeHtml(data.email) + '</strong> - ' + escapeHtml(data.username) + '</span> \
            </div>';
        },
        templateSelection: function (data) {
            if (typeof data.name_first === 'undefined') {
                data = {
                    md5: '{{ md5(strtolower($server->user->email)) }}',
                    name_first: '{{ $server->user->name_first }}',
                    name_last: '{{ $server->user->name_last }}',
                    email: '{{ $server->user->email }}',
                    id: {{ $server->owner_id }}
                };
            }

            return '<div> \
                <span> \
                    <img class="img-rounded img-bordered-xs" src="https://www.gravatar.com/avatar/' + escapeHtml(data.md5) + '?s=120" style="height:28px;margin-top:-4px;" alt="User Image"> \
                </span> \
                <span style="padding-left:5px;"> \
                    ' + escapeHtml(data.name_first) + ' ' + escapeHtml(data.name_last) + ' (<strong>' + escapeHtml(data.email) + '</strong>) \
                </span> \
            </div>';
        }
    });
    </script>
@endsection
