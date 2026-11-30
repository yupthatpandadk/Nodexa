@extends('layouts.admin')
@section('title', 'CFX EUP Keys')
@section('content-header')
@endsection
@section('content')
@php
    $available = $keys->where('status', 'available')->count();
    $assigned = $keys->where('status', 'assigned')->count();
    $activeOrders = collect($orders)->where('status', 'active')->count();
    $keyTone = ['available' => 'good', 'assigned' => 'mute', 'suspended' => 'bad'];
    $keyLabel = ['available' => 'Ledig', 'assigned' => 'Tildelt', 'suspended' => 'Suspenderet', 'reserved' => 'Reserveret'];
    $orderTone = ['active' => 'good', 'suspended' => 'bad', 'cancelled' => 'mute'];
    $orderLabel = ['active' => 'Aktiv', 'suspended' => 'Suspenderet', 'cancelled' => 'Annulleret', 'pending' => 'Afventer betaling'];
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>CFX EUP Keys</span></div>
            <h1>CFX EUP Keys</h1>
            <p>Key-pool, tildeling til kunder og månedlige abonnementer.</p>
        </div>
    </div>

    @if(session('success'))<div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>@endif

    <div class="nx-sp-kpis">
        <div @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $available === 0, 'nx-sp-kpi--good' => $available > 0])><i class="fa fa-key"></i><span><small>Ledige keys</small><strong>{{ $available }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-user"></i><span><small>Tildelt</small><strong>{{ $assigned }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-database"></i><span><small>Keys i alt</small><strong>{{ $keys->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-refresh"></i><span><small>Aktive ordrer</small><strong>{{ $activeOrders }}</strong></span></div>
    </div>

    @if($available === 0)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-exclamation-triangle"></i><p><strong>Ingen ledige keys.</strong> Tilføj en key til poolen, før du kan give eller sælge en ny.</p></div>
    @endif

    <div class="nx-st-subtabs" data-nx-tabs aria-label="EUP">
        <button type="button" data-tab="keys"><i class="fa fa-key"></i> Keys <span class="nx-st-badge">{{ $keys->count() }}</span></button>
        <button type="button" data-tab="orders"><i class="fa fa-refresh"></i> Ordrer <span class="nx-st-badge">{{ collect($orders)->count() }}</span></button>
        <button type="button" data-tab="new"><i class="fa fa-plus"></i> Ny ordre / tildeling</button>
    </div>

    <div class="nx-st-panel" id="nx-panel-keys">
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-database"></i></span><div><h2>Key-pool</h2><p>{{ $available }} ledige af {{ $keys->count() }}.</p></div></div>
                <div class="nx-st-card-body">
                    <div class="nx-op-mini">
                        @forelse($keys as $key)
                            <div>
                                <span><strong>#{{ $key->id }} · {{ $key->label ?: 'CFX EUP Key' }}</strong><small><span class="nx-st-mono">{{ substr($key->key_fingerprint, 0, 12) }}…</span>{{ $key->assigned_email ? ' · ' . $key->assigned_email : '' }}{{ $key->notes ? ' · ' . $key->notes : '' }}</small></span>
                                <span class="nx-mg-pill nx-mg-pill--{{ $keyTone[$key->status] ?? 'warn' }}">{{ $keyLabel[$key->status] ?? $key->status }}</span>
                            </div>
                        @empty
                            <div class="nx-st-empty" style="display:block"><i class="fa fa-key"></i>Ingen keys endnu. Tilføj den første.</div>
                        @endforelse
                    </div>
                </div>
            </section>
            <form method="POST" action="{{ route('admin.cfx-eup.keys.store') }}" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plus"></i></span><div><h2>Tilføj key</h2><p>Krypteres med Nodexas app-key.</p></div></div>
                <div class="nx-st-card-body" style="display:grid;gap:12px">
                    <div class="nx-st-field"><label for="eup-label">Navn <span class="nx-st-opt">valgfri</span></label><input type="text" id="eup-label" name="label" maxlength="120" placeholder="EUP Key #{{ $keys->count() + 1 }}"></div>
                    <div class="nx-st-field"><label for="eup-key">Key</label><textarea id="eup-key" name="key" rows="3" required autocomplete="off" spellcheck="false" class="nx-st-mono" style="min-height:90px" placeholder="Indsæt key her…"></textarea><p class="nx-st-hint"><i class="fa fa-lock"></i> Gemmes aldrig i klartekst.</p></div>
                    <div class="nx-st-field"><label for="eup-notes">Interne noter <span class="nx-st-opt">valgfri</span></label><textarea id="eup-notes" name="notes" rows="2" maxlength="2000" style="min-height:70px"></textarea></div>
                </div>
                <div class="nx-st-card-foot"><span></span><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Tilføj til pool</button></div>
            </form>
        </div>
    </div>

    <div class="nx-st-panel" id="nx-panel-orders" hidden>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-refresh"></i></span><div><h2>Ordrer og abonnementer</h2></div></div>
            <div class="nx-st-card-body">
                <div class="nx-op-mini">
                    @forelse($orders as $order)
                        <div>
                            <span>
                                <strong>#{{ $order->id }} · {{ $order->user_email }}</strong>
                                <small>{{ $order->description }} · key #{{ $order->eup_key_id ?: '–' }} · {{ number_format($order->monthly_price, 2, ',', '.') }} {{ $order->currency }}{{ $order->subscription_id ? '/md' : '' }} · {{ $order->invoice_number ?: 'Direkte tildeling' }}{{ $order->invoice_status ? ' (' . $order->invoice_status . ')' : '' }}</small>
                            </span>
                            <span class="nx-st-actions" style="flex-wrap:nowrap">
                                <span class="nx-mg-pill nx-mg-pill--{{ $orderTone[$order->status] ?? 'warn' }}">{{ $orderLabel[$order->status] ?? $order->status }}</span>
                                @if($order->status !== 'cancelled')
                                    <form method="POST" action="{{ route('admin.cfx-eup.orders.cancel', $order->id) }}" onsubmit="return confirm('Annullér ordren og frigiv keyen?')">@csrf @method('DELETE')<button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger">Annullér</button></form>
                                @endif
                            </span>
                        </div>
                    @empty
                        <div class="nx-st-empty" style="display:block"><i class="fa fa-refresh"></i>Ingen ordrer endnu.</div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>

    <div class="nx-st-panel" id="nx-panel-new" hidden>
        <div class="nx-st-cols nx-st-cols--even">
            <form method="POST" action="{{ route('admin.cfx-eup.orders.store') }}" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-refresh"></i></span><div><h2>Månedligt abonnement</h2><p>Med faktura hver måned.</p></div></div>
                <div class="nx-st-card-body" style="display:grid;gap:12px">
                    <div class="nx-st-field"><label>Kunde</label><select name="user_id" required>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->email }}{{ $user->name ? ' · ' . $user->name : '' }}</option>@endforeach</select></div>
                    <div class="nx-st-field"><label>Key</label><select name="eup_key_id"><option value="">Vælg automatisk første ledige</option>@foreach($availableKeys as $key)<option value="{{ $key->id }}">#{{ $key->id }} · {{ $key->label ?: 'CFX EUP Key' }}</option>@endforeach</select></div>
                    <div class="nx-st-grid">
                        <div class="nx-st-field"><label>Pris pr. måned</label><input type="number" name="monthly_price" step="0.01" min="0.01" value="99.00" required></div>
                        <div class="nx-st-field"><label>Valuta</label><input type="text" name="currency" value="DKK" maxlength="3" required></div>
                    </div>
                    <div class="nx-st-field"><label>Navn på ydelsen</label><input type="text" name="description" value="CFX EUP Key" required maxlength="180"></div>
                    <p class="nx-st-hint" style="margin:0"><i class="fa fa-info-circle"></i> Keyen reserveres med det samme, og første faktura laves automatisk. Kunden ser først keyen, når fakturaen er betalt.</p>
                </div>
                <div class="nx-st-card-foot"><span></span><button class="nx-st-btn nx-st-btn--primary" @disabled($available === 0)><i class="fa fa-shopping-cart"></i> Opret ordre + faktura</button></div>
            </form>
            <form method="POST" action="{{ route('admin.cfx-eup.assign') }}" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-gift"></i></span><div><h2>Giv en key</h2><p>Gratis, uden abonnement.</p></div></div>
                <div class="nx-st-card-body" style="display:grid;gap:12px">
                    <div class="nx-st-field"><label>Kunde</label><select name="user_id" required>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->email }}{{ $user->name ? ' · ' . $user->name : '' }}</option>@endforeach</select></div>
                    <div class="nx-st-field"><label>Key</label><select name="eup_key_id" required @disabled($availableKeys->isEmpty())>@forelse($availableKeys as $key)<option value="{{ $key->id }}">#{{ $key->id }} · {{ $key->label ?: 'CFX EUP Key' }}</option>@empty<option value="">Ingen ledige keys</option>@endforelse</select></div>
                    <div class="nx-st-field"><label>Navn på ydelsen</label><input type="text" name="description" value="CFX EUP Key" required maxlength="180"></div>
                </div>
                <div class="nx-st-card-foot"><span></span><button class="nx-st-btn nx-st-btn--primary" @disabled($availableKeys->isEmpty())><i class="fa fa-gift"></i> Giv key</button></div>
            </form>
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
@endsection
