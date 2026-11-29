@php
    $name = $user->name_first ?: $user->username;
    $date = fn ($value) => \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMM YYYY');
    $money = fn ($value, $currency = 'DKK') => number_format((float) $value, 2, ',', '.') . ($currency === 'DKK' ? ' kr.' : ' ' . $currency);
    $serviceStatuses = [
        'active' => 'Aktiv', 'suspended' => 'Suspenderet', 'terminated' => 'Afsluttet',
        'awaiting_payment' => 'Afventer betaling', 'provisioning' => 'Klargøres',
        'provisioning_failed' => 'Klargøring fejlede', 'installing' => 'Installeres',
        'install_failed' => 'Installation fejlede', 'reinstall_failed' => 'Geninstallation fejlede',
        'restoring_backup' => 'Gendanner backup',
    ];
    $ticketStatuses = [
        'open' => 'Åben', 'customer_reply' => 'Kundesvar', 'waiting_customer' => 'Afventer dig',
        'answered' => 'Besvaret', 'closed' => 'Lukket',
    ];
    $incidentStatuses = [
        'investigating' => 'Undersøges', 'identified' => 'Identificeret',
        'monitoring' => 'Overvåges', 'resolved' => 'Løst',
    ];
    $orderStatuses = [
        'awaiting_payment' => 'Afventer betaling', 'paid' => 'Betalt', 'completed' => 'Gennemført',
        'provisioned' => 'Leveret', 'failed' => 'Fejlet', 'cancelled' => 'Annulleret',
        'refunded' => 'Refunderet', 'wallet_credited' => 'Krediteret',
    ];
    $navigation = [
        'Services' => [
            ['server', 'Mine servere', route('store.client.servers')],
            ['cloud', 'Mine VPS’er', route('store.client.vps')],
            ['key', 'CFX EUP Keys', route('store.client.eup-keys')],
        ],
        'Konto' => [
            ['invoice', 'Fakturaer og ordrer', route('store.client.billing')],
            ['wallet', 'Wallet og betalinger', route('store.client.wallet')],
            ['support', 'Support', route('store.client.tickets')],
            ['profile', 'Profil og sikkerhed', route('store.client.profile')],
        ],
        'Værktøjer' => [
            ['hub', 'Services Hub', route('store.client.hub')],
            ['panel', 'Serverpanel', rtrim(config('app.url'), '/') . '/panel'],
        ],
    ];
    $shortcuts = [
        ['cloud', 'Bestil VPS', route('store.vps')],
        ['invoice', 'Se fakturaer', route('store.client.billing') . '#fakturaer'],
        ['support', 'Opret ticket', route('store.client.tickets.create')],
        ['profile', 'Min profil', route('store.client.profile')],
    ];
    $metrics = [
        ['server', 'Aktive services', $activeServiceCount, '#client-services'],
        ['invoice', 'Ubetalte fakturaer', $unpaidInvoiceCount, '#client-invoices'],
        ['support', 'Åbne tickets', $openTicketCount, '#client-tickets'],
        ['wallet', 'Wallet-kredit', $money($walletBalanceCents / 100), route('store.client.wallet')],
    ];
    $hasServices = $servers->isNotEmpty() || $vpsServices->isNotEmpty() || $eupServices->isNotEmpty();
@endphp
<!doctype html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a1020">
    <title>Client Area — Nodexa</title>
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-dashboard.css') }}?v=1">
</head>
<body class="nd-dashboard">
    <a class="nd-skip" href="#client-main">Gå til indhold</a>
    <div class="nd-shell">
        <div class="nd-brandbar">
            <a class="nd-brand" href="{{ route('store.home') }}">
                <span class="nd-brand-mark"><svg width="23" height="23" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 18V6l14 12V6" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                <span>Nodexa <small>Client Area</small></span>
            </a>
            <button type="button" class="nd-menu-toggle" id="client-menu-toggle" aria-controls="client-nav" aria-expanded="false" hidden>
                @include('store.client.dashboard.icon', ['icon' => 'menu']) Menu
            </button>
        </div>
        <aside class="nd-sidebar" id="client-nav">
            <nav aria-label="Kundemenu">
                <a class="nd-nav-link" href="{{ route('store.client') }}" aria-current="page">
                    @include('store.client.dashboard.icon', ['icon' => 'overview']) Oversigt
                </a>
                @foreach($navigation as $group => $links)
                    <h2>{{ $group }}</h2>
                    @foreach($links as [$icon, $label, $url])
                        <a class="nd-nav-link" href="{{ $url }}">
                            @include('store.client.dashboard.icon', ['icon' => $icon]) {{ $label }}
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
        <header class="nd-topbar">
            <span>Kundeområde <span aria-hidden="true">/</span> <strong>Oversigt</strong></span>
            <div class="nd-topbar-actions">
                <a class="nd-cart" href="{{ route('store.cart') }}" aria-label="Åbn kurv">
                    @include('store.client.dashboard.icon', ['icon' => 'cart'])
                </a>
                <a class="nd-account" href="{{ route('store.client.profile') }}">
                    <span class="nd-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($name, 0, 1)) }}</span>
                    <span>{{ $user->name ?: $user->username }}</span>
                </a>
            </div>
        </header>
        <main id="client-main" class="nd-main" tabindex="-1">
            <div class="nd-welcome">
                <div>
                    <h1>Velkommen, {{ $name }}</h1>
                    <p>Her er overblikket over dine services og din konto.</p>
                </div>
                <a class="nd-button" href="{{ route('store.hosting') }}">
                    @include('store.client.dashboard.icon', ['icon' => 'plus']) Bestil ny service
                </a>
            </div>

            @if(session('success'))
                <p class="nd-feedback" role="status">{{ session('success') }}</p>
            @endif
            @if(session('error'))
                <p class="nd-feedback" role="alert">{{ session('error') }}</p>
            @endif

            <div class="nd-metrics" aria-label="Kontooverblik">
                @foreach($metrics as [$icon, $label, $value, $url])
                    <a class="nd-metric" href="{{ $url }}">
                        <span class="nd-metric-label">{{ $label }}</span>
                        <span class="nd-metric-icon">@include('store.client.dashboard.icon', ['icon' => $icon])</span>
                        <strong>{{ $value }}</strong>
                        @if($icon === 'invoice' && $invoiceTotals->isNotEmpty())
                            <small>{{ $invoiceTotals->map(fn ($total) => $money($total->amount, $total->currency))->implode(' · ') }}</small>
                        @endif
                    </a>
                @endforeach
            </div>

            <nav class="nd-shortcuts" aria-label="Genveje">
                @foreach($shortcuts as [$icon, $label, $url])
                    <a href="{{ $url }}">@include('store.client.dashboard.icon', ['icon' => $icon]) <span>{{ $label }}</span></a>
                @endforeach
            </nav>

            <div class="nd-panels">
                <section class="nd-panel nd-services" id="client-services" aria-labelledby="client-services-title">
                    <div class="nd-panel-heading">
                        <h2 id="client-services-title">Mine services</h2>
                        @if($hasServices)
                            <div class="nd-view-controls" role="group" aria-label="Visning af mine services" hidden>
                                <button type="button" data-services-view="list" aria-pressed="true" aria-label="Listevisning" title="Listevisning">@include('store.client.dashboard.icon', ['icon' => 'list'])</button>
                                <button type="button" data-services-view="grid" aria-pressed="false" aria-label="Kortvisning" title="Kortvisning">@include('store.client.dashboard.icon', ['icon' => 'overview'])</button>
                            </div>
                        @endif
                    </div>
                    @if($hasServices)
                        <ul class="nd-rows" id="clientServicesCollection" data-view="list">
                            @foreach($servers as $server)
                                @include('store.client.dashboard.service', [
                                    'icon' => 'server',
                                    'url' => rtrim(config('app.url'), '/') . '/server/' . $server->uuidShort,
                                    'name' => $server->name,
                                    'type' => \Pterodactyl\Services\Nodexa\CustomerBranding::label($serverOrders->get($server->id)?->product?->name, 'Gameserver'),
                                    'detail' => $server->node?->name,
                                    'status' => $server->status ?? 'active',
                                ])
                            @endforeach
                            @foreach($vpsServices as $vps)
                                @include('store.client.dashboard.service', [
                                    'icon' => 'cloud',
                                    'url' => route('store.client.vps.show', $vps->id),
                                    'name' => $vps->hostname,
                                    'type' => \Pterodactyl\Services\Nodexa\CustomerBranding::label($vps->product_name, 'Nodexa VPS'),
                                    'detail' => $vps->next_invoice_at ? 'Næste faktura ' . $date($vps->next_invoice_at) : null,
                                    'status' => $vps->status,
                                ])
                            @endforeach
                            @foreach($eupServices as $eup)
                                @include('store.client.dashboard.service', [
                                    'icon' => 'key',
                                    'url' => route('store.client.eup-keys'),
                                    'name' => $eup->description ?: 'CFX EUP Key',
                                    'type' => 'CFX EUP',
                                    'detail' => $eup->next_invoice_at ? 'Næste faktura ' . $date($eup->next_invoice_at) : null,
                                    'status' => $eup->status,
                                ])
                            @endforeach
                        </ul>
                    @else
                        <p class="nd-empty">Du har endnu ingen services.</p>
                    @endif
                    <div class="nd-panel-footer">
                        <a href="{{ route('store.client.servers') }}">Alle servere @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
                        <a href="{{ route('store.client.vps') }}">Alle VPS’er @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
                        <a href="{{ route('store.client.eup-keys') }}">CFX EUP Keys @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
                    </div>
                </section>

                <section class="nd-panel nd-invoices" id="client-invoices" aria-labelledby="client-invoices-title">
                    <div class="nd-panel-heading">
                        <h2 id="client-invoices-title">Ubetalte fakturaer</h2>
                        <a href="{{ route('store.client.billing') }}#fakturaer">Se alle</a>
                    </div>
                    @if($unpaidInvoices->isNotEmpty())
                        <ul class="nd-rows">
                            @foreach($unpaidInvoices as $invoice)
                                <li>
                                    <a class="nd-row nd-invoice-row" href="{{ route('store.client.billing') }}#faktura-{{ $invoice->id }}">
                                        <span class="nd-row-copy">
                                            <strong>{{ $invoice->number }}</strong>
                                            @if($invoice->due_at)<small>{{ $invoice->status === 'overdue' ? 'Forfaldt' : 'Forfalder' }} {{ $date($invoice->due_at) }}</small>@endif
                                        </span>
                                        <span class="nd-invoice-total">
                                            <strong>{{ $money($invoice->total, $invoice->currency) }}</strong>
                                            <span class="nd-badge nd-badge-warn">{{ $invoice->status === 'overdue' ? 'Forfalden' : 'Ubetalt' }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="nd-empty">Du har ingen ubetalte fakturaer.</p>
                    @endif
                </section>

                <section class="nd-panel nd-tickets" id="client-tickets" aria-labelledby="client-tickets-title">
                    <div class="nd-panel-heading">
                        <h2 id="client-tickets-title">Seneste tickets</h2>
                        <a href="{{ route('store.client.tickets') }}">Se alle</a>
                    </div>
                    @if($recentTickets->isNotEmpty())
                        <ul class="nd-rows">
                            @foreach($recentTickets as $ticket)
                                <li>
                                    <a class="nd-row" href="{{ route('store.client.tickets.show', $ticket) }}">
                                        <span class="nd-row-copy"><strong>{{ $ticket->subject }}</strong><small>{{ $ticket->ticket_number }}@if($ticket->last_reply_at) · {{ $date($ticket->last_reply_at) }}@endif</small></span>
                                        <span class="nd-badge">{{ $ticketStatuses[$ticket->status] ?? $ticket->status }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="nd-empty">Du har endnu ingen supporttickets.</p>
                    @endif
                </section>

                <section class="nd-panel nd-news" aria-labelledby="client-news-title">
                    <div class="nd-panel-heading">
                        <h2 id="client-news-title">Driftsnyt</h2>
                        <a href="{{ route('store.status') }}">Systemstatus</a>
                    </div>
                    @if($incidents->isNotEmpty())
                        <ul class="nd-rows">
                            @foreach($incidents as $incident)
                                <li>
                                    <a class="nd-row" href="{{ route('store.status') }}#incident-{{ $incident->id }}">
                                        <span class="nd-row-copy"><strong>{{ $incident->title }}</strong><small>{{ $date($incident->resolved_at ?? $incident->started_at ?? $incident->created_at) }}</small></span>
                                        <span @class(['nd-badge', 'nd-badge-good' => $incident->resolved_at, 'nd-badge-warn' => !$incident->resolved_at])>
                                            {{ $incident->resolved_at ? 'Løst' : ($incidentStatuses[$incident->status] ?? 'I gang') }}
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="nd-empty">Der er ingen driftsmeldinger.</p>
                    @endif
                </section>

                <section class="nd-panel nd-orders" aria-labelledby="client-orders-title">
                    <div class="nd-panel-heading">
                        <h2 id="client-orders-title">Seneste serverordrer</h2>
                        <a href="{{ route('store.client.billing') }}#ordrer">Se ordrehistorik</a>
                    </div>
                    @if($orders->isNotEmpty())
                        <ul class="nd-rows">
                            @foreach($orders as $order)
                                <li>
                                    <a class="nd-row nd-invoice-row" href="{{ $order->status === 'awaiting_payment' ? route('store.checkout', $order) : route('store.client.billing') . '#ordre-' . $order->id }}">
                                        <span class="nd-row-copy">
                                            <strong>#{{ $order->id }} · {{ \Pterodactyl\Services\Nodexa\CustomerBranding::label($order->product?->name, 'Serverprodukt') }}</strong>
                                            @if($order->server_name)<small>{{ $order->server_name }}</small>@endif
                                        </span>
                                        <span class="nd-invoice-total">
                                            <strong>{{ $money($order->amount, $order->currency) }}</strong>
                                            <span class="nd-badge">{{ $orderStatuses[$order->status] ?? ucfirst(str_replace('_', ' ', $order->status)) }}</span>
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="nd-empty">Du har endnu ingen serverordrer.</p>
                    @endif
                </section>
            </div>
        </main>
    </div>
    @include('partials.csrf-refresh')
    <script>
        (() => {
            const nav = document.getElementById('client-nav');
            const menu = document.getElementById('client-menu-toggle');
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

            const collection = document.getElementById('clientServicesCollection');
            const viewControls = document.querySelector('.nd-view-controls');
            if (!collection || !viewControls) return;

            const storageKey = 'nodexa.client.services.view.v1.{{ (int) $user->id }}';
            const buttons = viewControls.querySelectorAll('[data-services-view]');
            const selectView = (view) => {
                collection.dataset.view = view;
                buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.servicesView === view)));
            };

            try {
                selectView(localStorage.getItem(storageKey) === 'grid' ? 'grid' : 'list');
            } catch {}
            viewControls.hidden = false;
            buttons.forEach((button) => button.addEventListener('click', () => {
                const view = button.dataset.servicesView;
                selectView(view);
                try { localStorage.setItem(storageKey, view); } catch {}
            }));
        })();
    </script>
</body>
</html>
