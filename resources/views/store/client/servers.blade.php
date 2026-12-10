@extends('store.layout')

@section('title', 'Mine servere · Client Area')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-dashboard.css') }}?v=4c">
@endpush

@section('content')
@php
    $panelUrl = rtrim(config('app.url'), '/');
    $statusLabels = [
        'installing' => 'Installeres', 'install_failed' => 'Installation fejlede',
        'reinstall_failed' => 'Geninstallation fejlede', 'suspended' => 'Suspenderet',
        'restoring_backup' => 'Gendanner backup',
    ];
    $memory = fn ($mb) => $mb > 0 ? rtrim(rtrim(number_format($mb / 1024, 1, ',', '.'), '0'), ',') . ' GB' : '∞';
    $disk = fn ($mb) => $mb > 0 ? number_format($mb / 1024, 0, ',', '.') . ' GB' : '∞';
    $cpu = fn ($pct) => $pct > 0 ? $pct . ' %' : '∞';
    $groupOf = function ($server) {
        $status = $server->status;
        if ($status === null || $status === '') return 'active';
        if (in_array($status, ['installing', 'restoring_backup'], true)) return 'working';
        return 'attention';
    };
    $counts = ['all' => $servers->count(), 'active' => 0, 'working' => 0, 'attention' => 0];
    foreach ($servers as $server) {
        $counts[$groupOf($server)]++;
    }
@endphp
<div class="container nd-dashboard">
    <a class="nd-skip" href="#client-main">Gå til serverlisten</a>
    <div class="nd-shell">
        @include('store.client.dashboard.sidebar', ['active' => 'store.client.servers'])
        <main id="client-main" class="nd-main" tabindex="-1">
            <div class="nd-sv-head">
                <div>
                    <h1 class="nd-sv-title">Mine servere</h1>
                    <p>Alle servere på din konto, også dem der er delt med dig.</p>
                </div>
                <a class="nd-button" href="{{ route('store.hosting') }}">
                    @include('store.client.dashboard.icon', ['icon' => 'plus']) Bestil ny server
                </a>
            </div>

            @if($servers->isNotEmpty())
                <div class="nd-metrics" aria-label="Serveroverblik">
                    <div class="nd-metric">
                        <span class="nd-metric-label">Servere i alt</span>
                        <span class="nd-metric-icon">@include('store.client.dashboard.icon', ['icon' => 'server'])</span>
                        <strong>{{ $counts['all'] }}</strong>
                    </div>
                    <div class="nd-metric">
                        <span class="nd-metric-label">Klar til brug</span>
                        <span class="nd-metric-icon">@include('store.client.dashboard.icon', ['icon' => 'panel'])</span>
                        <strong>{{ $counts['active'] }}</strong>
                    </div>
                    <div class="nd-metric">
                        <span class="nd-metric-label">Installeres</span>
                        <span class="nd-metric-icon">@include('store.client.dashboard.icon', ['icon' => 'hub'])</span>
                        <strong>{{ $counts['working'] }}</strong>
                    </div>
                    <div class="nd-metric">
                        <span class="nd-metric-label">Kræver handling</span>
                        <span class="nd-metric-icon">@include('store.client.dashboard.icon', ['icon' => 'support'])</span>
                        <strong>{{ $counts['attention'] }}</strong>
                    </div>
                </div>

                <div class="nd-sv-toolbar">
                    <div class="nd-seg" role="group" aria-label="Filtrer servere" data-sv-filters hidden>
                        <button type="button" data-sv-filter="all" aria-pressed="true">Alle <span class="nd-count">{{ $counts['all'] }}</span></button>
                        <button type="button" data-sv-filter="active" aria-pressed="false">Klar <span class="nd-count">{{ $counts['active'] }}</span></button>
                        <button type="button" data-sv-filter="working" aria-pressed="false">Installeres <span class="nd-count">{{ $counts['working'] }}</span></button>
                        <button type="button" data-sv-filter="attention" aria-pressed="false">Kræver handling <span class="nd-count">{{ $counts['attention'] }}</span></button>
                    </div>
                    <label class="nd-search" data-sv-search-wrap hidden>
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        <input type="search" data-sv-search placeholder="Søg efter navn, node eller IP" aria-label="Søg i servere">
                    </label>
                    <div class="nd-seg" role="group" aria-label="Visning" data-sv-views hidden>
                        <button type="button" data-sv-view="grid" aria-pressed="true" aria-label="Kortvisning">@include('store.client.dashboard.icon', ['icon' => 'overview']) Kort</button>
                        <button type="button" data-sv-view="list" aria-pressed="false" aria-label="Listevisning">@include('store.client.dashboard.icon', ['icon' => 'list']) Liste</button>
                    </div>
                </div>

                <ul class="nd-sv-grid" id="serverCollection" data-view="grid">
                    @foreach($servers as $server)
                        @php
                            $serverOrder = $serverOrders->get($server->id);
                            $group = $groupOf($server);
                            $address = $server->allocation
                                ? ($server->allocation->alias ?: $server->allocation->ip) . ':' . $server->allocation->port
                                : null;
                            $status = $server->status;
                            $label = $status ? ($statusLabels[$status] ?? ucfirst(str_replace('_', ' ', $status))) : 'Klar';
                            $plan = \Pterodactyl\Services\Nodexa\CustomerBranding::label($serverOrder?->product?->name, 'Gameserver');
                            $limits = [
                                'RAM' => $memory((int) $server->memory),
                                'Disk' => $disk((int) $server->disk),
                                'CPU' => $cpu((int) $server->cpu),
                            ];
                        @endphp
                        <li data-sv-group="{{ $group }}" data-sv-text="{{ strtolower($server->name . ' ' . $plan . ' ' . ($server->node?->name ?? '') . ' ' . ($address ?? '')) }}">
                            <article class="nd-sv-card">
                                <a class="nd-sv-rowlink" href="{{ $panelUrl }}/server/{{ $server->uuidShort }}" tabindex="-1" aria-hidden="true"></a>
                                <div class="nd-sv-top">
                                    <span class="nd-row-icon">@include('store.client.dashboard.icon', ['icon' => 'server'])</span>
                                    <div class="nd-sv-name">
                                        <strong>{{ $server->name }}</strong>
                                        <small>{{ $plan }}@if($server->node) · {{ $server->node->name }}@endif</small>
                                    </div>
                                    <span @class([
                                        'nd-badge',
                                        'nd-badge-good' => $group === 'active',
                                        'nd-badge-warn' => $group === 'working',
                                        'nd-badge-bad' => $group === 'attention',
                                    ])>{{ $label }}</span>
                                </div>
                                @if($address)
                                    <div class="nd-sv-addr">
                                        <span>{{ $address }}</span>
                                        <button type="button" data-sv-copy="{{ $address }}">Kopiér</button>
                                    </div>
                                @endif
                                <dl class="nd-sv-limits">
                                    @foreach($limits as $resource => $limit)
                                        <div>
                                            <dt>{{ $resource }}</dt>
                                            <dd>
                                                @if($limit === '∞')
                                                    <span role="img" aria-label="Ubegrænset">{{ $limit }}</span>
                                                @else
                                                    {{ $limit }}
                                                @endif
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                                <span class="nd-sv-chevron" aria-hidden="true">@include('store.client.dashboard.icon', ['icon' => 'arrow'])</span>
                                <div class="nd-sv-foot">
                                    <a class="nd-button" href="{{ $panelUrl }}/server/{{ $server->uuidShort }}">Administrér</a>
                                    @if($serverSubscriptions->has($server->id))
                                        <a class="nd-ghost" href="{{ route('store.client.billing') }}#subscription-{{ $serverSubscriptions->get($server->id) }}">Abonnement</a>
                                    @endif
                                </div>
                            </article>
                        </li>
                    @endforeach
                </ul>
                <p class="nd-sv-empty" data-sv-none hidden>Ingen servere matcher dit filter.</p>
            @else
                <div class="nd-sv-empty">
                    <p>Du har ingen servere endnu. Dine servere vises her, også hvis de er oprettet i kontrolpanelet eller delt med dig.</p>
                    <a class="nd-button" href="{{ route('store.hosting') }}">Bestil server</a>
                </div>
            @endif
        </main>
    </div>
</div>

@if($servers->isNotEmpty())
<script>
    (() => {
        const list = document.getElementById('serverCollection');
        if (!list) return;
        const items = Array.from(list.children);
        const none = document.querySelector('[data-sv-none]');
        const search = document.querySelector('[data-sv-search]');
        const filterButtons = document.querySelectorAll('[data-sv-filter]');
        const viewButtons = document.querySelectorAll('[data-sv-view]');
        let filter = 'all';

        document.querySelectorAll('[data-sv-filters], [data-sv-search-wrap], [data-sv-views]').forEach((el) => { el.hidden = false; });

        const apply = () => {
            const q = (search.value || '').trim().toLowerCase();
            let shown = 0;
            items.forEach((item) => {
                const ok = (filter === 'all' || item.dataset.svGroup === filter) && (!q || item.dataset.svText.includes(q));
                item.hidden = !ok;
                if (ok) shown++;
            });
            none.hidden = shown !== 0;
        };

        filterButtons.forEach((button) => button.addEventListener('click', () => {
            filter = button.dataset.svFilter;
            filterButtons.forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
            apply();
        }));
        search.addEventListener('input', apply);

        const storageKey = 'nodexa.client.servers.view.v1';
        const setView = (view) => {
            list.dataset.view = view;
            viewButtons.forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.svView === view)));
        };
        try { setView(localStorage.getItem(storageKey) === 'list' ? 'list' : 'grid'); } catch {}
        viewButtons.forEach((button) => button.addEventListener('click', () => {
            setView(button.dataset.svView);
            try { localStorage.setItem(storageKey, button.dataset.svView); } catch {}
        }));

        document.querySelectorAll('[data-sv-copy]').forEach((button) => button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.svCopy);
                const text = button.textContent;
                button.textContent = 'Kopieret';
                setTimeout(() => { button.textContent = text; }, 1500);
            } catch {}
        }));
    })();
</script>
@endif
@endsection
