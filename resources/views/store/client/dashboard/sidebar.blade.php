{{--
    Shared Client Area navigation (V3). Used by the dashboard and the server
    list so both pages keep the same menu. $active is the current route name;
    $walletBalance is an optional, already formatted balance string.
--}}
@php
    $ndActive = $active ?? 'store.client';
    $ndWalletBalance = $walletBalance ?? null;
    $ndNavigation = [
        'Services' => [
            ['server', 'Mine servere', 'store.client.servers', route('store.client.servers')],
            ['cloud', 'Mine VPS’er', 'store.client.vps', route('store.client.vps')],
            ['key', 'CFX EUP Keys', 'store.client.eup-keys', route('store.client.eup-keys')],
        ],
        'Konto' => [
            ['invoice', 'Fakturaer og ordrer', 'store.client.billing', route('store.client.billing')],
            ['wallet', 'Wallet og betalinger', 'store.client.wallet', route('store.client.wallet')],
            ['support', 'Support', 'store.client.tickets', route('store.client.tickets')],
            ['profile', 'Profil og sikkerhed', 'store.client.profile', route('store.client.profile')],
        ],
        'Værktøjer' => [
            ['hub', 'Services Hub', 'store.client.hub', route('store.client.hub')],
            ['panel', 'Serverpanel', null, rtrim(config('app.url'), '/') . '/panel'],
        ],
    ];
@endphp
<button type="button" class="nd-menu-toggle" id="client-menu-toggle" aria-controls="client-nav" aria-expanded="false" hidden>
    @include('store.client.dashboard.icon', ['icon' => 'menu']) Kundemenu
</button>
<aside class="nd-sidebar" id="client-nav">
    <nav aria-label="Kundemenu">
        <a class="nd-nav-link" href="{{ route('store.client') }}" @if($ndActive === 'store.client') aria-current="page" @endif>
            @include('store.client.dashboard.icon', ['icon' => 'overview']) Oversigt
        </a>
        @foreach($ndNavigation as $group => $links)
            <h2>{{ $group }}</h2>
            @foreach($links as [$icon, $label, $routeName, $url])
                <a class="nd-nav-link" href="{{ $url }}" @if($routeName && $ndActive === $routeName) aria-current="page" @endif>
                    @include('store.client.dashboard.icon', ['icon' => $icon])
                    <span class="nd-nav-label">
                        {{ $label }}
                        @if($icon === 'wallet' && $ndWalletBalance)
                            <small class="nd-nav-balance">Saldo · {{ $ndWalletBalance }}</small>
                        @endif
                    </span>
                </a>
            @endforeach
        @endforeach
    </nav>
    <form class="nd-signout" method="POST" action="{{ route('auth.logout') }}">
        @csrf
        <button class="nd-nav-link" type="submit">
            @include('store.client.dashboard.icon', ['icon' => 'logout']) Log ud
        </button>
    </form>
</aside>
<script>
    (() => {
        const nav = document.getElementById('client-nav');
        const menu = document.getElementById('client-menu-toggle');
        if (!nav || !menu) return;
        menu.hidden = false;
        nav.dataset.collapsible = 'true';
        menu.addEventListener('click', () => {
            const open = menu.getAttribute('aria-expanded') !== 'true';
            menu.setAttribute('aria-expanded', String(open));
            nav.classList.toggle('is-open', open);
        });
        nav.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && menu.getClientRects().length && nav.classList.contains('is-open')) {
                menu.click();
                menu.focus();
            }
        });
    })();
</script>
