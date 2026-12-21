@extends('store.client.layout')

@section('client_title', 'Fakturering')
@section('client_section', 'billing')
@section('client_crumbs')<span>Fakturering</span>@endsection

@php
    $QS = \Pterodactyl\Services\Nodexa\QuoteService::class;
    $money = fn ($v, $c = 'DKK') => number_format((float) $v, 2, ',', '.') . ($c === 'DKK' || !$c ? ' kr.' : ' ' . $c);
    $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->locale('da')->isoFormat('D. MMM YYYY') : '–';
    $open = $invoices->whereIn('status', ['unpaid', 'overdue']);
    $live = $subscriptions->whereIn('status', ['active', 'cancel_pending']);
    // Monthly cost: every live subscription converted to a month.
    $monthly = $subscriptions->where('status', 'active')->sum(fn ($s) => (float) $s->amount / $QS::intervalMonths($s->interval));
    $next = $subscriptions->where('status', 'active')->filter(fn ($s) => $s->next_invoice_at)->sortBy('next_invoice_at')->first();
    $txLabel = fn ($type) => match ($type) {
        'admin_credit' => 'Kredit tilføjet',
        'refund_credit' => 'Refundering til kredit',
        'wallet_hold' => 'Kredit reserveret',
        'wallet_release' => 'Reservation frigivet',
        'wallet_payment' => 'Betalt med kredit',
        default => 'Kredit',
    };
    $orderStatus = ['awaiting_payment' => ['Afventer betaling', 'warn'], 'paid' => ['Betalt', 'good'], 'completed' => ['Gennemført', 'good'], 'provisioned' => ['Leveret', 'good'], 'failed' => ['Fejlet', 'bad'], 'cancelled' => ['Annulleret', 'mute'], 'partial' => ['Delvist leveret', 'bad'], 'active' => ['Aktiv', 'good'], 'suspended' => ['Suspenderet', 'bad']];
    $openOrders = $cartCheckouts->where('status', 'awaiting_payment')->count() + $orders->where('status', 'awaiting_payment')->count();
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'list']) På denne side</h2>
        <ul class="nw-actions">
            <li><a href="#abonnementer">@include('store.client.dashboard.icon', ['icon' => 'server']) Abonnementer</a></li>
            <li><a href="#fakturaer">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Fakturaer</a></li>
            <li><a href="#kredit">@include('store.client.dashboard.icon', ['icon' => 'wallet']) Kredit</a></li>
            <li><a href="#ordrer">@include('store.client.dashboard.icon', ['icon' => 'card']) Ordrer</a></li>
        </ul>
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Fakturering</h1>
            <p>Abonnementer, fakturaer, kredit og ordrer samlet ét sted.</p>
        </div>
    </div>

    <div class="nw-kpis">
        <a class="nw-kpi {{ $open->isNotEmpty() ? 'is-alert' : '' }}" href="{{ route('store.client.invoices', $open->isNotEmpty() ? ['status' => 'unpaid'] : []) }}">
            <span>Til betaling</span>
            <strong>{{ $money($open->sum('total')) }}</strong>
            <small>{{ $open->isEmpty() ? 'Alt er betalt' : $open->count() . ($open->count() === 1 ? ' faktura' : ' fakturaer') }}</small>
        </a>
        <a class="nw-kpi" href="#kredit">
            <span>Kredit</span>
            <strong>{{ $money($balanceCents / 100) }}</strong>
            <small>Bruges ved køb og fakturaer</small>
        </a>
        <a class="nw-kpi" href="#abonnementer">
            <span>Pr. måned</span>
            <strong>{{ $money($monthly) }}</strong>
            <small>{{ $live->count() }} {{ $live->count() === 1 ? 'abonnement' : 'abonnementer' }}</small>
        </a>
        <a class="nw-kpi" href="#abonnementer">
            <span>Næste faktura</span>
            <strong>{{ $next ? $date($next->next_invoice_at) : '–' }}</strong>
            <small>{{ $next ? $money($next->amount, $next->currency) . ' · ' . \Illuminate\Support\Str::limit($subscriptionLabels[$next->id] ?? 'Abonnement', 28) : 'Ingen kommende fakturaer' }}</small>
        </a>
    </div>

    <section class="nw-card" id="abonnementer">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'server']) Abonnementer</h2>
        @if($subscriptions->isEmpty())
            <p class="nd-empty">Du har ingen abonnementer endnu. Produkter med løbende betaling vises her.</p>
        @else
            <table class="nw-table">
                <thead><tr><th scope="col">Produkt</th><th scope="col">Pris</th><th scope="col">Næste faktura</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Handling</span></th></tr></thead>
                <tbody>
                @foreach($subscriptions as $s)
                    @php
                        $label = \Pterodactyl\Services\Nodexa\CustomerBranding::label($subscriptionLabels[$s->id] ?? null, 'Abonnement');
                        $link = $subscriptionLinks[$s->id] ?? null;
                    @endphp
                    <tr id="subscription-{{ $s->id }}">
                        <td>
                            @if($link)<a class="nw-rowlink" href="{{ $link }}"><strong>{{ $label }}</strong></a>@else<strong>{{ $label }}</strong>@endif
                            @if($s->status === 'active' && (int) ($s->sale_months_used ?? 0) < (int) ($s->sale_months_total ?? 0))<small class="nw-sub">Rabat aktiv</small>@endif
                        </td>
                        <td class="nw-nowrap" data-label="Pris">@if(!empty($s->free))<span class="nd-badge nd-badge-good">Gratis{{ !empty($s->free_until) ? ' til ' . $date($s->free_until) : '' }}</span>@if(!empty($s->free_until) && $s->regular_amount)<small class="nw-sub">Derefter {{ $money($s->regular_amount, $s->currency) }}{{ $QS::intervalSuffix($s->interval) }}</small>@endif @else{{ $money($s->amount, $s->currency) }}{{ $QS::intervalSuffix($s->interval) }}@endif</td>
                        <td class="nw-nowrap" data-label="Næste faktura">
                            @if($s->status === 'cancel_pending')
                                Ophører {{ $date($s->cancel_at) }}
                            @elseif($s->status === 'cancelled')
                                Afsluttet {{ $date($s->cancellation_completed_at) }}
                            @else
                                {{ $date($s->next_invoice_at) }}
                            @endif
                        </td>
                        <td data-label="Status">
                            @if($s->status === 'active')<span class="nd-badge nd-badge-good">Aktiv</span>
                            @elseif($s->status === 'cancel_pending')<span class="nd-badge nd-badge-warn">Opsagt</span>
                            @else<span class="nd-badge nd-badge-mute">{{ $s->status === 'cancelled' ? 'Afsluttet' : ucfirst(str_replace('_', ' ', $s->status)) }}</span>@endif
                        </td>
                        <td class="nw-num">
                            @if($link)
                                <a class="nw-button" href="{{ $link }}">Administrér</a>
                            @elseif($s->status === 'cancel_pending' && $s->cancel_at && \Illuminate\Support\Carbon::parse($s->cancel_at)->isFuture())
                                <form method="POST" action="{{ route('store.client.subscription.undo', $s->id) }}" onsubmit="return confirm('Fortryd opsigelsen? Abonnementet bliver igen fornyet og faktureret.');">
                                    @csrf
                                    <button class="nw-button" type="submit">Fortryd opsigelse</button>
                                </form>
                            @elseif($s->status === 'active' && $s->next_invoice_at && \Illuminate\Support\Carbon::parse($s->next_invoice_at)->isFuture())
                                <details class="nw-decline nw-cancel">
                                    <summary>Opsig</summary>
                                    <form method="POST" action="{{ route('store.client.subscription.cancel', $s->id) }}" class="nw-form" onsubmit="return confirm('Opsige ved udløbet af den betalte periode?');">
                                        @csrf
                                        <label><span>Årsag <span class="nw-dim">valgfrit</span></span><textarea name="reason" maxlength="500" rows="2"></textarea></label>
                                        <label class="nw-check"><input type="checkbox" name="confirm_cancellation" value="1" required> <span>Produktet ophører efter den betalte periode. Tidligere betalinger refunderes ikke.</span></label>
                                        <button class="nw-button nw-button-danger" type="submit">Bekræft opsigelse</button>
                                    </form>
                                </details>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="nw-note">Opsiger du et produkt, kører det til slutningen af den betalte periode, og der kommer ikke flere fakturaer.</p>
        @endif
    </section>

    <section class="nw-card" id="fakturaer">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Seneste fakturaer</h2>
        @if($invoices->isEmpty())
            <p class="nd-empty">Du har ingen fakturaer endnu.</p>
        @else
            <table class="nw-table">
                <thead><tr><th scope="col">Faktura</th><th scope="col">Dato</th><th scope="col" class="nw-num">Beløb</th><th scope="col">Status</th></tr></thead>
                <tbody>
                @foreach($invoices->take(6) as $i)
                    <tr>
                        <td><a class="nw-rowlink" href="{{ route('store.client.invoices.show', $i->id) }}"><strong class="nw-mono">{{ $i->number }}</strong></a></td>
                        <td class="nw-nowrap" data-label="Dato">{{ $date($i->created_at) }}</td>
                        <td class="nw-num" data-label="Beløb">{{ $money($i->total, $i->currency) }}</td>
                        <td data-label="Status">
                            @php $st = ['unpaid' => ['Ubetalt', 'warn'], 'overdue' => ['Forfalden', 'bad'], 'paid' => ['Betalt', 'good'], 'cancelled' => ['Annulleret', 'mute'], 'refunded' => ['Refunderet', 'mute']][$i->status] ?? [$i->status, 'mute']; @endphp
                            <span class="nd-badge nd-badge-{{ $st[1] }}">{{ $st[0] }}</span>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        <a class="nw-card-link" href="{{ route('store.client.invoices') }}">Alle fakturaer @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
    </section>

    <section class="nw-card" id="kredit">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'wallet']) Kredit</h2>
        <div class="nw-credit">
            <div>
                <span>Tilgængelig kredit</span>
                <strong>{{ $money($balanceCents / 100) }}</strong>
                <p class="nw-note" style="padding:0">{{ $walletAllowsVps ? 'Kredit bruges automatisk først, når du køber gameservere og VPS’er, og kan bruges til at betale fakturaer.' : 'Kredit kan bruges til gameservere og fakturaer, men ikke til VPS’er.' }} Support kan tilføje kredit, fx ved en refundering.</p>
            </div>
            <a class="nw-button nw-button-primary" href="{{ route('store.hosting') }}">Brug kredit</a>
        </div>
        @if($transactions->isEmpty())
            <p class="nd-empty">Du har ingen kreditposteringer endnu.</p>
        @else
            <table class="nw-table">
                <thead><tr><th scope="col">Postering</th><th scope="col">Dato</th><th scope="col" class="nw-num">Beløb</th><th scope="col" class="nw-num">Saldo</th></tr></thead>
                <tbody>
                @foreach($transactions->take(15) as $t)
                    <tr>
                        <td><strong>{{ $txLabel($t->type) }}</strong>@if($t->description)<small class="nw-sub">{{ $t->description }}</small>@endif</td>
                        <td class="nw-nowrap" data-label="Dato">{{ $date($t->created_at) }}</td>
                        <td class="nw-num" data-label="Beløb"><span class="{{ $t->amount_cents >= 0 ? 'nw-plus' : '' }}">{{ $t->amount_cents >= 0 ? '+' : '−' }}{{ $money(abs($t->amount_cents) / 100) }}</span></td>
                        <td class="nw-num" data-label="Saldo">{{ $money($t->balance_after_cents / 100) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="nw-card" id="ordrer">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'card']) Ordrer @if($openOrders)<span class="nd-badge nd-badge-warn" style="margin-left:8px">{{ $openOrders }} afventer betaling</span>@endif</h2>
        @if($cartCheckouts->isEmpty() && $orders->isEmpty())
            <p class="nd-empty">Du har ingen ordrer endnu.</p>
        @else
            <table class="nw-table">
                <thead><tr><th scope="col">Ordre</th><th scope="col">Dato</th><th scope="col" class="nw-num">Beløb</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Handling</span></th></tr></thead>
                <tbody>
                @foreach($cartCheckouts as $c)
                    @php $st = $orderStatus[$c->status] ?? [ucfirst(str_replace('_', ' ', $c->status)), 'mute']; @endphp
                    <tr>
                        <td><a class="nw-rowlink" href="{{ route('store.cart.order', $c->id) }}"><strong class="nw-mono">{{ $c->number }}</strong></a><small class="nw-sub">Samlet ordre</small></td>
                        <td class="nw-nowrap" data-label="Dato">{{ $date($c->created_at) }}</td>
                        <td class="nw-num" data-label="Beløb">{{ $money($c->total, $c->currency) }}</td>
                        <td data-label="Status"><span class="nd-badge nd-badge-{{ $st[1] }}">{{ $st[0] }}</span></td>
                        <td class="nw-num">
                            <div class="nw-row-actions">
                                <a class="nw-button {{ $c->status === 'awaiting_payment' ? 'nw-button-primary' : '' }}" href="{{ route('store.cart.order', $c->id) }}">{{ $c->status === 'awaiting_payment' ? 'Betal' : 'Vis' }}</a>
                                @if($c->status === 'awaiting_payment' && !$c->paid_at)
                                    <form method="POST" action="{{ route('store.cart.order.remove', $c->id) }}" onsubmit="return confirm('Slet denne ubetalte ordre?');">@csrf @method('DELETE')<button type="submit" class="nw-button nw-button-danger">Slet</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                @foreach($orders as $o)
                    @php $st = $orderStatus[$o->status] ?? [ucfirst(str_replace('_', ' ', $o->status)), 'mute']; @endphp
                    <tr id="ordre-{{ $o->id }}">
                        <td><strong>#{{ $o->id }} · {{ \Pterodactyl\Services\Nodexa\CustomerBranding::label($o->product?->name, 'Serverprodukt') }}</strong>@if($o->server_name)<small class="nw-sub">{{ $o->server_name }}</small>@endif</td>
                        <td class="nw-nowrap" data-label="Dato">{{ $date($o->created_at) }}</td>
                        <td class="nw-num" data-label="Beløb">{{ $money($o->amount, $o->currency) }}</td>
                        <td data-label="Status"><span class="nd-badge nd-badge-{{ $st[1] }}">{{ $st[0] }}</span></td>
                        <td class="nw-num">
                            <div class="nw-row-actions">
                                @if($o->status === 'awaiting_payment')<a class="nw-button nw-button-primary" href="{{ route('store.checkout', $o) }}">Betal</a>@endif
                                @if(in_array($o->status, ['awaiting_payment', 'failed'], true) && !$o->paid_at && !$o->payment_reference && !$o->server_id)
                                    <form method="POST" action="{{ route('store.order.remove', $o) }}" onsubmit="return confirm('Slet denne ubetalte ordre?');">@csrf @method('DELETE')<button type="submit" class="nw-button nw-button-danger">Slet</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
