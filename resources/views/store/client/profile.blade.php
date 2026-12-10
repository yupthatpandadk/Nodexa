@extends('store.layout')

@section('title', 'Profil og sikkerhed · Client Area')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-dashboard.css') }}?v=4b">
@endpush

@section('content')
@php
    $panelUrl = rtrim(config('app.url'), '/');
    $accountUrl = $panelUrl . '/account';
    $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMM YYYY');
    $dateTime = fn ($value) => \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMM YYYY [kl.] HH:mm');
    $ago = fn ($value) => \Illuminate\Support\Carbon::parse($value)->locale('da')->diffForHumans();

    $displayName = trim((string) $user->name) !== '' ? $user->name : $user->username;
    $initial = mb_strtoupper(mb_substr($user->name_first ?: $user->username, 0, 1));
    $avatar = 'https://www.gravatar.com/avatar/' . md5(strtolower(trim($user->email))) . '?s=192&d=404';
    $languages = ['da' => 'Dansk', 'en' => 'English', 'de' => 'Deutsch', 'sv' => 'Svenska', 'nb' => 'Norsk', 'no' => 'Norsk'];
    $language = $languages[$user->language] ?? strtoupper((string) $user->language);
    $hasTwoFactor = (bool) $user->use_totp;
    $hasDiscord = !empty($discordLink);

    $checks = [
        [
            'icon' => 'shield-check',
            'title' => 'Tofaktorgodkendelse',
            'text' => $hasTwoFactor ? 'Login kræver en kode fra din authenticator-app.' : 'Tilføj en ekstra kode ved login, så en lækket adgangskode ikke er nok.',
            'ok' => $hasTwoFactor,
            'badge' => $hasTwoFactor ? 'Aktiveret' : 'Ikke aktiveret',
            'action' => $hasTwoFactor ? 'Administrér' : 'Aktivér 2FA',
            'url' => $accountUrl,
        ],
        [
            'icon' => 'lock',
            'title' => 'Adgangskode',
            'text' => 'Brug en lang, unik adgangskode, som du ikke bruger andre steder.',
            'ok' => null,
            'badge' => null,
            'action' => 'Skift adgangskode',
            'url' => $accountUrl,
        ],
        [
            'icon' => 'chat',
            'title' => 'Discord',
            'text' => $hasDiscord ? 'Forbundet som ' . ($discordLink->username ?: 'din Discord-konto') . '. Du får beskeder om dine services.' : 'Forbind Discord for at få driftsbeskeder og fakturapåmindelser som DM.',
            'ok' => $hasDiscord,
            'badge' => $hasDiscord ? 'Forbundet' : 'Ikke forbundet',
            'action' => $hasDiscord ? 'Indstillinger' : 'Forbind Discord',
            'url' => route('store.client.hub') . '#discord',
        ],
    ];

    $details = [
        ['profile', 'Fulde navn', $displayName],
        ['profile', 'Brugernavn', $user->username],
        ['mail', 'E-mail', $user->email],
        ['globe', 'Sprog', $language],
        ['key', 'Kundenummer', '#' . str_pad((string) $user->id, 5, '0', STR_PAD_LEFT)],
        ['calendar', 'Kunde siden', $user->created_at ? $date($user->created_at) : '—'],
    ];

    $tools = [
        ['code', 'API-nøgler', $apiKeyCount === 1 ? '1 aktiv nøgle' : $apiKeyCount . ' aktive nøgler', $accountUrl . '/api'],
        ['key', 'SSH-nøgler', $sshKeyCount === 1 ? '1 nøgle tilføjet' : $sshKeyCount . ' nøgler tilføjet', $accountUrl . '/ssh'],
        ['activity', 'Aktivitetslog', 'Alle logins og ændringer', $accountUrl . '/activity'],
    ];
@endphp
<div class="container nd-dashboard nd-profile">
    <a class="nd-skip" href="#client-main">Gå til din profil</a>
    <div class="nd-shell">
        @include('store.client.dashboard.sidebar', ['active' => 'store.client.profile'])
        <main id="client-main" class="nd-main" tabindex="-1">
            <div class="nd-sv-head">
                <div>
                    <h1 class="nd-sv-title">Profil og sikkerhed</h1>
                    <p>Dine kontooplysninger, login-sikkerhed og seneste aktivitet.</p>
                </div>
                <a class="nd-button" href="{{ $accountUrl }}">
                    @include('store.client.dashboard.icon', ['icon' => 'external']) Rediger konto
                </a>
            </div>

            @if(session('success'))
                <p class="nd-feedback" role="status">{{ session('success') }}</p>
            @endif
            @if(session('error'))
                <p class="nd-feedback" role="alert">{{ session('error') }}</p>
            @endif

            {{-- Identity --}}
            <section class="nd-pf-hero" aria-label="Din profil">
                <div class="nd-pf-avatar" aria-hidden="true">
                    <span>{{ $initial }}</span>
                    <img src="{{ $avatar }}" alt="" width="96" height="96" loading="lazy" onerror="this.remove()">
                </div>
                <div class="nd-pf-identity">
                    <h2>{{ $displayName }}</h2>
                    <p>{{ '@' . $user->username }} <span aria-hidden="true">·</span> {{ $user->email }}</p>
                    <ul class="nd-pf-chips">
                        <li>@include('store.client.dashboard.icon', ['icon' => 'calendar']) Kunde siden {{ $user->created_at ? $date($user->created_at) : '—' }}</li>
                        <li>@include('store.client.dashboard.icon', ['icon' => 'globe']) {{ $language }}</li>
                        @if($user->root_admin)
                            <li>@include('store.client.dashboard.icon', ['icon' => 'shield']) Administrator</li>
                        @endif
                    </ul>
                </div>
                <div @class(['nd-pf-status', 'is-good' => $hasTwoFactor, 'is-warn' => !$hasTwoFactor])>
                    <span class="nd-pf-status-icon">@include('store.client.dashboard.icon', ['icon' => $hasTwoFactor ? 'shield-check' : 'alert'])</span>
                    <span>
                        <strong>{{ $hasTwoFactor ? 'Godt beskyttet' : 'Kan forbedres' }}</strong>
                        <small>{{ $hasTwoFactor ? '2FA er slået til på din konto' : 'Slå 2FA til for at sikre din konto' }}</small>
                    </span>
                </div>
            </section>


            <div class="nd-pf-grid">
                {{-- Account details --}}
                <section class="nd-panel" aria-labelledby="pf-details-title">
                    <div class="nd-panel-heading">
                        <h2 id="pf-details-title">Kontooplysninger</h2>
                        <a href="{{ $accountUrl }}">Rediger</a>
                    </div>
                    <dl class="nd-pf-details">
                        @foreach($details as [$icon, $label, $value])
                            <div>
                                <dt>@include('store.client.dashboard.icon', ['icon' => $icon]) {{ $label }}</dt>
                                <dd>{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                {{-- Security checklist --}}
                <section class="nd-panel" aria-labelledby="pf-security-title">
                    <div class="nd-panel-heading">
                        <h2 id="pf-security-title">Login og sikkerhed</h2>
                    </div>
                    <ul class="nd-rows nd-pf-checks">
                        @foreach($checks as $check)
                            <li class="nd-pf-check">
                                <span @class(['nd-row-icon', 'is-good' => $check['ok'] === true, 'is-warn' => $check['ok'] === false])>@include('store.client.dashboard.icon', ['icon' => $check['icon']])</span>
                                <span class="nd-row-copy">
                                    <strong>
                                        {{ $check['title'] }}
                                        @if($check['badge'])
                                            <span @class(['nd-badge', 'nd-badge-good' => $check['ok'], 'nd-badge-warn' => !$check['ok']])>{{ $check['badge'] }}</span>
                                        @endif
                                    </strong>
                                    <small>{{ $check['text'] }}</small>
                                </span>
                                <a @class(['nd-ghost', 'is-primary' => $check['ok'] === false]) href="{{ $check['url'] }}">{{ $check['action'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>

            {{-- Developer tools --}}
            <nav class="nd-pf-tools" aria-label="Kontoværktøjer">
                @foreach($tools as [$icon, $label, $meta, $url])
                    <a href="{{ $url }}">
                        <span class="nd-row-icon">@include('store.client.dashboard.icon', ['icon' => $icon])</span>
                        <span class="nd-row-copy"><strong>{{ $label }}</strong><small>{{ $meta }}</small></span>
                        @include('store.client.dashboard.icon', ['icon' => 'arrow'])
                    </a>
                @endforeach
            </nav>

            {{-- Activity --}}
            <section class="nd-panel nd-pf-activity" aria-labelledby="pf-activity-title">
                <div class="nd-panel-heading">
                    <h2 id="pf-activity-title">Seneste kontoaktivitet</h2>
                    <a href="{{ route('store.client.hub') }}">Se alle hændelser</a>
                </div>
                @if($recentActivity->isNotEmpty())
                    <ol class="nd-pf-timeline">
                        @foreach($recentActivity as $entry)
                            <li>
                                <span class="nd-pf-dot" aria-hidden="true"></span>
                                <span class="nd-row-copy">
                                    <strong>{{ $entry->action }}</strong>
                                    <small>{{ $entry->area }}</small>
                                </span>
                                <time datetime="{{ \Illuminate\Support\Carbon::parse($entry->created_at)->toIso8601String() }}" title="{{ $dateTime($entry->created_at) }}">{{ $ago($entry->created_at) }}</time>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="nd-empty">Ingen registrerede kontohændelser endnu.</p>
                @endif
            </section>
        </main>
    </div>
</div>
@endsection
