@extends('layouts.admin')
@section('title', 'Storefront & Billing')
@section('content-header')
@endsection
@section('content')
@php
    $orderLabel = ['awaiting_payment' => 'Afventer betaling', 'paid' => 'Betalt', 'active' => 'Aktiv', 'cancelled' => 'Annulleret', 'refunded' => 'Refunderet', 'failed' => 'Fejlet'];
    $orderTone = ['awaiting_payment' => 'warn', 'paid' => 'good', 'active' => 'good', 'failed' => 'bad'];
    $saleOn = $globalSale->enabled && $globalSale->percent > 0;
    $gb = fn ($mb) => $mb >= 1024 ? rtrim(rtrim(number_format($mb / 1024, 1, ',', '.'), '0'), ',') . ' GB' : $mb . ' MB';
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Storefront & Billing</span></div>
            <h1>Storefront & Billing</h1>
            <p>Serverprodukter, ordrer, rabatter og betaling.</p>
        </div>
        <div class="nx-st-actions">
            <a class="nx-st-btn" href="{{ route('admin.store.egg-packages') }}"><i class="fa fa-cubes"></i> Egg-pakker</a>
            <a class="nx-st-btn" href="{{ route('admin.settings.themes') }}"><i class="fa fa-paint-brush"></i> Forside-tema</a>
            <a class="nx-st-btn nx-st-btn--primary" href="{{ route('store.index') }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Åbn butik</a>
        </div>
    </div>

    @if(session('success'))<div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>@endif

    <div class="nx-sp-kpis">
        <a href="#products" data-goto="products" class="nx-db-kpi"><i class="fa fa-cubes"></i><span><small>Produkter aktive</small><strong>{{ $products->where('enabled', true)->count() }}/{{ $products->count() }}</strong></span></a>
        <a href="#orders" data-goto="orders" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $orders->where('status', 'awaiting_payment')->count() > 0])><i class="fa fa-clock-o"></i><span><small>Afventer betaling</small><strong>{{ $orders->where('status', 'awaiting_payment')->count() }}</strong></span></a>
        <a href="#orders" data-goto="orders" class="nx-db-kpi"><i class="fa fa-check"></i><span><small>Aktive ordrer</small><strong>{{ $orders->where('status', 'active')->count() }}</strong></span></a>
        <a href="#payments" data-goto="payments" @class(['nx-db-kpi', 'nx-sp-kpi--good' => $stripeSettings->enabled, 'nx-sp-kpi--bad' => !$stripeSettings->enabled])><i class="fa fa-credit-card"></i><span><small>Stripe</small><strong>{{ $stripeSettings->enabled ? 'Aktiv' : 'Slået fra' }}</strong></span></a>
    </div>

    @if($saleOn)
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-percent"></i><p><strong>{{ $globalSale->label ?: 'Udsalg' }}: {{ number_format($globalSale->percent, 0, ',', '.') }} % på alt</strong> i {{ $globalSale->duration_months }} {{ $globalSale->duration_months == 1 ? 'måned' : 'måneder' }}. <a href="#discounts" data-goto="discounts">Redigér</a></p></div>
    @endif

    <div class="nx-st-subtabs" data-nx-tabs aria-label="Butik">
        <button type="button" data-tab="products"><i class="fa fa-cubes"></i> Produkter</button>
        <button type="button" data-tab="orders"><i class="fa fa-shopping-cart"></i> Ordrer <span class="nx-st-badge">{{ $orders->count() }}</span></button>
        <button type="button" data-tab="discounts"><i class="fa fa-percent"></i> Rabatter</button>
        <button type="button" data-tab="payments"><i class="fa fa-credit-card"></i> Betaling</button>
    </div>

    {{-- PRODUCTS --}}
    <div class="nx-st-panel" id="nx-panel-products">
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cubes"></i></span><div><h2>Serverprodukter</h2><p>Det kunderne kan bestille i butikken.</p></div></div>
            <div class="nx-st-card-body">
                <div class="nx-op-mini">
                    @forelse($products as $p)
                        <div @class(['nx-sf-prod', 'is-off' => !$p->enabled])>
                            <span>
                                <strong>{{ $p->name }} @if($p->featured)<i class="fa fa-star" style="color:#facc15" title="Fremhævet"></i>@endif</strong>
                                <small>{{ $p->game }} · {{ $gb($p->memory) }} RAM · {{ $p->cpu }} % CPU · {{ $gb($p->disk) }} disk</small>
                            </span>
                            <span class="nx-st-actions" style="flex-wrap:nowrap">
                                <span class="nx-st-badge nx-st-badge--accent" style="white-space:nowrap">{{ number_format((float) $p->price_monthly, 2, ',', '.') }} kr/md</span>
                                <form method="POST" action="{{ route('admin.store.products.update', ['product' => $p->id]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="enabled" value="{{ $p->enabled ? 0 : 1 }}">
                                    <input type="hidden" name="featured" value="{{ $p->featured ? 1 : 0 }}">
                                    <button class="nx-sf-toggle {{ $p->enabled ? 'is-on' : '' }}" title="{{ $p->enabled ? 'Aktiv – tryk for at skjule' : 'Skjult – tryk for at aktivere' }}" aria-label="{{ $p->enabled ? 'Skjul' : 'Aktivér' }} {{ $p->name }}"><span></span></button>
                                </form>
                            </span>
                        </div>
                    @empty
                        <div class="nx-st-empty" style="display:block"><i class="fa fa-cubes"></i>Ingen produkter endnu. Opret et nedenfor, eller brug Egg-pakker.</div>
                    @endforelse
                </div>
            </div>
        </section>

        <details class="nx-st-card nx-sp-dept" style="margin-top:18px" @if($products->isEmpty()) open @endif>
            <summary><span class="nx-st-card-icon"><i class="fa fa-plus"></i></span><span><strong>Nyt serverprodukt</strong><small>Eller brug Egg-pakker til færdige Minecraft-pakker</small></span><i class="fa fa-angle-down nx-sp-chev"></i></summary>
            <form method="POST" action="{{ route('admin.store.products.store') }}">
                @csrf
                <div class="nx-st-card-body">
                    <div class="nx-st-grid" style="grid-template-columns:repeat(3,minmax(0,1fr))">
                        <div class="nx-st-field"><label>Navn</label><input type="text" name="name" required placeholder="Minecraft Iron"></div>
                        <div class="nx-st-field"><label>Spil / kategori</label><input type="text" name="game" required placeholder="Minecraft"></div>
                        <div class="nx-st-field"><label>Pris pr. måned <span class="nx-st-opt">DKK</span></label><input type="number" step=".01" name="price_monthly" required></div>
                        <div class="nx-st-field"><label>RAM <span class="nx-st-opt">MB</span></label><input type="number" name="memory" required placeholder="4096"></div>
                        <div class="nx-st-field"><label>Disk <span class="nx-st-opt">MB</span></label><input type="number" name="disk" required placeholder="20480"></div>
                        <div class="nx-st-field"><label>CPU <span class="nx-st-opt">%</span></label><input type="number" name="cpu" required placeholder="150"></div>
                        <div class="nx-st-field"><label>Databaser</label><input type="number" name="databases" required value="1"></div>
                        <div class="nx-st-field"><label>Backups</label><input type="number" name="backups" required value="2"></div>
                        <div class="nx-st-field"><label>Porte</label><input type="number" name="allocations" required value="1"></div>
                        <div class="nx-st-field" style="grid-column:1/-1"><label>Egg</label><select name="egg_id">@foreach($eggs as $egg)<option value="{{ $egg->id }}">{{ $egg->name }} (#{{ $egg->id }})</option>@endforeach</select></div>
                        <div class="nx-st-field" style="grid-column:1/-1"><label>Beskrivelse <span class="nx-st-opt">valgfri</span></label><textarea name="description" rows="2" style="min-height:70px"></textarea></div>
                    </div>
                </div>
                <div class="nx-st-card-foot">
                    <span class="nx-st-actions"><label class="nx-st-chip"><input type="checkbox" name="enabled" value="1" checked><span><i class="fa fa-eye"></i> Aktiv</span></label><label class="nx-st-chip"><input type="checkbox" name="featured" value="1"><span><i class="fa fa-star"></i> Fremhævet</span></label></span>
                    <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-plus"></i> Opret produkt</button>
                </div>
            </form>
        </details>
    </div>

    {{-- ORDERS --}}
    <div class="nx-st-panel" id="nx-panel-orders" hidden>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-shopping-cart"></i></span><div><h2>Ordrer og levering</h2><p>"Betalt" opretter serveren automatisk.</p></div></div>
            <div class="nx-st-card-body">
                <div class="nx-fx-services">
                    @forelse($orders as $o)
                        <article class="nx-fx-svc">
                            <div class="nx-fx-svc-main">
                                <span class="nx-mg-icon"><span class="nx-mg-dot is-{{ ($orderTone[$o->status] ?? '') === 'good' ? 'ok' : (($orderTone[$o->status] ?? '') === 'warn' ? 'warn' : '') }}"></span></span>
                                <span><strong>#{{ $o->id }} · {{ $o->product->name ?? '–' }}</strong><small>{{ $o->user->email ?? '–' }}@if($o->server_name) · {{ $o->server_name }}@endif</small></span>
                            </div>
                            <div class="nx-fx-svc-facts">
                                <span class="nx-mg-pill nx-mg-pill--{{ $orderTone[$o->status] ?? 'mute' }}">{{ $orderLabel[$o->status] ?? str_replace('_', ' ', $o->status) }}</span>
                                <span class="nx-st-badge">{{ number_format((float) $o->amount, 2, ',', '.') }} {{ $o->currency }}</span>
                                @if($o->server)<a class="nx-st-badge nx-st-badge--accent" href="{{ route('admin.servers.view', $o->server) }}" style="text-decoration:none"><i class="fa fa-gamepad"></i> Server #{{ $o->server->id }}</a>@endif
                            </div>
                            <div class="nx-fx-svc-actions">
                                @if(!$o->hidden_from_client)
                                    <form method="POST" action="{{ route('admin.store.orders.status', ['order' => $o->id]) }}" class="nx-fx-action">
                                        @csrf
                                        @method('PATCH')
                                        <select name="status" aria-label="Skift status" onchange="if(this.value&&confirm('Skift status for ordre #{{ $o->id }} til \''+this.options[this.selectedIndex].text+'\'?'))this.form.submit();else this.value='';">
                                            <option value="">Skift status…</option>
                                            @foreach(['awaiting_payment' => 'Afventer betaling', 'paid' => 'Betalt + opret server', 'active' => 'Aktiv', 'cancelled' => 'Annulleret', 'refunded' => 'Refunderet'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                        </select>
                                    </form>
                                @else
                                    <span class="nx-st-badge">Arkiveret</span>
                                @endif
                                @if(in_array($o->status, ['awaiting_payment', 'failed'], true) && !$o->paid_at && !$o->server_id && !$o->payment_reference)
                                    <form method="POST" action="{{ route('admin.store.orders.remove', ['order' => $o->id]) }}" onsubmit="return confirm('Annullér og fjern den ubetalte ordre fra kundens oversigt?');">@csrf @method('DELETE')<button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger" type="submit">Slet ubetalt</button></form>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="nx-st-empty"><i class="fa fa-shopping-cart"></i>Ingen ordrer endnu.</div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>

    {{-- DISCOUNTS --}}
    <div class="nx-st-panel" id="nx-panel-discounts" hidden>
        <div class="nx-st-cols nx-st-cols--even">
            <form method="POST" action="{{ route('admin.store.sale') }}" class="nx-st-card" data-nx-dirty>
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-percent"></i></span><div><h2>Udsalg på alt</h2><p>Gælder nye køb af gameservere og VPS.</p></div><span class="nx-mg-pill nx-mg-pill--{{ $saleOn ? 'good' : 'mute' }}">{{ $saleOn ? number_format($globalSale->percent, 0, ',', '.') . ' % aktiv' : 'Slået fra' }}</span></div>
                <div class="nx-st-card-body" style="display:grid;gap:12px">
                    <label class="nx-st-switch"><span><strong>Udsalg aktivt</strong></span><input type="checkbox" name="enabled" value="1" @checked($globalSale->enabled)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    <div class="nx-st-field"><label>Navn</label><input type="text" name="label" maxlength="120" value="{{ $globalSale->label }}" placeholder="Black Friday"></div>
                    <div class="nx-st-grid">
                        <div class="nx-st-field"><label>Rabat <span class="nx-st-opt">%</span></label><input type="number" name="percent" min="0" max="100" step=".01" value="{{ $globalSale->percent }}" required></div>
                        <div class="nx-st-field"><label>Varighed <span class="nx-st-opt">måneder</span></label><input type="number" name="duration_months" min="1" max="120" value="{{ $globalSale->duration_months }}" required></div>
                    </div>
                    <p class="nx-st-hint" style="margin:0">Eksisterende abonnementer ændres ikke. Rabatkoder trækkes fra den nedsatte pris.</p>
                </div>
                <div class="nx-st-card-foot"><p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Ikke gemt">Gemt</span></p><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem udsalg</button></div>
            </form>

            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-ticket"></i></span><div><h2>Rabatkoder</h2></div><span class="nx-st-badge">{{ collect($coupons)->count() }}</span></div>
                <div class="nx-st-card-body">
                    <div class="nx-op-mini">
                        @forelse($coupons as $c)
                            <div><span><strong class="nx-st-mono">{{ $c->code }}</strong><small>{{ $c->duration_months ?? 1 }} mdr. · brugt {{ $c->uses }}{{ $c->max_uses ? '/' . $c->max_uses : '' }}</small></span><span class="nx-st-badge nx-st-badge--accent">-{{ $c->type === 'percent' ? rtrim(rtrim(number_format((float) $c->value, 2, ',', '.'), '0'), ',') . ' %' : number_format((float) $c->value, 2, ',', '.') . ' kr' }}</span></div>
                        @empty
                            <div class="nx-st-empty" style="display:block"><i class="fa fa-ticket"></i>Ingen rabatkoder endnu.</div>
                        @endforelse
                    </div>
                    <details style="margin-top:14px" @if(collect($coupons)->isEmpty()) open @endif>
                        <summary class="nx-st-btn nx-st-btn--sm" style="list-style:none;display:inline-flex"><i class="fa fa-plus"></i> Ny rabatkode</summary>
                        <form method="POST" action="{{ route('admin.store.coupons.store') }}" style="margin-top:12px;display:grid;gap:12px">
                            @csrf
                            <div class="nx-st-field"><label>Kode</label><input type="text" name="code" required placeholder="WELCOME20" class="nx-st-mono" style="text-transform:uppercase"></div>
                            <div class="nx-st-grid">
                                <div class="nx-st-field"><label>Type</label><select name="type"><option value="percent">Procent</option><option value="fixed">Fast beløb (DKK)</option></select></div>
                                <div class="nx-st-field"><label>Værdi</label><input type="number" step=".01" name="value" required></div>
                                <div class="nx-st-field"><label>Varighed <span class="nx-st-opt">måneder</span></label><input type="number" name="duration_months" min="1" max="120" value="1" required></div>
                                <div class="nx-st-field"><label>Maks. brug <span class="nx-st-opt">valgfri</span></label><input type="number" name="max_uses"></div>
                                <div class="nx-st-field nx-st-span"><label>Udløber <span class="nx-st-opt">valgfri</span></label><input type="datetime-local" name="expires_at"></div>
                            </div>
                            <p class="nx-st-hint" style="margin:0">Måned 1 er første betaling. 3 betyder rabat på måned 1, 2 og 3.</p>
                            <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm" style="justify-self:end"><i class="fa fa-plus"></i> Opret kode</button>
                        </form>
                    </details>
                </div>
            </section>
        </div>
    </div>

    {{-- PAYMENTS --}}
    <div class="nx-st-panel" id="nx-panel-payments" hidden>
        <div class="nx-st-cols">
            <form method="POST" action="{{ route('admin.store.stripe.settings') }}" class="nx-st-card" data-nx-dirty>
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cc-stripe"></i></span><div><h2>Stripe</h2><p>Kortbetaling via Stripe Checkout.</p></div><span class="nx-mg-pill nx-mg-pill--{{ $stripeSettings->enabled ? 'good' : 'mute' }}">{{ $stripeSettings->enabled ? 'Aktiv' : 'Slået fra' }}</span></div>
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <label class="nx-st-switch"><span><strong>Stripe Checkout aktiv</strong></span><input type="checkbox" name="enabled" value="1" @checked($stripeSettings->enabled)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    <div class="nx-st-field"><label for="sp-sk">Secret key</label><div class="nx-st-secret"><input id="sp-sk" type="password" name="secret_key" autocomplete="new-password" placeholder="{{ $stripeSettings->has_secret_key ? 'Gemt · tomt = behold' : 'sk_live_… eller sk_test_…' }}"><button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="sp-sk" aria-label="Vis eller skjul"><i class="fa fa-eye"></i></button></div><p class="nx-st-hint"><i class="fa fa-lock"></i> Gemmes krypteret og vises aldrig igen.</p></div>
                    <div class="nx-st-field"><label for="sp-wh">Webhook secret</label><div class="nx-st-secret"><input id="sp-wh" type="password" name="webhook_secret" autocomplete="new-password" placeholder="{{ $stripeSettings->has_webhook_secret ? 'Gemt · tomt = behold' : 'whsec_…' }}"><button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="sp-wh" aria-label="Vis eller skjul"><i class="fa fa-eye"></i></button></div></div>
                </div>
                <div class="nx-st-card-foot"><p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Ikke gemt">Gemt</span></p><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem Stripe</button></div>
            </form>
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-link"></i></span><div><h2>Webhook</h2><p>Opsæt i Stripe Dashboard.</p></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:10px">
                        <div class="nx-ec-cli" style="display:flex;align-items:center;gap:8px;padding:8px 8px 8px 12px;border-radius:10px;background:#050506;border:1px solid var(--st-line)"><code style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;border:0;background:none;padding:0;color:#e4e4e7">{{ route('stripe.webhook') }}</code><button type="button" class="nx-st-btn nx-st-btn--sm" data-copy="{{ route('stripe.webhook') }}" aria-label="Kopiér"><i class="fa fa-clone"></i></button></div>
                        <p class="nx-st-hint" style="margin:0">Lyt til <code>checkout.session.completed</code>, <code>checkout.session.async_payment_succeeded</code> og <code>checkout.session.expired</code>.</p>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-stethoscope"></i></span><div><h2>Test</h2></div>
                        @if($stripeSettings->last_test_status)<span class="nx-mg-pill nx-mg-pill--{{ $stripeSettings->last_test_status === 'success' ? 'good' : 'bad' }}">{{ $stripeSettings->last_test_status === 'success' ? 'OK' : 'Fejl' }}</span>@endif</div>
                    <div class="nx-st-card-body">
                        <form method="POST" action="{{ route('admin.store.stripe.test') }}">@csrf<button class="nx-st-btn" style="width:100%"><i class="fa fa-plug"></i> Test forbindelse</button></form>
                        @if($stripeSettings->last_tested_at)<p class="nx-st-hint">Testet {{ $stripeSettings->last_tested_at }}@if($stripeSettings->last_test_message) · {{ $stripeSettings->last_test_message }}@endif</p>@endif
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    @include('partials.admin.manage-copy')
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-goto]').forEach(function (a) {
            a.addEventListener('click', function (e) { var t = document.querySelector('[data-nx-tabs] [data-tab="' + a.getAttribute('data-goto') + '"]'); if (t) { e.preventDefault(); t.click(); } });
        });
    });
    </script>
@endsection
