@extends('layouts.admin')

@section('title')
    Ny bruger
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<div class="nx-st nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.users') }}">Users</a><i class="fa fa-angle-right"></i><span>Ny</span></div>
            <h1>Ny bruger</h1>
            <p>Opret en konto. Brugeren får en mail og vælger selv adgangskode, medmindre du sætter en.</p>
        </div>
        <a href="{{ route('admin.users') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle brugere</a>
    </div>

    <form method="post" data-nx-dirty>
        @csrf
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-id-card-o"></i></span>
                    <div><h2>Identitet</h2><p>Navn, login og sprog.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-grid">
                        <div class="nx-st-field">
                            <label for="nu-first">Fornavn</label>
                            <input id="nu-first" type="text" name="name_first" value="{{ old('name_first') }}" required autocomplete="off">
                        </div>
                        <div class="nx-st-field">
                            <label for="nu-last">Efternavn</label>
                            <input id="nu-last" type="text" name="name_last" value="{{ old('name_last') }}" required autocomplete="off">
                        </div>
                        <div class="nx-st-field nx-st-span">
                            <label for="nu-email">E-mail</label>
                            <div class="nx-st-input-icon"><i class="fa fa-envelope-o"></i><input id="nu-email" type="email" name="email" value="{{ old('email') }}" required autocomplete="off"></div>
                        </div>
                        <div class="nx-st-field">
                            <label for="nu-username">Brugernavn</label>
                            <div class="nx-st-input-icon"><i class="fa fa-at"></i><input id="nu-username" type="text" name="username" value="{{ old('username') }}" required autocomplete="off" spellcheck="false"></div>
                            <p class="nx-st-hint">Udfyldes ud fra e-mailen, hvis du lader feltet være.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="nu-lang">Sprog</label>
                            <select id="nu-lang" name="language">
                                @foreach($languages as $key => $value)
                                    <option value="{{ $key }}" @selected(old('language', config('app.locale')) === $key)>{{ $value }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-star"></i></span>
                        <div><h2>Adgang</h2><p>Fuld admin eller almindelig kunde.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-seg nx-st-seg--block" role="radiogroup" aria-label="Administrator">
                            <label><input type="radio" name="root_admin" value="0" @checked(old('root_admin', '0') == '0') @disabled(!auth()->user()->root_admin)><span><i class="fa fa-user"></i> Kunde</span></label>
                            <label><input type="radio" name="root_admin" value="1" @checked(old('root_admin') == '1') @disabled(!auth()->user()->root_admin)><span><i class="fa fa-star"></i> Root Admin</span></label>
                        </div>
                        <p class="nx-st-hint">Root Admin har fuld adgang til alt. Brug hellere en rolle til medarbejdere: tildel den på brugerens side efter oprettelse.</p>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-key"></i></span>
                        <div><h2>Adgangskode</h2><p>Valgfri.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="nu-pass">Adgangskode <span class="nx-st-opt">valgfri</span></label>
                            <div class="nx-st-secret">
                                <input id="nu-pass" type="password" name="password" autocomplete="new-password" minlength="8">
                                <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="nu-pass" aria-label="Vis eller skjul adgangskoden" aria-pressed="false"><i class="fa fa-eye"></i></button>
                                <button type="button" class="nx-st-btn nx-st-btn--icon" id="nu-gen" aria-label="Generér adgangskode" title="Generér"><i class="fa fa-magic"></i></button>
                            </div>
                            <p class="nx-st-hint">Lad den være tom, så vælger brugeren selv adgangskode via mailen. Sætter du en, skal du selv give den videre.</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Klar til at oprette">Udfyld felterne for at oprette brugeren.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-user-plus"></i> Opret bruger</button></div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=2" defer></script>
    <script>
    (function () {
        var email = document.getElementById('nu-email'), user = document.getElementById('nu-username'), touched = !!user.value;
        user.addEventListener('input', function () { touched = true; });
        email.addEventListener('input', function () {
            if (!touched) user.value = (email.value.split('@')[0] || '').toLowerCase().replace(/[^a-z0-9_.-]/g, '').slice(0, 30);
        });
        document.getElementById('nu-gen').addEventListener('click', function () {
            var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%', out = '', bytes = new Uint32Array(16);
            crypto.getRandomValues(bytes);
            bytes.forEach(function (b) { out += chars[b % chars.length]; });
            var pass = document.getElementById('nu-pass');
            pass.value = out; pass.type = 'text';
            pass.dispatchEvent(new Event('input', { bubbles: true }));
            pass.select();
        });
    })();
    </script>
@endsection
