{{--
    WHMCS-style Client Area menu: Oversigt, Services, Fakturering, Support and
    Konto, each with a dropdown. $section is the active top-level item.
--}}
@php
    $nwSection = $section ?? 'home';
    $nwPanel = rtrim(config('app.url'), '/') . '/panel';
    $nwHas = fn (string $name) => \Illuminate\Support\Facades\Route::has($name);
    $nwAiAvailable = false;
    try {
        $nwAiAvailable = app(\Pterodactyl\Services\Nodexa\Ai\AiSettings::class)->availableFor(auth()->user());
    } catch (\Throwable) {}
    $nwMenus = [
        'services' => ['server', 'Services', [
            ['server', 'Mine services', route('store.client.services')],
            ['server', 'Gameservere', route('store.client.servers')],
            ['cloud', 'VPS’er', route('store.client.vps')],
            ['key', 'CFX EUP Keys', route('store.client.eup-keys')],
            $nwHas('store.client.domains') ? ['globe', 'Domæner', route('store.client.domains')] : null,
            null,
            ['plus', 'Bestil ny service', route('store.hosting')],
        ]],
        'billing' => ['invoice', 'Fakturering', array_values(array_filter([
            ['invoice', 'Fakturaer', $nwHas('store.client.invoices') ? route('store.client.invoices') : route('store.client.billing') . '#fakturaer'],
            $nwHas('store.client.quotes') ? ['quote', 'Tilbud', route('store.client.quotes')] : false,
            ['calendar', 'Abonnementer', route('store.client.billing') . '#abonnementer'],
            ['list', 'Ordrehistorik', route('store.client.billing') . '#ordrer'],
            null,
            ['wallet', 'Kredit', route('store.client.billing') . '#kredit'],
        ], fn ($item) => $item !== false))],
        'support' => ['support', 'Support', array_values(array_filter([
            $nwAiAvailable ? ['chat', 'Nodexa AI', route('store.client.ai')] : false,
            ['chat', 'Mine tickets', route('store.client.tickets')],
            ['plus', 'Opret ticket', route('store.client.tickets.create')],
            null,
            $nwHas('store.client.announcements') ? ['megaphone', 'Meddelelser', route('store.client.announcements')] : false,
            ['globe', 'Vidensbase', route('knowledgebase.index')],
            ['activity', 'Driftsstatus', route('store.status')],
        ], fn ($item) => $item !== false))],
        'account' => ['profile', 'Konto', array_values(array_filter([
            ['profile', 'Profil og sikkerhed', route('store.client.profile')],
            $nwHas('store.client.contacts') ? ['contacts', 'Kontakter', route('store.client.contacts')] : false,
            $nwHas('store.client.emails') ? ['mail', 'E-mailhistorik', route('store.client.emails')] : false,
            ['hub', 'Nodexa Workspace', route('store.client.platform')],
            ['hub', 'Services Hub', route('store.client.hub')],
            auth()->user()?->hasAdminAccess() ? ['panel', 'Administration', route('admin.platform')] : false,
            auth()->user()?->root_admin ? ['panel', 'Serverpanel', $nwPanel] : false,
        ], fn ($item) => $item !== false))],
    ];
@endphp
<nav class="nw-topnav" aria-label="Kundeområde">
    <button type="button" class="nw-topnav-toggle" aria-expanded="false" aria-controls="nw-topnav-items" hidden>
        @include('store.client.dashboard.icon', ['icon' => 'menu']) Menu
    </button>
    <ul class="nw-topnav-items" id="nw-topnav-items">
        <li>
            <a class="nw-top" href="{{ route('store.client') }}" @if($nwSection === 'home') aria-current="page" @endif>
                @include('store.client.dashboard.icon', ['icon' => 'overview']) Oversigt
            </a>
        </li>
        @foreach($nwMenus as $key => [$icon, $label, $items])
            <li>
                <details class="nw-menu">
                    <summary class="nw-top" @if($nwSection === $key) data-current="true" @endif>
                        @include('store.client.dashboard.icon', ['icon' => $icon]) {{ $label }}
                        <span class="nw-caret">@include('store.client.dashboard.icon', ['icon' => 'chevron'])</span>
                    </summary>
                    <ul class="nw-dropdown">
                        @foreach($items as $item)
                            @if($item === null)
                                <li class="nw-divider" role="separator"></li>
                            @else
                                <li><a href="{{ $item[2] }}">@include('store.client.dashboard.icon', ['icon' => $item[0]]) {{ $item[1] }}</a></li>
                            @endif
                        @endforeach
                        @if($key === 'account')
                            <li class="nw-divider" role="separator"></li>
                            <li>
                                <form method="POST" action="{{ route('auth.logout') }}">
                                    @csrf
                                    <button type="submit">@include('store.client.dashboard.icon', ['icon' => 'logout']) Log ud</button>
                                </form>
                            </li>
                        @endif
                    </ul>
                </details>
            </li>
        @endforeach
    </ul>
    <a class="nw-top-cta" href="{{ route('store.client.tickets.create') }}">
        @include('store.client.dashboard.icon', ['icon' => 'chat']) Opret ticket
    </a>
</nav>
<script>
    (() => {
        const nav = document.currentScript.previousElementSibling;
        const menus = nav.querySelectorAll('details.nw-menu');
        const toggle = nav.querySelector('.nw-topnav-toggle');
        const items = nav.querySelector('.nw-topnav-items');
        menus.forEach((menu) => menu.addEventListener('toggle', () => {
            if (menu.open) menus.forEach((other) => other !== menu && other.removeAttribute('open'));
        }));
        document.addEventListener('click', (event) => {
            if (!nav.contains(event.target)) menus.forEach((menu) => menu.removeAttribute('open'));
        });
        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const open = nav.querySelector('details.nw-menu[open]');
            if (open) { open.removeAttribute('open'); open.querySelector('summary').focus(); }
        });
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            const expanded = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', String(expanded));
            items.classList.toggle('is-open', expanded);
        });
    })();
</script>
