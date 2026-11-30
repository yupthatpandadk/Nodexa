@extends('layouts.admin')
@section('title', 'Nodexa Wallet')
@section('content-header')
@endsection
@section('content')
@php
    $dkk = fn ($cents) => number_format($cents / 100, 2, ',', '.');
    $types = ['refund_credit' => ['Refundering', 'undo'], 'wallet_payment' => ['Betaling', 'shopping-cart'], 'admin_credit' => ['Manuel kredit', 'plus-circle'], 'wallet_hold' => ['Reservation', 'lock'], 'wallet_release' => ['Frigivet', 'unlock']];
    $totalBalance = collect($wallets)->sum('balance_cents');
    $allowVps = old('allow_vps', $walletAllowsVps ? '1' : '0');
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Wallet & Kredit</span></div>
            <h1>Wallet & Kredit</h1>
            <p>Kundernes kreditsaldo, manuelle tilgodehavender og historik.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.operations') }}#billing"><i class="fa fa-credit-card"></i> Fakturering</a>
    </div>

    @if(session('success'))<div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>@endif

    <div class="nx-sp-kpis">
        <div class="nx-db-kpi"><i class="fa fa-money"></i><span><small>Samlet saldo</small><strong>{{ $dkk($totalBalance) }} kr</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-users"></i><span><small>Wallets</small><strong>{{ collect($wallets)->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-exchange"></i><span><small>Transaktioner</small><strong>{{ collect($transactions)->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-sliders"></i><span><small>Kan betale</small><strong>{{ $walletAllowsVps ? 'Spil + VPS' : 'Kun spil' }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-history"></i></span><div><h2>Transaktioner</h2><p>De seneste 100.</p></div></div>
                <div class="nx-st-card-body">
                    @if(collect($transactions)->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-exchange"></i>Ingen transaktioner endnu.</div>
                    @else
                        <div class="nx-st-toolbar"><div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-wl-search" placeholder="Søg på kunde, ordre eller årsag" autocomplete="off"></div></div>
                        <div class="nx-wl-list" id="nx-wl-list">
                            @foreach($transactions as $transaction)
                                @php [$label, $icon] = $types[$transaction->type] ?? [$transaction->type, 'circle-o']; $in = $transaction->amount_cents >= 0; @endphp
                                <div class="nx-wl-tx" data-search="{{ mb_strtolower($transaction->email . ' #' . $transaction->user_id . ' ' . $transaction->checkout_number . ' ' . $transaction->description . ' ' . $label) }}">
                                    <span @class(['nx-wl-ico', 'is-in' => $in, 'is-out' => !$in])><i class="fa fa-{{ $icon }}"></i></span>
                                    <span class="nx-wl-main">
                                        <strong>{{ $label }} <small>· {{ $transaction->email ?: '#' . $transaction->user_id }}</small></strong>
                                        <small>{{ $transaction->description ?: '–' }}</small>
                                        <span class="nx-wl-refs">
                                            @foreach($vpsItems->get($transaction->checkout_id, []) as $vpsItem)
                                                @if($vpsItem->reference_id)<span class="nx-st-badge">VPS #{{ $vpsItem->reference_id }}</span>@endif
                                            @endforeach
                                            @if($transaction->checkout_id)<a href="{{ route('admin.operations') }}#checkout-{{ $transaction->checkout_id }}" class="nx-st-badge nx-st-badge--accent">{{ $transaction->checkout_number }}</a>@endif
                                            <span class="nx-wl-time" title="{{ $transaction->created_at }}">{{ \Carbon\Carbon::parse($transaction->created_at)->locale('da')->diffForHumans() }}</span>
                                        </span>
                                    </span>
                                    <strong @class(['nx-wl-amt', 'is-in' => $in, 'is-out' => !$in])>{{ $transaction->amount_cents > 0 ? '+' : '' }}{{ $dkk($transaction->amount_cents) }} kr</strong>
                                </div>
                            @endforeach
                        </div>
                        <div class="nx-st-empty" id="nx-wl-none" hidden style="margin-top:10px"><i class="fa fa-search"></i>Ingen transaktioner matcher.</div>
                    @endif
                </div>
            </section>

            <form method="POST" action="{{ route('admin.wallet.settings') }}" class="nx-st-card" data-nx-dirty>
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-sliders"></i></span><div><h2>Hvad må Wallet betale?</h2><p>Kontrolleres på serveren, også for blandede kurve og ubetalte ordrer.</p></div></div>
                <div class="nx-st-card-body">
                    <div class="nx-wl-options">
                        <label class="nx-st-pick"><input type="radio" name="allow_vps" value="1" @checked($allowVps === '1')>
                            <div class="nx-st-pick-card"><div class="nx-st-pick-meta" style="margin-top:4px"><strong><i class="fa fa-cubes"></i> Spil + VPS</strong><span class="nx-st-pick-check"><i class="fa fa-check"></i></span></div><p class="nx-st-pick-desc">Kredit kan bruges til både gameservere og VPS-hosting.</p></div></label>
                        <label class="nx-st-pick"><input type="radio" name="allow_vps" value="0" @checked($allowVps === '0')>
                            <div class="nx-st-pick-card"><div class="nx-st-pick-meta" style="margin-top:4px"><strong><i class="fa fa-gamepad"></i> Kun gameservere</strong><span class="nx-st-pick-check"><i class="fa fa-check"></i></span></div><p class="nx-st-pick-desc">VPS-delen af en ordre betales altid med Stripe.</p></div></label>
                    </div>
                    <p class="nx-st-hint">Eksisterende saldi og allerede reserverede beløb påvirkes ikke.</p>
                </div>
                <div class="nx-st-card-foot"><p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Ikke gemt">Gemt</span></p><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem</button></div>
            </form>
        </div>

        <div class="nx-st-stack">
            <form method="POST" action="{{ route('admin.wallet.credit') }}" class="nx-st-card" id="nx-wl-credit">
                @csrf
                <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plus-circle"></i></span><div><h2>Tilføj kredit</h2><p>Til godkendte, manuelle tilgodehavender.</p></div></div>
                <div class="nx-st-card-body" style="display:grid;gap:12px">
                    <div class="nx-st-field"><label for="wl-email">Kundens e-mail</label><div class="nx-st-input-icon"><i class="fa fa-envelope-o"></i><input id="wl-email" name="email" type="email" value="{{ old('email') }}" placeholder="kunde@eksempel.dk"></div></div>
                    <div class="nx-st-field"><label for="wl-uid">eller kunde-ID</label><input id="wl-uid" name="user_id" type="number" min="1" value="{{ old('user_id') }}" placeholder="fx 24"><p class="nx-st-hint">Udfyld mindst ét. Begge skal passe til samme konto.</p></div>
                    <div class="nx-st-field"><label for="wl-amount">Beløb</label><div class="nx-wl-amount"><input id="wl-amount" name="amount" type="text" inputmode="decimal" required placeholder="69,00" value="{{ old('amount') }}"><span>DKK</span></div></div>
                    <div class="nx-st-field"><label for="wl-reason">Årsag <span class="nx-st-opt">gemmes i historikken</span></label><textarea id="wl-reason" name="reason" rows="3" maxlength="500" required style="min-height:80px">{{ old('reason') }}</textarea></div>
                    <div class="nx-st-alert nx-st-alert--warn" style="margin:0"><i class="fa fa-info-circle"></i><p>Kredit er <strong>ikke</strong> en Stripe-refundering. Pengene bliver i Nodexa som saldo.</p></div>
                </div>
                <div class="nx-st-card-foot"><span></span><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Tilføj kredit</button></div>
            </form>

            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-users"></i></span><div><h2>Saldi</h2></div><span class="nx-st-badge">{{ collect($wallets)->count() }}</span></div>
                <div class="nx-st-card-body">
                    <div class="nx-op-mini">
                        @forelse($wallets as $wallet)
                            <div><span><strong>{{ $wallet->email ?: $wallet->username }}</strong><small>#{{ $wallet->user_id }} · opdateret {{ \Carbon\Carbon::parse($wallet->updated_at)->locale('da')->diffForHumans() }}</small></span><span class="nx-st-badge nx-st-badge--accent" style="white-space:nowrap">{{ $dkk($wallet->balance_cents) }} kr</span></div>
                        @empty
                            <div class="nx-st-empty" style="display:block"><i class="fa fa-money"></i>Ingen wallets endnu.</div>
                        @endforelse
                    </div>
                </div>
            </section>

            <div class="nx-st-alert nx-st-alert--info" style="margin:0"><i class="fa fa-undo"></i><p><strong>Refusion af en fejlet ordre?</strong> Brug <a href="{{ route('admin.operations') }}#billing">Operations → Fakturering</a>. Tjek først, at intet er leveret, og at kunden har sagt ja.</p></div>
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    (function () {
        var s = document.getElementById('nx-wl-search'); if (s) s.addEventListener('input', function () {
            var t = s.value.trim().toLowerCase(), n = 0;
            document.querySelectorAll('#nx-wl-list .nx-wl-tx').forEach(function (r) { var on = !t || r.getAttribute('data-search').indexOf(t) !== -1; r.hidden = !on; if (on) n++; });
            document.getElementById('nx-wl-none').hidden = n > 0;
        });
        var form = document.getElementById('nx-wl-credit');
        form.addEventListener('submit', function (e) {
            var who = form.email.value || ('#' + form.user_id.value);
            if (!confirm('Tilføj ' + form.amount.value + ' kr til ' + who + '?')) e.preventDefault();
        });
    })();
    </script>
@endsection
