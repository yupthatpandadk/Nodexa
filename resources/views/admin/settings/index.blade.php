@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'basic'])

@section('title')
    Indstillinger
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $level = (int) old('pterodactyl:auth:2fa_required', config('pterodactyl.auth.2fa_required'));
    $canBrand = auth()->user()->root_admin || auth()->user()->hasPermission('settings.manage');
    $customLogo = app(\Pterodactyl\Services\Nodexa\LogoService::class)->url();
    $customFavicon = app(\Pterodactyl\Services\Nodexa\FaviconService::class)->url();
@endphp
<div class="nx-st">
    @yield('settings::nav')


    <div class="nx-st-cols">
        <form action="{{ route('admin.settings') }}" method="POST" data-nx-dirty class="nx-st-stack">
            @csrf
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-building-o"></i></span>
                    <div><h2>Panel</h2><p>Navnet kunderne ser, og standardsproget.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-grid">
                        <div class="nx-st-field">
                            <label for="nx-app-name">Firmanavn</label>
                            <input id="nx-app-name" type="text" name="app:name" value="{{ old('app:name', config('app.name')) }}" required maxlength="191">
                            <p class="nx-st-hint">Bruges i hele panelet og i mails til kunder.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="nx-locale">Standardsprog</label>
                            <select id="nx-locale" name="app:locale">
                                @foreach($languages as $key => $value)
                                    <option value="{{ $key }}" @selected(old('app:locale', config('app.locale')) === $key)>{{ $value }}</option>
                                @endforeach
                            </select>
                            <p class="nx-st-hint">Sproget i panelet, når brugeren ikke har valgt et.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-shield"></i></span>
                    <div><h2>Totrinsbekræftelse</h2><p>Hvem skal have 2FA slået til for at bruge panelet?</p></div>
                    @if($level > 0)<span class="nx-st-badge nx-st-badge--good"><i class="fa fa-lock"></i> Påkrævet</span>@else<span class="nx-st-badge nx-st-badge--warn"><i class="fa fa-unlock"></i> Valgfri</span>@endif
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-seg nx-st-seg--block nx-st-seg--wrap" role="radiogroup" aria-label="Kræv totrinsbekræftelse">
                        <label><input type="radio" name="pterodactyl:auth:2fa_required" value="0" @checked($level === 0)><span><i class="fa fa-unlock"></i> Ikke påkrævet</span></label>
                        <label><input type="radio" name="pterodactyl:auth:2fa_required" value="1" @checked($level === 1)><span><i class="fa fa-user-secret"></i> Kun admins</span></label>
                        <label><input type="radio" name="pterodactyl:auth:2fa_required" value="2" @checked($level === 2)><span><i class="fa fa-users"></i> Alle brugere</span></label>
                    </div>
                    <p class="nx-st-hint">Konti i den valgte gruppe bliver bedt om at slå 2FA til, før de kan fortsætte. Vi anbefaler mindst <strong>Kun admins</strong>.</p>
                </div>
            </section>

            <div class="nx-st-savebar">
                <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt</span></p>
                <div class="nx-st-actions"><button type="submit" name="_method" value="PATCH" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem ændringer</button></div>
            </div>
        </form>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-picture-o"></i></span>
                    <div><h2>Logo</h2><p>Admin, serverpanel, login og hjemmeside.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-brand">
                        <div class="nx-st-brand-preview">
                            @if($customLogo)<img src="{{ $customLogo }}" alt="Nuværende logo">@else<span class="nodexa-brand-mark">N</span>@endif
                        </div>
                        <div><strong>{{ $customLogo ? 'Eget logo' : 'Standard-logo' }}</strong><p>Favicon ændres ikke af logoet.</p></div>
                    </div>
                    @if($canBrand)
                        <form id="nx-logo-form" method="POST" action="{{ route('admin.settings.logo.update') }}" enctype="multipart/form-data">
                            @csrf
                            <label class="nx-st-drop">
                                <i class="fa fa-cloud-upload"></i>
                                <span><strong data-nx-file>Vælg eller træk et billede hertil</strong><small>PNG, JPG eller WebP · maks. 2 MB · 2048 × 2048 px</small></span>
                                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required aria-label="Upload nyt logo">
                            </label>
                        </form>
                            <div class="nx-st-actions" style="margin-top:12px">
                                <button type="submit" form="nx-logo-form" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-upload"></i> Gem logo</button>
                                @if($customLogo)
                                    <form method="POST" action="{{ route('admin.settings.logo.reset') }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="nx-st-btn nx-st-btn--ghost nx-st-btn--sm"><i class="fa fa-undo"></i> Gendan standard</button>
                                    </form>
                                @endif
                            </div>
                    @endif
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-bookmark-o"></i></span>
                    <div><h2>Favicon</h2><p>Ikonet i browserfanen.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-brand">
                        <div class="nx-st-brand-preview nx-st-brand-preview--sq"><img src="{{ $customFavicon ?: asset('favicons/favicon-32x32.png') }}" alt="Nuværende favicon"></div>
                        <div><strong>{{ $customFavicon ? 'Eget favicon' : 'Standard-favicon' }}</strong><p>Bruges på admin, kontrolpanel og hjemmeside.</p></div>
                    </div>
                    @if($canBrand)
                        <form id="nx-favicon-form" method="POST" action="{{ route('admin.settings.favicon.update') }}" enctype="multipart/form-data">
                            @csrf
                            <label class="nx-st-drop">
                                <i class="fa fa-cloud-upload"></i>
                                <span><strong data-nx-file>Vælg eller træk et billede hertil</strong><small>Kvadratisk PNG 64 × 64 anbefales · maks. 512 KB</small></span>
                                <input type="file" name="favicon" accept="image/png,image/jpeg,image/webp" required aria-label="Upload nyt favicon">
                            </label>
                        </form>
                            <div class="nx-st-actions" style="margin-top:12px">
                                <button type="submit" form="nx-favicon-form" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-upload"></i> Gem favicon</button>
                                @if($customFavicon)
                                    <form method="POST" action="{{ route('admin.settings.favicon.reset') }}">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="nx-st-btn nx-st-btn--ghost nx-st-btn--sm"><i class="fa fa-undo"></i> Gendan standard</button>
                                    </form>
                                @endif
                            </div>
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>
@endsection
