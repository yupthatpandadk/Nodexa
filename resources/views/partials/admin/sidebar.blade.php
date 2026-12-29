@php
    $u = Auth::user();
    $route = (string) Route::currentRouteName();
    $can = fn (string $p) => $u->hasPermission($p);
    $count = function (callable $query) {
        try { return (int) $query(); } catch (\Throwable) { return 0; }
    };
    // [label, icon, url, active route prefix (or exact name with "="), visible, badge]
    $groups = [
        'start' => ['', [
            ['Overblik', 'home', route('admin.index'), '=admin.index', true],
            ['Nodexa Workspace', 'th-large', route('admin.platform'), '=admin.platform', true],
            ['Dokumentation', 'book', route('admin.docs'), 'admin.docs', true],
        ]],
        'customers' => ['Kunder & support', [
            ['Brugere', 'users', route('admin.users'), 'admin.users', $can('users.view')],
            ['Support Tickets', 'life-ring', route('admin.tickets'), 'admin.tickets', $can('tickets.view')],
            ['Vidensbase', 'book', route('admin.knowledgebase'), 'admin.knowledgebase', $can('knowledgebase.view')],
            ['Meddelelser', 'bullhorn', route('admin.announcements'), 'admin.announcements', $can('announcements.view')],
        ]],
        'billing' => ['Salg & fakturering', [
            ['Storefront & Billing', 'shopping-cart', route('admin.store'), 'admin.store', $can('store.view')],
            ['Tilbud', 'file-text-o', route('admin.quotes'), 'admin.quotes', $can('store.view')],
            ['Kreditnotaer', 'undo', route('admin.credit-notes'), 'admin.credit-notes', $can('store.view')],
            ['Regnskab', 'line-chart', route('admin.accounting'), 'admin.accounting', $can('store.view')],
            ['Fakturaindstillinger', 'percent', route('admin.invoice-settings'), 'admin.invoice-settings', $can('store.view')],
            ['Kundegrupper', 'users', route('admin.customer-groups'), 'admin.customer-groups', $can('store.view')],
            ['Svindelkontrol', 'shield', route('admin.fraud'), 'admin.fraud', $can('store.view'), fn () => \Illuminate\Support\Facades\DB::table('nodexa_cart_checkouts')->where('status', 'review')->count()],
            ['Domæner', 'globe', route('admin.domains'), 'admin.domains', $can('store.view'), fn () => \Illuminate\Support\Facades\DB::table('nodexa_domains')->whereNotNull('action_required')->where('status', '!=', 'cancelled')->count()],
            ['Valutaer', 'money', route('admin.currencies'), 'admin.currencies', $can('store.view')],
            ['Wallet & Kredit', 'credit-card', route('admin.wallet'), 'admin.wallet', $can('wallet.view')],
            ['CFX EUP Keys', 'key', route('admin.cfx-eup'), 'admin.cfx-eup', $can('cfx_eup.view')],
            ['Flax VPS Reseller', 'cloud', route('admin.flax-reseller'), 'admin.flax', $can('flax_reseller.view')],
        ]],
        'infra' => ['Servere & drift', [
            ['Servere', 'server', route('admin.servers'), 'admin.servers', $can('servers.view')],
            ['Operations Center', 'heartbeat', route('admin.operations'), 'admin.operations', $can('operations.view')],
            ['Nodes', 'sitemap', route('admin.nodes'), 'admin.nodes', $can('nodes.view')],
            ['Interne IP\'er', 'random', route('admin.network'), 'admin.network', $u->root_admin || $can('nodes.view')],
            ['Locations', 'map-marker', route('admin.locations'), 'admin.locations', $can('locations.view')],
            ['Databaser', 'database', route('admin.databases'), 'admin.databases', $can('databases.view')],
            ['Nests', 'th-large', route('admin.nests'), 'admin.nests', $can('nests.view')],
            ['Mounts', 'magic', route('admin.mounts'), 'admin.mounts', $can('mounts.view')],
            ['Proxmox VE', 'cubes', route('admin.proxmox'), 'admin.proxmox', $u->root_admin],
            ['Addon Manager', 'puzzle-piece', route('admin.addons'), 'admin.addons', $can('addons.view')],
        ]],
        'integrations' => ['AI & integrationer', [
            ['Nodexa AI', 'comments', route('store.client.ai'), '=store.client.ai', true],
            ['AI Control Center', 'magic', route('admin.ai'), 'admin.ai', $u->root_admin],
            ['Discord Bot', 'comments-o', route('admin.discord'), 'admin.discord', $u->root_admin],
            ['Application API', 'code', route('admin.api.index'), 'admin.api', $u->root_admin],
        ]],
        'system' => ['System', [
            ['Indstillinger', 'wrench', route('admin.settings'), 'admin.settings', $u->root_admin],
            ['Mail', 'envelope', route('admin.settings.mail'), '=admin.settings.mail', !$u->root_admin && $can('mail.view')],
            ['Roller & rettigheder', 'shield', route('admin.roles'), 'admin.roles', $can('roles.view')],
            ['Countdown & vedligehold', 'hourglass-half', route('admin.site-access'), 'admin.site-access', $can('site_access.view')],
            ['Error Center', 'exclamation-triangle', route('admin.errors'), 'admin.errors', $can('errors.view')],
            ['Update Center', 'cloud-download', route('admin.updates'), 'admin.updates', $u->root_admin],
            ['Panel-backups', 'database', route('admin.backups'), 'admin.backups', $u->root_admin],
        ]],
    ];
    $isActive = fn (string $match) => str_starts_with($match, '=') ? $route === substr($match, 1) : str_starts_with($route, $match);
@endphp
<ul class="sidebar-menu nx-nav" id="nx-admin-nav">
    @foreach($groups as $key => [$title, $items])
        @php
            $items = array_values(array_filter($items, fn ($i) => $i[4]));
            $groupActive = collect($items)->contains(fn ($i) => $isActive($i[3]));
        @endphp
        @continue(!$items)
        @if($title !== '')
            <li class="header nx-nav-group" data-nav-group="{{ $key }}" @if($groupActive) data-active="1" @endif>
                <button type="button" class="nx-nav-toggle" aria-expanded="true" aria-controls="nx-nav-{{ $key }}">
                    <span>{{ $title }}</span><i class="fa fa-angle-down" aria-hidden="true"></i>
                </button>
            </li>
        @endif
        @foreach($items as $item)
            @php
                [$label, $icon, $url, $match] = $item;
                $badge = isset($item[5]) ? $count($item[5]) : 0;
            @endphp
            <li class="nx-nav-item {{ $isActive($match) ? 'active' : '' }}" @if($title !== '') data-nav-item="{{ $key }}" @if($loop->first) id="nx-nav-{{ $key }}" @endif @endif>
                <a href="{{ $url }}"><i class="fa fa-{{ $icon }}"></i> <span>{{ $label }}</span>@if($badge)<span class="label label-warning pull-right">{{ $badge }}</span>@endif</a>
            </li>
        @endforeach
    @endforeach
</ul>
<script>
(function () {
    var nav = document.getElementById('nx-admin-nav');
    if (!nav) return;
    var store = {};
    try { store = JSON.parse(localStorage.getItem('nx-admin-nav') || '{}') || {}; } catch (e) {}
    function set(group, open) {
        var head = nav.querySelector('[data-nav-group="' + group + '"]');
        if (!head) return;
        head.classList.toggle('is-closed', !open);
        head.querySelector('button').setAttribute('aria-expanded', open ? 'true' : 'false');
        nav.querySelectorAll('[data-nav-item="' + group + '"]').forEach(function (li) { li.classList.toggle('nx-nav-hidden', !open); });
    }
    nav.querySelectorAll('[data-nav-group]').forEach(function (head) {
        var group = head.getAttribute('data-nav-group');
        // The group with the current page is always open; others remember their state (closed by default).
        set(group, head.hasAttribute('data-active') || store[group] === true);
        head.querySelector('button').addEventListener('click', function () {
            var open = head.classList.contains('is-closed');
            set(group, open);
            store[group] = open;
            try { localStorage.setItem('nx-admin-nav', JSON.stringify(store)); } catch (e) {}
        });
    });
})();
</script>
