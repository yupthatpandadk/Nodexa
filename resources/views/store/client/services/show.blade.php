@extends('store.client.layout')

@section('client_title', $service->name)
@section('client_section', 'services')
@section('client_crumbs')
    <a href="{{ route('store.client.services') }}">Mine services</a>
    <span>{{ $service->name }}</span>
@endsection

@php
    $money = fn ($value, $currency = 'DKK') => number_format((float) $value, 2, ',', '.') . ($currency === 'DKK' ? ' kr.' : ' ' . $currency);
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMM YYYY') : '–';
    $badge = fn ($status) => match ($status) {
        'active', 'paid' => 'nd-badge-good',
        'pending', 'cancelled', 'unpaid' => 'nd-badge-warn',
        'suspended', 'overdue' => 'nd-badge-bad',
        default => 'nd-badge-mute',
    };
    $invoiceLabels = ['unpaid' => 'Ubetalt', 'overdue' => 'Forfalden', 'paid' => 'Betalt', 'cancelled' => 'Annulleret', 'refunded' => 'Refunderet'];
    $invoiceUrl = fn ($invoice) => \Illuminate\Support\Facades\Route::has('store.client.invoices.show')
        ? route('store.client.invoices.show', $invoice->id)
        : route('store.client.billing') . '#faktura-' . $invoice->id;
    $subscription = $service->subscription;
    $canCancel = $service->owned && $subscription && $subscription->status === 'active'
        && $subscription->next_invoice_at && \Illuminate\Support\Carbon::parse($subscription->next_invoice_at)->isFuture();
    $canUndo = $service->owned && $subscription && $subscription->status === 'cancel_pending'
        && $subscription->cancel_at && \Illuminate\Support\Carbon::parse($subscription->cancel_at)->isFuture();
    $paymentLabels = ['stripe' => 'Kort (Stripe)', 'wallet' => 'Wallet-kredit', 'manual' => 'Manuel', 'bank_transfer' => 'Bankoverførsel', 'discount' => 'Rabat'];
    $ticketUrl = route('store.client.tickets.create', $service->type === 'server' && $service->owned ? ['server' => $service->id] : []);
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'overview']) Handlinger</h2>
        <ul class="nw-actions">
            <li><a href="{{ $service->manage_url }}">@include('store.client.dashboard.icon', ['icon' => $service->type === 'server' ? 'panel' : $service->icon]) {{ $service->manage_label }}</a></li>
            @if($service->can_upgrade)
                <li><a href="#opgrader">@include('store.client.dashboard.icon', ['icon' => 'plus']) Opgrader med add-ons</a></li>
            @endif
            @if($service->owned)
                <li><a href="#fakturaer">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Fakturaer</a></li>
            @endif
            <li><a href="{{ $ticketUrl }}">@include('store.client.dashboard.icon', ['icon' => 'chat']) Få hjælp til servicen</a></li>
            @if($canCancel)
                <li><a class="nw-danger" href="#opsigelse">@include('store.client.dashboard.icon', ['icon' => 'alert']) Anmod om opsigelse</a></li>
            @endif
        </ul>
    </section>
@endsection

@section('client_content')
    <section class="nw-card">
        <div class="nw-hero">
            <span class="nw-service-icon">@include('store.client.dashboard.icon', ['icon' => $service->icon])</span>
            <div>
                <h1>{{ $service->name }}</h1>
                <p>{{ $service->product }} · <span class="nd-badge {{ $badge($service->status) }}">{{ $service->status_label }}</span></p>
            </div>
            <div class="nw-hero-actions">
                <a class="nw-button nw-button-primary" href="{{ $service->manage_url }}">{{ $service->manage_label }} @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
            </div>
        </div>
    </section>

    @if($service->status === 'suspended')
        <p class="nw-flash nw-flash-bad" role="status">
            Servicen er suspenderet. Det skyldes oftest en forfalden faktura. Betal den, så genaktiveres servicen automatisk, eller kontakt support.
        </p>
    @elseif($service->cancel_at)
        <p class="nw-flash nw-flash-warn" role="status">
            Servicen er opsagt og ophører {{ $date($service->cancel_at) }}. Den virker som normalt indtil da.
        </p>
    @endif

    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'list']) Oversigt</h2>
        <dl class="nw-overview">
            <div><dt>Produkt</dt><dd>{{ $service->product }}</dd></div>
            <div><dt>Status</dt><dd>{{ $service->status_label }}</dd></div>
            <div><dt>Oprettet</dt><dd>{{ $date($service->registered_at) }}</dd></div>
            <div>
                <dt>Pris</dt>
                <dd>
                    @if(!empty($service->free))
                        <span class="nd-badge nd-badge-good">Gratis{{ $service->free_until ? ' til ' . $service->free_until : '' }}</span>
                    @elseif($service->amount !== null)
                        {{ $money($service->amount, $service->currency) }} <span class="nw-dim">· {{ $service->interval_label }}</span>
                    @elseif(!$service->owned)
                        Betales af ejeren
                    @else
                        –
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ $service->cancel_at ? 'Ophører' : 'Næste forfald' }}</dt>
                <dd>{{ $date($service->cancel_at ?? $service->next_due_at) }}</dd>
            </div>
            <div><dt>Betalingsmetode</dt><dd>{{ $paymentLabels[$service->payment_method] ?? ($service->owned ? 'Faktura' : '–') }}</dd></div>
            @if($service->address)
                <div><dt>{{ $service->type === 'server' ? 'Adresse' : 'IP-adresse' }}</dt><dd class="nw-mono">{{ $service->address }}</dd></div>
            @endif
            @if($service->internal_address ?? null)
                <div><dt>Intern adresse</dt><dd class="nw-mono"><button type="button" class="nw-copy" data-copy="{{ $service->internal_address }}" title="Kopiér" style="all:unset;cursor:pointer">{{ $service->internal_address }}</button></dd></div>
            @endif
            @if($service->node)
                <div><dt>Node</dt><dd>{{ $service->node }}</dd></div>
            @endif
        </dl>
        @if($service->limits)
            <div class="nw-limits">
                @foreach($service->limits as $label => $value)
                    <div><span>{{ $label }}</span><strong>{{ $value }}</strong></div>
                @endforeach
            </div>
        @endif
    </section>

    @if($service->internal_address ?? null)
        <section class="nw-card" id="proxy">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'server']) BungeeCord og Velocity</h2>
            <div class="nw-card-body" style="gap:10px">
                <span>Kører du en proxy på en anden af dine servere på samme node ({{ $service->node }}), så brug den interne adresse i proxyens config. Spillerne forbinder stadig til proxyens offentlige adresse.</span>
                @php
                    $proxyName = fn ($n) => preg_replace('/[^a-z0-9_-]+/', '-', mb_strtolower(trim($n))) ?: 'server';
                    $lines = collect([$service])->concat($proxyPeers)->map(fn ($s) => $proxyName($s->name) . ' = "' . $s->internal_address . '"')->implode("\n");
                @endphp
                <pre class="nw-mono" style="margin:0;padding:12px 14px;border-radius:10px;background:rgba(0,0,0,.25);white-space:pre-wrap;overflow-wrap:anywhere">[servers]
{{ $lines }}</pre>
                <div style="display:flex;gap:8px;flex-wrap:wrap"><button type="button" class="nw-button" data-copy="[servers]&#10;{{ $lines }}">Kopiér til velocity.toml</button></div>
                <small class="nw-dim">BungeeCord/Waterfall: brug adressen som <code>address</code> under <code>servers</code> i config.yml. Husk at sætte serveren i offline mode og slå forwarding til (Velocity modern forwarding eller BungeeCord ip_forward).</small>
                @if($proxyPeers->isEmpty())<small class="nw-dim">Du har ingen andre servere på {{ $service->node }}. En proxy på en anden node skal bruge den offentlige adresse.</small>@endif
            </div>
        </section>
        <script>
        document.querySelectorAll('[data-copy]').forEach(function (el) {
            el.addEventListener('click', function () {
                var text = el.getAttribute('data-copy'), label = el.textContent;
                (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () {
                    el.textContent = 'Kopieret'; setTimeout(function () { el.textContent = label; }, 1500);
                }, function () {});
            });
        });
        </script>
    @endif

    @if($upgrade && (count($upgrade['options']) || $upgrade['pending']))
        @php
            $gb = fn ($mb) => (int) $mb === 0 ? 'Ubegrænset' : rtrim(rtrim(number_format($mb / 1024, 1, ',', ''), '0'), ',') . ' GB';
            $cur = $upgrade['current'];
        @endphp
        <section class="nw-card" id="pakke">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'activity']) Skift til en større pakke</h2>
            @if($upgrade['pending'])
                <div class="nw-flash nw-flash-warn" style="margin:0 16px 16px">
                    {{ $upgrade['pending']->subject }} venter på betaling ({{ $money($upgrade['pending']->total) }}).
                    <a href="{{ route('store.client.invoices.show', $upgrade['pending']->invoice_id) }}"><strong>Betal fakturaen →</strong></a>
                </div>
            @else
                <p class="nw-note" style="padding-bottom:6px">Du har <strong>{{ $cur->name }}</strong> ({{ $gb($cur->memory) }} RAM). Vælg en større pakke. Du betaler kun forskellen for resten af den periode, du allerede har betalt for, og serveren får de nye ressourcer, så snart betalingen er gennemført.</p>
                <div class="nw-packages">
                    @foreach($upgrade['options'] as $o)
                        @php $p = $o['product']; @endphp
                        <form class="nw-package" method="POST" action="{{ route('store.client.services.upgrade', $service->id) }}" onsubmit="return window.confirm({{ \Illuminate\Support\Js::from('Opgradere til ' . $p->name . '? Du betaler ' . $money($o['now']) . ' nu, og abonnementet bliver ' . $money($o['new_amount']) . ' pr. måned.') }})">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $p->id }}">
                            <input type="hidden" name="confirm" value="1">
                            <div class="nw-package-head"><strong>{{ $p->name }}</strong><span class="nw-price">+ {{ $money($o['diff']) }} / md.</span></div>
                            <ul>
                                <li>{{ $gb($p->memory) }} RAM @if($p->memory > $cur->memory)<em>+{{ $gb($p->memory - $cur->memory) }}</em>@endif</li>
                                <li>{{ $p->cpu ? round($p->cpu / 100, 2) . ' CPU' : 'Ubegrænset CPU' }}</li>
                                <li>{{ $gb($p->disk) }} disk</li>
                            </ul>
                            <div class="nw-package-foot">
                                <small>Betal nu <strong>{{ $money($o['now']) }}</strong>@if($o['prorated']) · {{ $o['remaining_days'] }} dage @endif<br>Derefter {{ $money($o['new_amount']) }}/md.</small>
                                <button class="nw-button nw-button-primary" type="submit">Vælg</button>
                            </div>
                        </form>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if($service->can_upgrade)
        <section class="nw-card" id="opgrader">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'plus']) Opgrader med add-ons</h2>
            @if($activeAddons->isEmpty() && $addons->isEmpty())
                <p class="nw-note">Der er ingen add-ons til rådighed lige nu.</p>
            @else
                <div class="nw-addons">
                    @foreach($activeAddons as $addon)
                        <div class="nw-addon">
                            <div><strong>{{ $addon->name }}</strong><small>{{ $addon->description }}</small></div>
                            <span class="nd-badge {{ $addon->state === 'pending' ? 'nd-badge-warn' : 'nd-badge-good' }}">{{ $addon->state === 'pending' ? 'Afventer betaling' : 'Aktiv' }}</span>
                        </div>
                    @endforeach
                    @foreach($addons as $addon)
                        <form class="nw-addon" method="POST" action="{{ route('store.client.hub.addons.order') }}">
                            @csrf
                            <input type="hidden" name="server_id" value="{{ $service->id }}">
                            <input type="hidden" name="addon_id" value="{{ $addon->id }}">
                            <div><strong>{{ $addon->name }}</strong><small>{{ $addon->description }}</small></div>
                            <span class="nw-price">+ {{ $money($addon->price_monthly) }} / md.</span>
                            <button class="nw-button" type="submit">Tilføj</button>
                        </form>
                    @endforeach
                </div>
                <p class="nw-note" style="padding-top:0">Du får en faktura, når du tilføjer et add-on. Det aktiveres, så snart fakturaen er betalt, og prisen lægges oven i dit abonnement.</p>
            @endif
        </section>
    @endif

    @if($service->owned)
        <section class="nw-card" id="fakturaer">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Fakturaer</h2>
            @if($invoices->isEmpty())
                <p class="nd-empty">Der er ingen fakturaer for denne service endnu.</p>
            @else
                <table class="nw-table">
                    <thead><tr><th scope="col">Faktura</th><th scope="col">Dato</th><th scope="col">Forfald</th><th scope="col" class="nw-num">Beløb</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach($invoices as $invoice)
                            <tr>
                                <td><a class="nw-rowlink" href="{{ $invoiceUrl($invoice) }}"><strong class="nw-mono">{{ $invoice->number }}</strong></a></td>
                                <td class="nw-nowrap" data-label="Dato">{{ $date($invoice->created_at) }}</td>
                                <td class="nw-nowrap" data-label="Forfald">{{ $date($invoice->due_at) }}</td>
                                <td class="nw-num" data-label="Beløb">{{ $money($invoice->total, $invoice->currency) }}</td>
                                <td data-label="Status"><span class="nd-badge {{ $badge($invoice->status) }}">{{ $invoiceLabels[$invoice->status] ?? $invoice->status }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif

    @if($canCancel)
        <section class="nw-card" id="opsigelse">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'alert']) Anmod om opsigelse</h2>
            <form class="nw-cancel" method="POST" action="{{ route('store.client.subscription.cancel', $subscription->id) }}"
                  onsubmit="return confirm('Opsig {{ addslashes($service->name) }} ved udgangen af den betalte periode?');">
                @csrf
                <p style="margin:0">
                    Servicen kører videre til {{ $date($subscription->next_invoice_at) }}, og der kommer ikke flere fakturaer.
                    Derefter afsluttes den: gameservere suspenderes, VPS’er nedlægges, og EUP-keys deaktiveres.
                </p>
                <label for="cancel-reason">Hvorfor opsiger du? (valgfrit)</label>
                <textarea id="cancel-reason" name="reason" maxlength="500" placeholder="Hvad kunne vi have gjort bedre?"></textarea>
                <label class="nw-check">
                    <input type="checkbox" name="confirm_cancellation" value="1" required>
                    Jeg forstår, at servicen afsluttes efter den betalte periode, og at opsigelsen ikke refunderer tidligere betalinger.
                </label>
                <div><button class="nw-button nw-button-danger" type="submit">Opsig servicen</button></div>
            </form>
        </section>
    @elseif($canUndo)
        <section class="nw-card" id="opsigelse">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'alert']) Opsagt</h2>
            <form class="nw-cancel" method="POST" action="{{ route('store.client.subscription.undo', $subscription->id) }}">
                @csrf
                <p style="margin:0">Har du fortrudt? Så fortsætter servicen, og den bliver fornyet og faktureret som normalt.</p>
                <div><button class="nw-button" type="submit">Fortryd opsigelsen</button></div>
            </form>
        </section>
    @endif
@endsection
