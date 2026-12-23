@extends('layouts.admin')

@section('title')
    Overblik
@endsection

@section('scripts')
    @parent
    <link rel="stylesheet" href="{{ asset('css/nodexa-admin-dashboard.css') }}?v=1b">
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $kr = fn ($value) => number_format((float) $value, 2, ',', '.') . ' kr.';
    $user = Auth::user();
    $canManageOps = $user->root_admin || $user->hasPermission('operations.manage');
    $orderLabels = [
        'awaiting_payment' => ['Afventer', 'warn'], 'review' => ['Gennemgås', 'warn'], 'paid' => ['Betalt', 'info'], 'processing' => ['Behandles', 'info'],
        'active' => ['Aktiv', 'good'], 'completed' => ['Gennemført', 'good'], 'provisioned' => ['Leveret', 'good'],
        'cancelled' => ['Annulleret', 'idle'], 'refunded' => ['Refunderet', 'idle'], 'failed' => ['Fejlet', 'bad'],
        'wallet_paid' => ['Betalt (Wallet)', 'good'], 'wallet_refunded' => ['Refunderet', 'idle'],
    ];
    $ticketLabels = ['open' => ['Åben', 'warn'], 'customer_reply' => ['Kundesvar', 'info']];
    $updateReady = !empty($latestVersion) && $installedVersion !== 'dev' && version_compare($latestVersion, $installedVersion, '>');
    $hour = (int) $now->format('G');
    $greeting = $hour < 5 ? 'God nat' : ($hour < 10 ? 'Godmorgen' : ($hour < 18 ? 'Goddag' : 'God aften'));
    $actionItems = array_values(array_filter([
        $canOrders ? ['icon' => 'shopping-cart', 'label' => 'Afventende ordrer', 'count' => $pendingOrders, 'url' => route('admin.store'), 'tone' => 'warn'] : null,
        $canOrders ? ['icon' => 'cube', 'label' => 'Betalt, ikke leveret', 'count' => $undelivered, 'url' => route('admin.store'), 'tone' => 'bad'] : null,
        $canTickets ? ['icon' => 'life-ring', 'label' => 'Åbne tickets', 'count' => $openTickets, 'url' => route('admin.tickets'), 'tone' => 'info'] : null,
        $canBilling ? ['icon' => 'file-text-o', 'label' => 'Forfaldne fakturaer', 'count' => $unpaid['overdue'] ?? null, 'url' => route('admin.operations'), 'tone' => 'bad'] : null,
    ]));
@endphp

<div class="nx-ad">
    {{-- Header --}}
    <div class="nx-ad-head">
        <div>
            <span class="nx-ad-kicker">{{ ucfirst($now->locale('da')->isoFormat('dddd D. MMMM')) }}</span>
            <h1>{{ $greeting }}, {{ $user->name_first ?: $user->username }}</h1>
            <p>Overblik over forretningen og platformen.</p>
        </div>
        <div class="nx-ad-head-actions">
            @if($canBilling && $canManageOps)
                <form method="POST" action="{{ route('admin.operations.automation') }}" onsubmit="return confirm('Kør automatisering nu? Den opretter fornyelsesfakturaer, kører backups og health checks.');">
                    @csrf
                    <button type="submit" class="nx-ad-btn"><i class="fa fa-bolt" aria-hidden="true"></i> Kør automatisering</button>
                </form>
            @endif
            @if($user->root_admin || $user->hasPermission('servers.manage'))
                <a class="nx-ad-btn nx-ad-btn--primary" href="{{ route('admin.servers.new') }}"><i class="fa fa-plus" aria-hidden="true"></i> Ny server</a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="nx-ad-notice" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif

    @if($user->root_admin)
        @php
            $nx2faLevel = (int) config('pterodactyl.auth.2fa_required');
            try { $nxNo2fa = \Pterodactyl\Http\Controllers\Admin\Settings\TwoFactorRequirementController::adminsWithout2fa(); } catch (\Throwable) { $nxNo2fa = collect(); }
        @endphp
        @if($nx2faLevel === 0 || $nxNo2fa->isNotEmpty())
            <div class="nx-ad-notice nx-ad-notice--warn" role="status" style="flex-wrap:wrap;gap:14px">
                <i class="fa fa-shield" aria-hidden="true"></i>
                <span style="flex:1;min-width:240px">
                    @if($nx2faLevel === 0)
                        <strong>2FA er ikke påkrævet for admins.</strong> En lækket adgangskode giver adgang til hele panelet.
                    @else
                        <strong>2FA er påkrævet for admins.</strong>
                    @endif
                    @if($nxNo2fa->isNotEmpty())
                        Uden 2FA: {{ $nxNo2fa->pluck('username')->take(6)->implode(', ') }}{{ $nxNo2fa->count() > 6 ? ' og ' . ($nxNo2fa->count() - 6) . ' til' : '' }}.
                    @endif
                    @if(!$user->use_totp)<a href="/account">Slå 2FA til på din egen konto</a>.@endif
                </span>
                @if($nx2faLevel === 0)
                    <form method="POST" action="{{ route('admin.settings.require-2fa') }}" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Kræv 2FA for alle admins? Admins uden 2FA skal slå det til, før de kan bruge panelet.')) return false; this.dataset.ok = 1; return true;">
                        @csrf
                        <button type="submit" class="nx-ad-btn nx-ad-btn--primary"><i class="fa fa-lock" aria-hidden="true"></i> Kræv 2FA for admins</button>
                    </form>
                @endif
            </div>
        @endif
    @endif

    {{-- KPI cards --}}
    <div class="nx-ad-kpis">
        @if($canBilling)
            <a class="nx-ad-kpi" href="{{ route('admin.operations') }}">
                <span class="nx-ad-kpi-label">Omsætning denne måned</span>
                <span class="nx-ad-kpi-icon"><i class="fa fa-line-chart" aria-hidden="true"></i></span>
                <strong>{{ isset($revenue) ? $kr($revenue['month']) : '—' }}</strong>
                <small>
                    @if(isset($revenue['change']))
                        <span @class(['is-up' => $revenue['change'] >= 0, 'is-down' => $revenue['change'] < 0])>{{ $revenue['change'] >= 0 ? '+' : '' }}{{ number_format($revenue['change'], 0, ',', '.') }} %</span> mod sidste måned
                    @else
                        Sidste måned: {{ isset($revenue) ? $kr($revenue['previous']) : '—' }}
                    @endif
                </small>
            </a>
            <a class="nx-ad-kpi" href="{{ route('admin.operations') }}">
                <span class="nx-ad-kpi-label">Månedlig tilbagevendende</span>
                <span class="nx-ad-kpi-icon"><i class="fa fa-refresh" aria-hidden="true"></i></span>
                <strong>{{ isset($mrr) ? $kr($mrr['amount']) : '—' }}</strong>
                <small>{{ isset($mrr) ? $mrr['count'] . ' aktive abonnementer' : 'Ingen abonnementsdata' }}</small>
            </a>
            <a class="nx-ad-kpi" href="{{ route('admin.operations') }}">
                <span class="nx-ad-kpi-label">Ubetalt</span>
                <span class="nx-ad-kpi-icon"><i class="fa fa-credit-card" aria-hidden="true"></i></span>
                <strong>{{ isset($unpaid) ? $kr($unpaid['amount']) : '—' }}</strong>
                <small>
                    @if(isset($unpaid))
                        {{ $unpaid['count'] }} fakturaer · <span @class(['is-down' => $unpaid['overdue'] > 0])>{{ $unpaid['overdue'] }} forfaldne</span>
                    @else
                        Ingen fakturadata
                    @endif
                </small>
            </a>
        @endif
        @if($canUsers)
            <a class="nx-ad-kpi" href="{{ route('admin.users') }}">
                <span class="nx-ad-kpi-label">Kunder</span>
                <span class="nx-ad-kpi-icon"><i class="fa fa-users" aria-hidden="true"></i></span>
                <strong>{{ $customers['total'] ?? '—' }}</strong>
                <small>{{ isset($customers) ? $customers['new'] . ' nye seneste 30 dage' : '' }}</small>
            </a>
        @endif
        @if(!$canBilling && !$canUsers)
            <a class="nx-ad-kpi" href="{{ route('admin.updates') }}">
                <span class="nx-ad-kpi-label">Nodexa</span>
                <span class="nx-ad-kpi-icon"><i class="fa fa-cloud-download" aria-hidden="true"></i></span>
                <strong>{{ $installedVersion }}</strong>
                <small>Installeret version</small>
            </a>
        @endif
    </div>

    <div class="nx-ad-grid">
        {{-- Revenue chart --}}
        @if($canBilling)
            <section class="nx-ad-card nx-ad-chart-card" aria-labelledby="nx-ad-rev">
                <div class="nx-ad-card-head">
                    <div><h2 id="nx-ad-rev">Omsætning</h2><p>Betalte fakturaer og ordrer · seneste 6 måneder</p></div>
                    @if(isset($revenue))<strong class="nx-ad-chart-total">{{ $kr(array_sum(array_column($revenue['series'], 'value'))) }}</strong>@endif
                </div>
                @if(isset($revenue))
                    <div class="nx-ad-chart" role="img" aria-label="Omsætning pr. måned">
                        @foreach($revenue['series'] as $point)
                            @php($height = $revenue['max'] > 0 ? max(2, round($point['value'] / $revenue['max'] * 100)) : 2)
                            <div class="nx-ad-bar-col">
                                <span class="nx-ad-bar-value">{{ $point['value'] > 0 ? number_format($point['value'], 0, ',', '.') : '' }}</span>
                                <span @class(['nx-ad-bar', 'is-current' => $loop->last]) style="height: {{ $height }}%" title="{{ $kr($point['value']) }}"></span>
                                <span class="nx-ad-bar-label">{{ rtrim($point['label'], '.') }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="nx-ad-empty">Omsætningsdata er ikke tilgængelig.</p>
                @endif
            </section>
        @endif

        {{-- Needs action --}}
        <section class="nx-ad-card" aria-labelledby="nx-ad-action">
            <div class="nx-ad-card-head"><div><h2 id="nx-ad-action">Kræver handling</h2><p>Det, der venter på dig</p></div></div>
            <div class="nx-ad-actions">
                @foreach($actionItems as $item)
                    <a href="{{ $item['url'] }}" @class(['nx-ad-action', 'is-'.$item['tone'] => ($item['count'] ?? 0) > 0])>
                        <span class="nx-ad-action-icon"><i class="fa fa-{{ $item['icon'] }}" aria-hidden="true"></i></span>
                        <span>{{ $item['label'] }}</span>
                        <b>{{ $item['count'] ?? '—' }}</b>
                    </a>
                @endforeach
                @if($updateReady)
                    <a href="{{ route('admin.updates') }}" class="nx-ad-action is-warn">
                        <span class="nx-ad-action-icon"><i class="fa fa-cloud-download" aria-hidden="true"></i></span>
                        <span>Nodexa {{ $latestVersion }} er klar</span>
                        <b>↗</b>
                    </a>
                @endif
                @if(empty($actionItems) && !$updateReady)
                    <p class="nx-ad-empty">Intet kræver handling lige nu.</p>
                @endif
            </div>
        </section>

        {{-- Latest orders --}}
        @if($canOrders)
            <section class="nx-ad-card nx-ad-wide" aria-labelledby="nx-ad-orders">
                <div class="nx-ad-card-head"><div><h2 id="nx-ad-orders">Seneste ordrer</h2><p>Fra storefront og checkout</p></div><a href="{{ route('admin.store') }}">Se alle</a></div>
                @if(!empty($orders) && $orders->isNotEmpty())
                    <ul class="nx-ad-list">
                        @foreach($orders as $order)
                            @php([$label, $tone] = $orderLabels[$order->status] ?? [ucfirst(str_replace('_', ' ', $order->status)), 'idle'])
                            <li>
                                <span class="nx-ad-list-main">
                                    <strong>ORD-{{ str_pad((string) $order->id, 5, '0', STR_PAD_LEFT) }}</strong>
                                    <small>{{ $order->user?->username ?? 'Ukendt kunde' }} · {{ \Pterodactyl\Services\Nodexa\CustomerBranding::label($order->product?->name, 'Serverpakke') }} · {{ optional($order->created_at)->locale('da')->isoFormat('D. MMM') }}</small>
                                </span>
                                <span class="nx-ad-amount">{{ $kr($order->amount) }}</span>
                                <span class="nx-ad-pill nx-ad-pill--{{ $tone }}">{{ $label }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="nx-ad-empty">Ingen ordrer endnu.</p>
                @endif
            </section>
        @endif

        {{-- Latest tickets --}}
        @if($canTickets)
            <section class="nx-ad-card" aria-labelledby="nx-ad-tickets">
                <div class="nx-ad-card-head"><div><h2 id="nx-ad-tickets">Åbne tickets</h2><p>Venter på svar</p></div><a href="{{ route('admin.tickets') }}">Se alle</a></div>
                @if(!empty($tickets) && $tickets->isNotEmpty())
                    <ul class="nx-ad-list">
                        @foreach($tickets as $ticket)
                            @php([$tLabel, $tTone] = $ticketLabels[$ticket->status] ?? ['Åben', 'warn'])
                            <li>
                                <a class="nx-ad-list-main" href="{{ route('admin.tickets.show', $ticket) }}">
                                    <strong>{{ $ticket->subject }}</strong>
                                    <small>{{ $ticket->ticket_number }} · {{ optional($ticket->last_reply_at ?? $ticket->created_at)->locale('da')->diffForHumans() }}</small>
                                </a>
                                <span class="nx-ad-pill nx-ad-pill--{{ $tTone }}">{{ $tLabel }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="nx-ad-empty nx-ad-empty--box">Ingen åbne tickets.</div>
                @endif
            </section>
        @endif

        {{-- Nodes --}}
        @if($canNodes)
            <section class="nx-ad-card nx-ad-wide" aria-labelledby="nx-ad-nodes">
                <div class="nx-ad-card-head"><div><h2 id="nx-ad-nodes">Noder</h2><p>Tildelt hukommelse og antal servere</p></div><a href="{{ route('admin.nodes') }}">Administrér</a></div>
                @if(!empty($nodes))
                    <div class="nx-ad-nodes">
                        @foreach($nodes as $node)
                            <a class="nx-ad-node" href="{{ route('admin.nodes.view', $node['id']) }}">
                                <span class="nx-ad-node-top"><strong>{{ $node['name'] }}</strong>
                                    @if($node['maintenance'])<span class="nx-ad-pill nx-ad-pill--info">Vedligehold</span>
                                    @elseif($node['percent'] >= 85)<span class="nx-ad-pill nx-ad-pill--bad">{{ $node['percent'] }} %</span>
                                    @elseif($node['percent'] >= 70)<span class="nx-ad-pill nx-ad-pill--warn">{{ $node['percent'] }} %</span>
                                    @else<span class="nx-ad-pill nx-ad-pill--good">{{ $node['percent'] }} %</span>
                                    @endif
                                </span>
                                <span class="nx-ad-meter"><i @class(['is-high' => $node['percent'] >= 85, 'is-mid' => $node['percent'] >= 70 && $node['percent'] < 85]) style="width: {{ $node['percent'] }}%"></i></span>
                                <small>{{ $node['servers'] }} {{ $node['servers'] === 1 ? 'server' : 'servere' }}</small>
                            </a>
                        @endforeach
                    </div>
                @else
                    <p class="nx-ad-empty">Ingen noder er oprettet endnu.</p>
                @endif
            </section>
        @endif

        {{-- Platform --}}
        <section class="nx-ad-card" aria-labelledby="nx-ad-platform">
            <div class="nx-ad-card-head"><div><h2 id="nx-ad-platform">Platform</h2><p>Version og genveje</p></div></div>
            <div class="nx-ad-platform">
                <div class="nx-ad-version">
                    <span>Nodexa</span>
                    <strong>{{ $installedVersion }}</strong>
                    @if($updateReady)<a href="{{ route('admin.updates') }}" class="nx-ad-pill nx-ad-pill--warn">{{ $latestVersion }} klar</a>
                    @else<span class="nx-ad-pill nx-ad-pill--good">Opdateret</span>
                    @endif
                </div>
                <div class="nx-ad-shortcuts">
                    @if($user->root_admin || $user->hasPermission('servers.view'))<a href="{{ route('admin.servers') }}"><i class="fa fa-server" aria-hidden="true"></i> Servere</a>@endif
                    @if($canUsers)<a href="{{ route('admin.users') }}"><i class="fa fa-users" aria-hidden="true"></i> Brugere</a>@endif
                    @if($user->root_admin || $user->hasPermission('servers.view'))<a href="{{ route('admin.sftp-servers') }}"><i class="fa fa-folder-open" aria-hidden="true"></i> SFTP</a>@endif
                    @if($canBilling)<a href="{{ route('admin.operations') }}"><i class="fa fa-heartbeat" aria-hidden="true"></i> Operations</a>@endif
                    @if($user->root_admin)<a href="{{ route('admin.updates') }}"><i class="fa fa-cloud-download" aria-hidden="true"></i> Update Center</a>@endif
                    @if($user->root_admin)<a href="{{ route('admin.settings.themes') }}"><i class="fa fa-paint-brush" aria-hidden="true"></i> Temaer</a>@endif
                </div>
            </div>
        </section>
    </div>
</div>
@endsection
