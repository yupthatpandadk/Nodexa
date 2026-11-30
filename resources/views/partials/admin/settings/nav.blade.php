@include('partials/admin.settings.notice')

@section('settings::nav')
    @php
        $nxTabs = [
            'basic' => ['route' => 'admin.settings', 'icon' => 'sliders', 'label' => 'Generelt', 'sub' => 'Navn, sprog og branding', 'title' => 'Generelt', 'lead' => 'Firmanavn, sikkerhed, sprog, logo og favicon.'],
            'mail' => ['route' => 'admin.settings.mail', 'icon' => 'envelope', 'label' => 'Mail', 'sub' => 'Afsendelse og SMTP', 'title' => 'Mail', 'lead' => 'Send mails til kunder, gensend leveringsmails og opsæt SMTP.'],
            'advanced' => ['route' => 'admin.settings.advanced', 'icon' => 'cogs', 'label' => 'Avanceret', 'sub' => 'reCAPTCHA og porte', 'title' => 'Avanceret', 'lead' => 'reCAPTCHA, forbindelser til nodes og automatiske porte.'],
            'themes' => ['route' => 'admin.settings.themes', 'icon' => 'paint-brush', 'label' => 'Temaer', 'sub' => 'Layout og farver', 'title' => 'Temaer', 'lead' => 'Vælg forsidens layout og farvetemaet for hele siden.'],
            'navigation' => ['route' => 'admin.settings.navigation', 'icon' => 'bars', 'label' => 'Navigation', 'sub' => 'Menuen på forsiden', 'title' => 'Navigation', 'lead' => 'Redigér menuen øverst på hjemmesiden.'],
        ];
        $nxCurrent = $nxTabs[$activeTab] ?? $nxTabs['basic'];
        $nxOwner = (bool) Auth::user()->root_admin;
    @endphp
    <link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent1">
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb">
                <a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i>
                @if($nxOwner)<a href="{{ route('admin.settings') }}">Indstillinger</a>@else<span>Indstillinger</span>@endif
                <i class="fa fa-angle-right"></i><span>{{ $nxCurrent['label'] }}</span>
            </div>
            <h1>{{ $nxCurrent['title'] }}</h1>
            <p>{{ $nxCurrent['lead'] }}</p>
        </div>
        @if($activeTab === 'themes' && isset($presets, $themeState))
            <span class="nx-st-badge nx-st-badge--accent"><i class="fa fa-circle"></i> Aktivt: {{ $presets[$themeState['active']]['name'] }}</span>
        @endif
    </div>
    @if($nxOwner)
        <nav class="nx-st-tabs" aria-label="Indstillinger">
            @foreach($nxTabs as $key => $tab)
                <a href="{{ route($tab['route']) }}" @class(['nx-st-tab', 'is-active' => $key === $activeTab]) @if($key === $activeTab) aria-current="page" @endif>
                    <span class="nx-st-tab-icon"><i class="fa fa-{{ $tab['icon'] }}"></i></span>
                    <span><strong>{{ $tab['label'] }}</strong><small>{{ $tab['sub'] }}</small></span>
                </a>
            @endforeach
        </nav>
    @endif
    @yield('settings::notice')
    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good" role="status"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif
@endsection
