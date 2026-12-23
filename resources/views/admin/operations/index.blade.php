@extends('layouts.admin')
@section('title', 'Operations Center')
@section('content-header')
@endsection

@section('content')
@php
    $compLabel = ['operational' => 'Kører', 'degraded' => 'Nedsat ydelse', 'partial_outage' => 'Delvist nede', 'major_outage' => 'Nede', 'maintenance' => 'Vedligehold'];
    $sevLabel = ['minor' => 'Mindre', 'major' => 'Større', 'critical' => 'Kritisk', 'maintenance' => 'Vedligehold', 'info' => 'Info'];
    $incLabel = ['investigating' => 'Undersøges', 'identified' => 'Årsag fundet', 'monitoring' => 'Overvåges', 'resolved' => 'Løst'];
    $money = fn ($v) => number_format((float) $v, 2, ',', '.');
    $issues = collect($components)->where('status', '!=', 'operational')->count();
    $activeIncidents = collect($incidents)->whereNull('resolved_at')->count();
    $unpaid = collect($invoices)->whereIn('status', ['unpaid', 'overdue'])->count();
    $partial = collect($cartCheckouts)->where('status', 'partial')->count();
    $offline = collect($health)->where('status', '!=', 'online')->count();
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp nx-op">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Operations Center</span></div>
            <h1>Operations Center</h1>
            <p>Driftsstatus, hændelser, fakturering, tilvalg og automatik samlet ét sted.</p>
        </div>
        <div class="nx-st-actions">
            <a class="nx-st-btn" href="{{ route('admin.operations.server-billing') }}"><i class="fa fa-refresh"></i> Servere uden betaling</a>
            <a class="nx-st-btn" href="{{ route('store.status') }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Statusside</a>
            <form method="POST" action="{{ route('admin.operations.automation') }}">@csrf<button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-play"></i> Kør automatik nu</button></form>
        </div>
    </div>

    @if(session('success'))<div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>@endif

    <div class="nx-sp-kpis">
        <a href="#status" data-goto="status" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $issues > 0 || $activeIncidents > 0, 'nx-sp-kpi--good' => $issues === 0 && $activeIncidents === 0])><i class="fa fa-heartbeat"></i><span><small>Driftsstatus</small><strong>{{ $issues === 0 && $activeIncidents === 0 ? 'Alt kører' : ($activeIncidents . ' hændelser · ' . $issues . ' fejl') }}</strong></span></a>
        <a href="#status" data-goto="status" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $offline > 0])><i class="fa fa-server"></i><span><small>Nodes online</small><strong>{{ collect($health)->count() - $offline }}/{{ collect($health)->count() }}</strong></span></a>
        <a href="#billing" data-goto="billing" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $unpaid > 0])><i class="fa fa-file-text-o"></i><span><small>Ubetalte fakturaer</small><strong>{{ $unpaid }}</strong></span></a>
        <a href="#billing" data-goto="billing" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $partial > 0])><i class="fa fa-exclamation-triangle"></i><span><small>Fejlede leveringer</small><strong>{{ $partial }}</strong></span></a>
    </div>

    <div class="nx-st-subtabs" data-nx-tabs aria-label="Operations">
        <button type="button" data-tab="status"><i class="fa fa-heartbeat"></i> Status & hændelser</button>
        <button type="button" data-tab="billing"><i class="fa fa-credit-card"></i> Fakturering @if($unpaid + $partial)<span class="nx-st-badge nx-st-badge--bad">{{ $unpaid + $partial }}</span>@endif</button>
        <button type="button" data-tab="growth"><i class="fa fa-puzzle-piece"></i> Tilvalg & partnere</button>
        <button type="button" data-tab="log"><i class="fa fa-history"></i> Automatik & log</button>
    </div>

    {{-- STATUS --}}
    <div class="nx-st-panel" id="nx-panel-status">
        <div class="nx-st-cols">
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-th-list"></i></span><div><h2>Komponenter</h2><p>Det kunderne ser på statussiden. Automatiske komponenter tjekkes hvert minut. Sæt status til Vedligehold for at sætte tjekket på pause.</p></div>
                        <form method="POST" action="{{ route('admin.operations.status-settings') }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf
                            <label class="nx-st-chip" title="Opret og luk hændelser automatisk ved nedbrud på over 5 minutter"><input type="checkbox" name="auto_incidents" value="1" @checked(\Pterodactyl\Services\Nodexa\StatusMonitor::autoIncidents()) onchange="this.form.submit()"><span><i class="fa fa-bullhorn"></i> Automatiske hændelser</span></label>
                            <label class="nx-st-chip" title="Vis hver node med status og oppetid på statussiden"><input type="checkbox" name="show_nodes" value="1" @checked(\Pterodactyl\Services\Nodexa\StatusMonitor::showNodes()) onchange="this.form.submit()"><span><i class="fa fa-server"></i> Vis nodes</span></label>
                        </form></div>
                    <div class="nx-st-card-body">
                        @if(collect($components)->isEmpty())
                            <div class="nx-st-empty"><i class="fa fa-th-list"></i>Ingen komponenter endnu. Tilføj fx "Panel", "DK-01" eller "Hjemmeside".</div>
                        @else
                            <div class="nx-op-components">
                                @foreach($components as $component)
                                    <form method="POST" action="{{ route('admin.operations.components.update', $component->id) }}" class="nx-op-comp">
                                        @csrf
                                        @method('PATCH')
                                        <strong><span class="nx-op-st nx-op-st--{{ $component->status }}"></span> {{ $component->name }}</strong>
                                        <select name="status" aria-label="Status for {{ $component->name }}">@foreach($compLabel as $s => $l)<option value="{{ $s }}" @selected($component->status === $s)>{{ $l }}</option>@endforeach</select>
                                        <input type="text" class="nx-op-desc" name="description" value="{{ $component->description }}" placeholder="Beskrivelse" aria-label="Beskrivelse">
                                        <select name="check_type" aria-label="Automatisk tjek for {{ $component->name }}" class="nx-op-check">@foreach(\Pterodactyl\Services\Nodexa\StatusMonitor::CHECK_TYPES as $t => $tl)<option value="{{ $t }}" @selected(($component->check_type ?? 'manual') === $t)>{{ $tl }}</option>@endforeach</select>
                                        <label class="nx-st-chip" title="Opdatér status automatisk hvert minut"><input type="checkbox" name="auto" value="1" @checked($component->auto ?? false)><span><i class="fa fa-magic"></i> Automatisk</span></label>
                                        <label class="nx-st-chip" title="Vis på statussiden"><input type="checkbox" name="is_public" value="1" @checked($component->is_public)><span><i class="fa fa-eye"></i> Offentlig</span></label>
                                        <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary" aria-label="Gem {{ $component->name }}"><i class="fa fa-check"></i></button>
                                        @if(($component->auto ?? false) && ($component->check_type ?? 'manual') !== 'manual')
                                            @php $up = \Pterodactyl\Services\Nodexa\StatusMonitor::uptime((int) $component->id); @endphp
                                            <small class="nx-op-meta">
                                                @if($component->last_checked_at)Tjekket {{ \Carbon\Carbon::parse($component->last_checked_at)->diffForHumans() }}@else Ikke tjekket endnu @endif
                                                @if($component->response_ms !== null) · {{ $component->response_ms }} ms @endif
                                                @if($up !== null) · oppetid 90 dage {{ number_format($up, 2, ',', '.') }} % @endif
                                                @if($component->last_error)<br><span style="color:var(--st-bad)">{{ $component->last_error }}</span>@endif
                                            </small>
                                        @endif
                                        <button type="submit" form="del-comp-{{ $component->id }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" aria-label="Slet {{ $component->name }}"><i class="fa fa-trash-o"></i></button>
                                    </form>
                                    <form id="del-comp-{{ $component->id }}" method="POST" action="{{ route('admin.operations.components.delete', $component->id) }}" onsubmit="return confirm('Slet komponenten {{ addslashes($component->name) }}?')">@csrf @method('DELETE')</form>
                                @endforeach
                            </div>
                        @endif
                        <details style="margin-top:14px" @if(collect($components)->isEmpty()) open @endif>
                            <summary class="nx-st-btn nx-st-btn--sm" style="list-style:none;display:inline-flex"><i class="fa fa-plus"></i> Ny komponent</summary>
                            <form method="POST" action="{{ route('admin.operations.components.store') }}" style="margin-top:12px">
                                @csrf
                                <div class="nx-st-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
                                    <div class="nx-st-field"><label>Navn</label><input type="text" name="name" required placeholder="Panel"></div>
                                    <div class="nx-st-field"><label>Status</label><select name="status">@foreach($compLabel as $s => $l)<option value="{{ $s }}">{{ $l }}</option>@endforeach</select></div>
                                    <div class="nx-st-field"><label>Beskrivelse</label><input type="text" name="description"></div>
                                    <div class="nx-st-field"><label>Sortering</label><input type="number" name="sort_order" value="0"></div>
                                    <div class="nx-st-field"><label>Automatisk tjek</label><select name="check_type">@foreach(\Pterodactyl\Services\Nodexa\StatusMonitor::CHECK_TYPES as $t => $tl)<option value="{{ $t }}" @selected($t === 'manual')>{{ $tl }}</option>@endforeach</select></div>
                                </div>
                                <div class="nx-st-actions" style="margin-top:12px;justify-content:space-between">
                                    <label class="nx-st-chip"><input type="checkbox" name="is_public" value="1" checked><span><i class="fa fa-eye"></i> Offentlig</span></label>
                                    <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-plus"></i> Opret komponent</button>
                                </div>
                            </form>
                        </details>
                    </div>
                </section>
                @php
                    try { $nxSubs = \Illuminate\Support\Facades\DB::table('nodexa_status_subscribers')->orderByDesc('id')->get(['id', 'type', 'email', 'confirmed_at', 'last_sent_at', 'created_at']); } catch (\Throwable) { $nxSubs = collect(); }
                @endphp
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-bell"></i></span><div><h2>Abonnenter på statussiden</h2><p>{{ $nxSubs->whereNotNull('confirmed_at')->where('type', 'email')->count() }} på e-mail · {{ $nxSubs->where('type', 'discord')->count() }} Discord-kanaler. De får besked, når en offentlig hændelse oprettes eller opdateres. Tilføj selv jeres egen Discord-kanal på <a href="{{ route('store.status') }}#subscribe" target="_blank" rel="noopener">statussiden</a>.</p></div></div>
                    @if($nxSubs->isNotEmpty())
                        <div class="nx-st-card-body">
                            <details><summary style="cursor:pointer">Vis abonnenter</summary>
                                <ul style="list-style:none;padding:0;margin:10px 0 0">
                                    @foreach($nxSubs->take(200) as $sub)
                                        <li style="display:flex;gap:10px;align-items:center;justify-content:space-between;padding:6px 0;border-top:1px solid rgba(255,255,255,.06)">
                                            <span>@if($sub->type === 'email')<i class="fa fa-envelope-o"></i> {{ $sub->email }} @if(!$sub->confirmed_at)<small>(ikke bekræftet)</small>@endif @else<i class="fa fa-comments-o"></i> Discord-webhook @endif <small style="opacity:.6">· {{ \Carbon\Carbon::parse($sub->created_at)->format('d.m.Y') }}</small></span>
                                            <form method="POST" action="{{ route('admin.operations.subscribers.delete', $sub->id) }}" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Fjern abonnenten?')) return false; this.dataset.ok = 1; return true;">@csrf @method('DELETE')<button class="nx-st-btn nx-st-btn--sm" aria-label="Fjern abonnent"><i class="fa fa-trash-o"></i></button></form>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </div>
                    @endif
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-bullhorn"></i></span><div><h2>Hændelser</h2><p>Fortæl kunderne om nedbrud og vedligehold.</p></div>
                        @if($activeIncidents)<span class="nx-mg-pill nx-mg-pill--warn">{{ $activeIncidents }} aktive</span>@endif</div>
                    <div class="nx-st-card-body">
                        <details @if(collect($incidents)->isEmpty()) open @endif>
                            <summary class="nx-st-btn nx-st-btn--sm" style="list-style:none;display:inline-flex"><i class="fa fa-plus"></i> Ny hændelse</summary>
                            <form method="POST" action="{{ route('admin.operations.incidents.store') }}" style="margin:12px 0 16px">
                                @csrf
                                <div class="nx-st-grid nx-st-grid--3">
                                    <div class="nx-st-field"><label>Titel</label><input type="text" name="title" required placeholder="Problemer med DK-01"></div>
                                    <div class="nx-st-field"><label>Alvor</label><select name="severity">@foreach($sevLabel as $s => $l)<option value="{{ $s }}">{{ $l }}</option>@endforeach</select></div>
                                    <div class="nx-st-field"><label>Status</label><select name="status">@foreach($incLabel as $s => $l)<option value="{{ $s }}">{{ $l }}</option>@endforeach</select></div>
                                    <div class="nx-st-field nx-st-span"><label>Besked</label><textarea name="message" rows="3" required style="min-height:90px" placeholder="Hvad sker der, og hvad gør I?"></textarea></div>
                                </div>
                                <div class="nx-st-actions" style="margin-top:12px;justify-content:space-between">
                                    <label class="nx-st-chip"><input type="checkbox" name="published" value="1" checked><span><i class="fa fa-globe"></i> Publicér</span></label>
                                    <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-bullhorn"></i> Opret hændelse</button>
                                </div>
                            </form>
                        </details>
                        @forelse($incidents as $incident)
                            <article @class(['nx-op-incident', 'is-active' => !$incident->resolved_at])>
                                <header>
                                    <div><strong>{{ $incident->title }}</strong><small>{{ $sevLabel[$incident->severity] ?? $incident->severity }} · {{ $incLabel[$incident->status] ?? $incident->status }} · startet {{ $incident->started_at }}</small></div>
                                    <span class="nx-mg-pill nx-mg-pill--{{ $incident->resolved_at ? 'good' : 'warn' }}">{{ $incident->resolved_at ? 'Løst' : 'Aktiv' }}</span>
                                </header>
                                <p>{{ $incident->message }}</p>
                                @if(($incidentUpdates[$incident->id] ?? collect())->isNotEmpty())
                                    <ul class="nx-op-timeline">
                                        @foreach(($incidentUpdates[$incident->id] ?? collect())->take(3) as $update)<li><strong>{{ $incLabel[$update->status] ?? $update->status }}</strong> · {{ $update->message }} <span style="color:var(--st-dim)">· {{ $update->created_at }}</span></li>@endforeach
                                    </ul>
                                @endif
                                @unless($incident->resolved_at)
                                    <form method="POST" action="{{ route('admin.operations.incidents.update', $incident->id) }}" class="nx-op-update" style="margin-top:10px">
                                        @csrf
                                        <select name="status" aria-label="Ny status">@foreach($incLabel as $s => $l)<option value="{{ $s }}" @selected($incident->status === $s)>{{ $l }}</option>@endforeach</select>
                                        <input type="text" name="message" required placeholder="Statusopdatering…" aria-label="Statusopdatering">
                                        <button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-paper-plane"></i> Opdatér</button>
                                    </form>
                                @endunless
                            </article>
                        @empty
                            <div class="nx-st-empty" style="margin-top:12px"><i class="fa fa-check-circle" style="color:var(--st-good)"></i>Ingen hændelser. Godt gået.</div>
                        @endforelse
                    </div>
                </section>
            </div>

            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-server"></i></span><div><h2>Node-sundhed</h2><p>Seneste tjek fra automatikken.</p></div></div>
                <div class="nx-st-card-body">
                    <div class="nx-op-mini">
                        @forelse($health as $check)
                            <div>
                                <span><strong><span class="nx-mg-dot is-{{ $check->status === 'online' ? 'ok' : 'bad' }}" style="margin-right:6px"></span>{{ $check->node_name }}</strong><small class="nx-st-mono">{{ $check->fqdn }}</small></span>
                                <span class="nx-mg-pill nx-mg-pill--{{ $check->status === 'online' ? 'good' : 'bad' }}">{{ $check->status === 'online' ? $check->latency_ms . ' ms' : $check->status }}</span>
                            </div>
                        @empty
                            <div class="nx-st-empty" style="display:block"><i class="fa fa-server"></i>Ingen tjek endnu. Kør automatikken.</div>
                        @endforelse
                    </div>
                </div>
            </section>
        </div>
    </div>

    {{-- BILLING --}}
    <div class="nx-st-panel" id="nx-panel-billing" hidden>
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-shopping-cart"></i></span><div><h2>Checkouts</h2><p>Samlede ordrer fra kurven.</p></div>
                    <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.wallet') }}"><i class="fa fa-credit-card"></i> Wallet</a></div>
                <div class="nx-st-card-body">
                    @if(collect($cartCheckouts)->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-shopping-cart"></i>Ingen checkouts endnu.</div>
                    @else
                    <div class="nx-mg-scroll" style="max-height:none;overflow-x:auto">
                    <table class="nx-mg-table">
                        <thead><tr><th>Ordre</th><th>Kunde</th><th>Beløb</th><th>Status</th><th>Handling</th></tr></thead>
                        <tbody>
                        @foreach($cartCheckouts as $cartCheckout)
                            @php $ok = in_array($cartCheckout->status, ['paid', 'completed']); @endphp
                            <tr id="checkout-{{ $cartCheckout->id }}">
                                <td><strong>{{ $cartCheckout->number }}</strong>
                                    @foreach($vpsItems->get($cartCheckout->id, []) as $vpsItem)
                                        <div style="margin-top:4px">@if($vpsItem->reference_id)<span class="nx-st-badge">VPS #{{ $vpsItem->reference_id }}</span>@else<small style="color:var(--st-dim)">VPS: intet ID endnu</small>@endif</div>
                                    @endforeach
                                </td>
                                <td>{{ $cartCheckout->user_email }}</td>
                                <td style="white-space:nowrap">{{ $money($cartCheckout->total) }} {{ $cartCheckout->currency }}</td>
                                <td><span class="nx-mg-pill nx-mg-pill--{{ $ok ? 'good' : ($cartCheckout->status === 'partial' ? 'bad' : 'warn') }}">{{ $cartCheckout->status }}</span></td>
                                <td style="min-width:240px">
                                    <div class="nx-st-actions">
                                        @if(in_array($cartCheckout->status, ['awaiting_payment', 'partial'], true))
                                            <form method="POST" action="{{ route('admin.operations.cart-checkouts.paid', $cartCheckout->id) }}">@csrf<input type="hidden" name="payment_method" value="manual"><button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary">{{ $cartCheckout->status === 'partial' ? 'Prøv levering igen' : 'Markér betalt' }}</button></form>
                                        @endif
                                        @if($cartCheckout->status === 'awaiting_payment' && !$cartCheckout->paid_at)
                                            <form method="POST" action="{{ route('admin.operations.cart-checkouts.remove', $cartCheckout->id) }}" onsubmit="return confirm('Annullér den ubetalte ordre og skjul den for kunden? Betalingshistorikken bevares.');">@csrf @method('DELETE')<button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger" type="submit">Slet ubetalt</button></form>
                                        @endif
                                    </div>
                                    @if($cartCheckout->status === 'partial' && $cartCheckout->paid_at)
                                        @if(in_array($cartCheckout->payment_method, ['stripe', 'wallet'], true))
                                            <form method="POST" action="{{ route('admin.wallet.refund-checkout', $cartCheckout->id) }}" class="nx-op-refund" onsubmit="return confirm('Kreditér hele beløbet til kundens Wallet? Dette sender IKKE penge tilbage til kortet.');">
                                                @csrf
                                                <strong>Refundér til Wallet</strong>
                                                <label><input name="confirmed_no_service" type="checkbox" value="1" required> Ingen service er leveret (tjekket hos Flax og i panelet).</label>
                                                <label><input name="confirmed_customer_consent" type="checkbox" value="1" required> Kunden har sagt ja til Wallet-kredit i stedet for tilbagebetaling.</label>
                                                <button class="nx-st-btn nx-st-btn--sm" type="submit">Overfør beløbet til Wallet</button>
                                            </form>
                                        @endif
                                        <form method="POST" action="{{ route('admin.operations.cart-checkouts.archive-refunded', $cartCheckout->id) }}" class="nx-op-refund" onsubmit="return confirm('Arkivér kun, hvis hele betalingen er refunderet, og ingen service blev oprettet. Nodexa tjekker refusionen i Stripe.');">
                                            @csrf
                                            <strong>Eller: refundér i Stripe, og arkivér her</strong>
                                            <label><input type="checkbox" name="confirmed_no_service" value="1" required> Jeg har tjekket Flax og panelet: ingen service blev leveret.</label>
                                            <button class="nx-st-btn nx-st-btn--sm" type="submit">Arkivér refunderet ordre</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    </div>
                    @endif
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-file-text-o"></i></span><div><h2>Fakturaer</h2></div></div>
                <div class="nx-st-card-body">
                    @if(collect($invoices)->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-file-text-o"></i>Ingen fakturaer endnu.</div>
                    @else
                    <div style="overflow-x:auto"><table class="nx-mg-table">
                        <thead><tr><th>Faktura</th><th>Kunde</th><th>Beløb</th><th>Status</th><th>Forfalder</th><th></th></tr></thead>
                        <tbody>
                        @foreach($invoices as $invoice)
                            <tr>
                                <td><strong>{{ $invoice->number }}</strong></td>
                                <td>{{ $invoice->user_email }}</td>
                                <td style="white-space:nowrap">{{ $money($invoice->total) }} {{ $invoice->currency }}</td>
                                <td><span class="nx-mg-pill nx-mg-pill--{{ $invoice->status === 'paid' ? 'good' : ($invoice->status === 'overdue' ? 'bad' : 'warn') }}">{{ $invoice->status }}</span>@if(!empty($invoice->transfer_reported_at) && in_array($invoice->status, ['unpaid', 'overdue'], true))<br><small style="color:#fbbf24"><i class="fa fa-university"></i> Overførsel meldt {{ \Carbon\Carbon::parse($invoice->transfer_reported_at)->format('d.m H:i') }}</small>@endif</td>
                                <td>{{ $invoice->due_at }}</td>
                                <td>@if(in_array($invoice->status, ['unpaid', 'overdue'], true))<form method="POST" action="{{ route('admin.operations.invoices.paid', $invoice->id) }}">@csrf<input type="hidden" name="payment_method" value="{{ !empty($invoice->transfer_reported_at) ? 'bank_transfer' : 'manual' }}"><button class="nx-st-btn nx-st-btn--sm">Markér betalt</button></form>@elseif(in_array($invoice->status, ['paid', 'refunded'], true) && Auth::user()->hasPermission('store.view'))<a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.credit-notes.create', $invoice->id) }}"><i class="fa fa-undo"></i> Kreditnota</a>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    @endif
                </div>
            </section>

            <section class="nx-st-card" id="subscriptions">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-refresh"></i></span><div><h2>Abonnementer</h2><p>Løbende betalinger for servere og VPS.</p></div>
                    <form method="POST" action="{{ route('admin.operations.subscriptions.sync') }}">@csrf<button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-refresh"></i> Synk fra aktive ordrer</button></form></div>
                <div class="nx-st-card-body">
                    @if(collect($subscriptions)->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-refresh"></i>Ingen abonnementer endnu.</div>
                    @else
                    <div style="overflow-x:auto"><table class="nx-mg-table">
                        <thead><tr><th>Kunde</th><th>Abonnement</th><th>Beløb</th><th>Næste faktura</th><th>Status</th><th>Ophører</th><th></th></tr></thead>
                        <tbody>
                        @foreach($subscriptions as $subscription)
                            <tr>
                                <td>{{ $subscription->user_email }}</td>
                                <td>#{{ $subscription->id }} · {{ $subscription->server_name ?: ($subscription->description ?: ($subscription->service_type ?: 'Gameserver')) }}</td>
                                <td style="white-space:nowrap">@if(!empty($subscription->free))<span class="nx-mg-pill nx-mg-pill--good">Gratis{{ $subscription->free_until ? ' til ' . \Carbon\Carbon::parse($subscription->free_until)->format('d.m.Y') : '' }}</span>@if($subscription->free_until && $subscription->regular_amount)<br><small>Derefter {{ $money($subscription->regular_amount) }} {{ $subscription->currency }}</small>@endif @else{{ $money($subscription->amount) }} {{ $subscription->currency }}@endif</td>
                                <td>{{ !empty($subscription->free) ? '–' : $subscription->next_invoice_at }}</td>
                                <td><span class="nx-mg-pill nx-mg-pill--{{ $subscription->status === 'active' ? 'good' : ($subscription->status === 'cancel_pending' ? 'warn' : 'mute') }}">{{ $subscription->status }}</span>
                                    @if($subscription->cancellation_last_error)<div style="margin-top:6px;color:var(--st-bad);font-size:11px"><strong>Opsigelsesfejl:</strong> {{ $subscription->cancellation_last_error }}</div>@endif</td>
                                <td>{{ $subscription->cancel_at ?: '–' }}</td>
                                <td style="white-space:nowrap">
                                    @if(!empty($subscription->free))
                                        @if($subscription->free_until)
                                        <form method="POST" action="{{ route('admin.operations.subscriptions.free', $subscription->id) }}" style="display:inline-flex;gap:6px;margin-bottom:6px" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Forlæng den gratis periode med ' + this.months.value + ' md.?')) return false; this.dataset.ok = 1; return true;">
                                            @csrf
                                            <select name="months" aria-label="Forlæng med" style="width:auto">@for($m = 1; $m <= 12; $m++)<option value="{{ $m }}">+{{ $m }} md.</option>@endfor</select>
                                            <button class="nx-st-btn nx-st-btn--sm">Forlæng</button>
                                        </form><br>
                                        @endif
                                        <form method="POST" action="{{ route('admin.operations.subscriptions.resume', $subscription->id) }}" style="display:inline-flex;gap:6px" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Start betaling igen? Kunden får en faktura med det samme.')) return false; this.dataset.ok = 1; return true;">
                                            @csrf
                                            <input type="number" name="amount" step="0.01" min="1" required value="{{ (float) ($subscription->regular_amount ?? 0) ?: '' }}" placeholder="Pris" aria-label="Pris pr. periode" style="width:90px">
                                            <button class="nx-st-btn nx-st-btn--sm">Start betaling</button>
                                        </form>
                                    @elseif(in_array($subscription->status, ['active', 'past_due', 'pending'], true))
                                        <form method="POST" action="{{ route('admin.operations.subscriptions.free', $subscription->id) }}" style="display:inline-flex;gap:6px" onsubmit="if (this.dataset.ok) return true; var m = this.months.value; if (!window.confirm(m === '0' ? 'Gør abonnementet gratis for altid? Åbne fakturaer annulleres.' : 'Gør abonnementet gratis i ' + m + ' md.? Derefter faktureres den normale pris igen. Åbne fakturaer annulleres.')) return false; this.dataset.ok = 1; return true;">
                                            @csrf
                                            <select name="months" aria-label="Hvor længe gratis" style="width:auto">
                                                <option value="0">Altid</option>
                                                @for($m = 1; $m <= 12; $m++)<option value="{{ $m }}">{{ $m }} md.</option>@endfor
                                            </select>
                                            <button class="nx-st-btn nx-st-btn--sm">Gør gratis</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                    @endif
                </div>
            </section>
        </div>
    </div>

    {{-- GROWTH --}}
    <div class="nx-st-panel" id="nx-panel-growth" hidden>
        <div class="nx-st-cols nx-st-cols--even">
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plus-square"></i></span><div><h2>Tilvalg</h2><p>Ekstra ressourcer kunder kan købe.</p></div></div>
                <div class="nx-st-card-body">
                    <div class="nx-op-mini">
                        @forelse($addons as $addon)
                            <div><span><strong>{{ $addon->name }}</strong><small>RAM +{{ $addon->memory_delta }} MB · CPU +{{ $addon->cpu_delta }} % · Disk +{{ $addon->disk_delta }} MB</small></span><span class="nx-st-badge nx-st-badge--accent">{{ $money($addon->price_monthly) }} kr/md</span></div>
                        @empty
                            <div class="nx-st-empty" style="display:block"><i class="fa fa-plus-square"></i>Ingen tilvalg endnu.</div>
                        @endforelse
                    </div>
                    <details style="margin-top:14px" @if(collect($addons)->isEmpty()) open @endif>
                        <summary class="nx-st-btn nx-st-btn--sm" style="list-style:none;display:inline-flex"><i class="fa fa-plus"></i> Nyt tilvalg</summary>
                        <form method="POST" action="{{ route('admin.operations.addons.store') }}" style="margin-top:12px">
                            @csrf
                            <div class="nx-st-grid">
                                <div class="nx-st-field"><label>Navn</label><input type="text" name="name" required placeholder="+2 GB RAM"></div>
                                <div class="nx-st-field"><label>Pris pr. måned <span class="nx-st-opt">DKK</span></label><input type="number" step=".01" name="price_monthly" required></div>
                                <div class="nx-st-field nx-st-span"><label>Beskrivelse</label><input type="text" name="description"></div>
                                <div class="nx-st-field"><label>RAM <span class="nx-st-opt">MB</span></label><input type="number" name="memory_delta" value="0"></div>
                                <div class="nx-st-field"><label>Disk <span class="nx-st-opt">MB</span></label><input type="number" name="disk_delta" value="0"></div>
                                <div class="nx-st-field"><label>CPU <span class="nx-st-opt">%</span></label><input type="number" name="cpu_delta" value="0"></div>
                                <div class="nx-st-field"><label>Backups</label><input type="number" name="backup_delta" value="0"></div>
                            </div>
                            <div class="nx-st-actions" style="margin-top:12px;justify-content:space-between">
                                <label class="nx-st-chip"><input type="checkbox" name="enabled" value="1" checked><span><i class="fa fa-check"></i> Aktiv</span></label>
                                <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-plus"></i> Opret tilvalg</button>
                            </div>
                        </form>
                    </details>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-handshake-o"></i></span><div><h2>Affiliates</h2><p>Partnere der henviser kunder.</p></div></div>
                    <div class="nx-st-card-body">
                        <div class="nx-op-mini">
                            @forelse($affiliates as $affiliate)
                                <div>
                                    <span><strong>{{ $affiliate->user_email }}</strong><small><span class="nx-st-mono">{{ $affiliate->code }}</span> · {{ $affiliate->clicks }} klik · saldo {{ $money($affiliate->balance) }} kr</small></span>
                                    @if($affiliate->balance > 0)<form method="POST" action="{{ route('admin.operations.affiliates.payout', $affiliate->id) }}" onsubmit="return confirm('Markér {{ $money($affiliate->balance) }} kr som udbetalt?')">@csrf<button class="nx-st-btn nx-st-btn--sm">Udbetalt</button></form>@endif
                                </div>
                            @empty
                                <div class="nx-st-empty" style="display:block"><i class="fa fa-handshake-o"></i>Ingen affiliates endnu.</div>
                            @endforelse
                        </div>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-building-o"></i></span><div><h2>Teams</h2></div><span class="nx-st-badge">{{ collect($organizations)->count() }}</span></div>
                    <div class="nx-st-card-body">
                        <div class="nx-op-mini">
                            @forelse($organizations as $org)<div><span><strong>{{ $org->name }}</strong><small>{{ $org->owner_email }}</small></span></div>@empty<div class="nx-st-empty" style="display:block"><i class="fa fa-building-o"></i>Ingen teams endnu.</div>@endforelse
                        </div>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plug"></i></span><div><h2>Webhooks</h2></div><span class="nx-st-badge">{{ collect($webhooks)->count() }}</span></div>
                    <div class="nx-st-card-body">
                        <div class="nx-op-mini">
                            @forelse($webhooks as $webhook)<div><span><strong>{{ $webhook->name }}</strong><small>{{ $webhook->last_status ?: 'Aldrig kørt' }}</small></span></div>@empty<div class="nx-st-empty" style="display:block"><i class="fa fa-plug"></i>Ingen webhooks endnu.</div>@endforelse
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    {{-- LOG --}}
    <div class="nx-st-panel" id="nx-panel-log" hidden>
        <div class="nx-st-alert nx-st-alert--info"><i class="fa fa-cogs"></i><p><strong>Automatikken kører hvert 5. minut</strong> via Laravel-scheduleren: node-sundhed, backup-politikker, fakturering, opsigelser og suspension af forfaldne. Brug <strong>Kør automatik nu</strong> øverst for at køre den med det samme.</p></div>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-history"></i></span><div><h2>Auditlog</h2><p>Hvem gjorde hvad, og hvornår.</p></div></div>
            <div class="nx-st-card-body">
                @if(collect($audit)->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-history"></i>Ingen poster endnu.</div>
                @else
                    <div class="nx-st-toolbar"><div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-op-audit-search" placeholder="Søg i loggen" autocomplete="off"></div></div>
                    <div style="overflow-x:auto"><table class="nx-mg-table" id="nx-op-audit">
                        <thead><tr><th>Tid</th><th>Bruger</th><th>Område</th><th>Handling</th><th>Mål</th><th>IP</th></tr></thead>
                        <tbody>
                        @foreach($audit as $entry)
                            <tr data-search="{{ mb_strtolower(($entry->user_email ?: 'system') . ' ' . $entry->area . ' ' . $entry->action . ' ' . $entry->description . ' ' . $entry->target_type . ' ' . $entry->ip) }}">
                                <td style="white-space:nowrap">{{ $entry->created_at }}</td>
                                <td>{{ $entry->user_email ?: 'System' }}</td>
                                <td><span class="nx-st-badge">{{ $entry->area }}</span></td>
                                <td><strong>{{ $entry->action }}</strong>@if($entry->description)<br><small>{{ $entry->description }}</small>@endif</td>
                                <td>{{ $entry->target_type }} {{ $entry->target_id }}</td>
                                <td class="nx-st-mono">{{ $entry->ip }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-goto]').forEach(function (a) {
            a.addEventListener('click', function (e) {
                var tab = document.querySelector('[data-nx-tabs] [data-tab="' + a.getAttribute('data-goto') + '"]');
                if (tab) { e.preventDefault(); tab.click(); tab.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            });
        });
        var s = document.getElementById('nx-op-audit-search');
        if (s) s.addEventListener('input', function () {
            var t = s.value.trim().toLowerCase();
            document.querySelectorAll('#nx-op-audit tbody tr').forEach(function (r) { r.hidden = !!t && r.getAttribute('data-search').indexOf(t) === -1; });
        });
    });
    </script>
@endsection
