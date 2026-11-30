@extends('layouts.admin')
@section('title', 'Flax Reseller')
@section('content-header')
@endsection
@section('content')
@php
    $money = fn ($v) => number_format((float) $v, 2, ',', '.');
    $svcLabel = ['active' => 'Aktiv', 'suspended' => 'Suspenderet', 'provisioning_failed' => 'Levering fejlede', 'pending' => 'Afventer', 'provisioning' => 'Leveres', 'terminated' => 'Opsagt'];
    $svcTone = ['active' => 'good', 'suspended' => 'bad', 'provisioning_failed' => 'bad', 'terminated' => 'mute'];
    $connected = $settings?->last_test_status === 'success';
    $usedProducts = DB::table('nodexa_flax_services')->whereIn('product_id', collect($products)->pluck('id'))->pluck('product_id')->unique()->all();
    $failed = collect($services)->where('status', 'provisioning_failed')->count();
@endphp
@include('partials.admin.support-assets')

<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Flax VPS Reseller</span></div>
            <h1>Flax VPS Reseller</h1>
            <p>VPS-produkter, levering hos Flax og kundernes VPS'er.</p>
        </div>
        <a class="nx-st-btn" target="_blank" rel="noopener" href="{{ route('store.vps') }}"><i class="fa fa-external-link"></i> VPS-siden</a>
    </div>

    @if(session('success'))<div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>@endif

    <div class="nx-sp-kpis">
        <a href="#integration" data-goto="integration" @class(['nx-db-kpi', 'nx-sp-kpi--good' => $connected, 'nx-sp-kpi--bad' => $settings?->last_test_status && !$connected])><i class="fa fa-plug"></i><span><small>Flax API</small><strong>{{ $connected ? 'Forbundet' : ($settings?->last_test_status ? 'Fejl' : 'Ikke testet') }}</strong></span></a>
        <a href="#services" data-goto="services" class="nx-db-kpi"><i class="fa fa-server"></i><span><small>{{ $showArchived ? 'Arkiverede' : 'Aktive VPS' }}</small><strong>{{ $showArchived ? collect($services)->count() : collect($services)->where('status', 'active')->count() }}</strong></span></a>
        <a href="#services" data-goto="services" @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $failed > 0])><i class="fa fa-exclamation-triangle"></i><span><small>Fejlede leveringer</small><strong>{{ $failed }}</strong></span></a>
        <a href="#products" data-goto="products" class="nx-db-kpi"><i class="fa fa-cubes"></i><span><small>Produkter aktive</small><strong>{{ collect($products)->where('enabled', true)->count() }}/{{ collect($products)->count() }}</strong></span></a>
    </div>

    <div class="nx-st-subtabs" data-nx-tabs aria-label="Flax">
        <button type="button" data-tab="services"><i class="fa fa-server"></i> VPS'er</button>
        <button type="button" data-tab="products"><i class="fa fa-cubes"></i> Produkter <span class="nx-st-badge">{{ collect($products)->count() }}</span></button>
        <button type="button" data-tab="integration"><i class="fa fa-plug"></i> Integration</button>
    </div>

    {{-- SERVICES --}}
    <div class="nx-st-panel" id="nx-panel-services">
        <section class="nx-st-card" id="vps-services">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-server"></i></span><div><h2>{{ $showArchived ? 'Arkiverede VPS-ordrer' : "Kundernes VPS'er" }}</h2><p>Handlinger sendes direkte til Flax.</p></div>
                <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.flax-reseller', $showArchived ? [] : ['archived' => 1]) }}#services"><i class="fa fa-{{ $showArchived ? 'list' : 'archive' }}"></i> {{ $showArchived ? 'Vis aktive' : 'Arkiv' }}</a></div>
            <div class="nx-st-card-body">
                <div class="nx-fx-services">
                    @forelse($services as $service)
                        <article class="nx-fx-svc" id="service-{{ $service->id }}">
                            <div class="nx-fx-svc-main">
                                <span class="nx-mg-icon"><span class="nx-mg-dot is-{{ $service->status === 'active' ? 'ok' : (in_array($service->status, ['suspended', 'provisioning_failed']) ? 'bad' : 'warn') }}"></span></span>
                                <span>
                                    <strong>{{ $service->hostname }} <small class="nx-st-mono">#{{ $service->id }}</small></strong>
                                    <small>{{ $service->user_email ?: $service->username }} · {{ $service->product_name }}@if($service->primary_ip) · <span class="nx-st-mono">{{ $service->primary_ip }}</span>@endif</small>
                                </span>
                            </div>
                            <div class="nx-fx-svc-facts">
                                <span class="nx-mg-pill nx-mg-pill--{{ $svcTone[$service->status] ?? 'warn' }}">{{ $svcLabel[$service->status] ?? $service->status }}</span>
                                <span class="nx-st-badge">{{ $money($service->retail_price) }} {{ $service->product_currency }}/md</span>
                                @if($service->upstream_price !== null)<span class="nx-st-badge" title="Pris hos Flax">Flax {{ $money($service->upstream_price) }}</span>@endif
                                @if($service->upstream_server_id)<span class="nx-st-badge nx-st-mono" title="Flax server-ID">ID {{ $service->upstream_server_id }}</span>@else<span class="nx-st-badge">Ikke leveret</span>@endif
                                <span class="nx-st-badge"><i class="fa fa-calendar-o"></i> {{ $service->next_invoice_at ? \Carbon\Carbon::parse($service->next_invoice_at)->format('d.m.Y') : '–' }}</span>
                            </div>
                            @if($service->last_error)<p class="nx-fx-err"><i class="fa fa-exclamation-circle"></i> {{ \Illuminate\Support\Str::limit($service->last_error, 160) }}</p>@endif
                            <div class="nx-fx-svc-actions">
                                <form method="POST" action="{{ route('admin.flax.services.action', $service->id) }}" class="nx-fx-action">
                                    @csrf
                                    <select name="action" aria-label="Handling for {{ $service->hostname }}" onchange="if(this.value==='terminate'&&!confirm('Opsig VPS\'en hos Flax permanent? Det kan ikke fortrydes.')){this.value='';return;} if(this.value)this.form.requestSubmit()">
                                        <option value="">Handling…</option>
                                        <option value="sync">Synk status</option>
                                        @if(!$service->upstream_server_id)<option value="retry">Prøv levering igen</option>@endif
                                        @if($service->upstream_server_id)
                                            <option value="boot">Start</option><option value="shutdown">Luk ned</option><option value="restart">Genstart</option><option value="poweroff">Tving sluk</option>
                                            @if($service->status === 'suspended')<option value="unsuspend">Ophæv suspendering</option>@else<option value="suspend">Suspendér</option>@endif
                                            <option value="terminate">Opsig permanent</option>
                                        @endif
                                    </select>
                                </form>
                                @if(!$showArchived && $service->can_remove_order)
                                    <form method="POST" action="{{ route('admin.flax.services.action', $service->id) }}" onsubmit="return confirm('Slet VPS-ordren og annullér fakturaen?')">@csrf<input type="hidden" name="action" value="remove_order"><button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger">Slet ordre</button></form>
                                @endif
                                @if($showArchived || $service->can_archive_order)
                                    <form method="POST" action="{{ route('admin.flax.services.action', $service->id) }}" @unless($showArchived) onsubmit="return confirm('Flyt VPS-ordren til arkivet? Betaling, faktura og abonnement ændres ikke.')" @endunless>@csrf<input type="hidden" name="action" value="{{ $showArchived ? 'restore_order' : 'archive_order' }}"><button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-{{ $showArchived ? 'undo' : 'archive' }}"></i> {{ $showArchived ? 'Gendan' : 'Arkivér' }}</button></form>
                                @endif
                                @if($service->status === 'provisioning_failed' && !$service->can_remove_order && $service->invoice_status === 'paid')
                                    @if($service->checkout_id && (auth()->user()->root_admin || auth()->user()->hasPermission('operations.view')))
                                        <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.operations') }}#checkout-{{ $service->checkout_id }}"><i class="fa fa-undo"></i> Refundér ordren</a>
                                    @else
                                        <span class="nx-st-badge nx-st-badge--warn">Betalt · kræver refundering</span>
                                    @endif
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="nx-st-empty"><i class="fa fa-server"></i>{{ $showArchived ? 'Arkivet er tomt.' : "Ingen VPS'er endnu." }}</div>
                    @endforelse
                </div>
            </div>
        </section>
    </div>

    {{-- PRODUCTS --}}
    <div class="nx-st-panel" id="nx-panel-products" hidden>
        <div class="nx-st-actions" style="margin-bottom:12px;justify-content:space-between">
            <p class="nx-st-note" style="margin:0"><i class="fa fa-lock"></i> Flax' pris hentes automatisk og kan ikke ændres her. Du sætter kundeprisen.</p>
            <form method="POST" action="{{ route('admin.flax.products.import-presets') }}">@csrf<button class="nx-st-btn nx-st-btn--sm" onclick="return confirm('Importér Flax VPS-01 til VPS-06+? Eksisterende kundepriser overskrives ikke.')"><i class="fa fa-download"></i> Importér Flax-pakker</button></form>
        </div>
        <div class="nx-fx-products">
            @forelse($products as $product)
                @php $margin = $product->upstream_monthly_price !== null ? (float) $product->monthly_price - (float) $product->upstream_monthly_price : null; @endphp
                <div @class(['nx-fx-prod', 'is-off' => !$product->enabled])>
                    <form method="POST" action="{{ route('admin.flax.products.update', $product->id) }}" data-nx-dirty>
                        @csrf
                        @method('PATCH')
                        @foreach(['description', 'memory_mb', 'vcpu', 'disk_gb', 'ipv4_count', 'bandwidth', 'sort_order'] as $hidden)
                            <input type="hidden" name="{{ $hidden }}" value="{{ $product->{$hidden} }}">
                        @endforeach
                        <div class="nx-fx-prod-head">
                            <input type="text" name="name" value="{{ $product->name }}" required aria-label="Navn" class="nx-fx-name">
                            <span class="nx-fx-specs">{{ $product->vcpu ?: '–' }} vCPU · {{ $product->memory_mb ? round($product->memory_mb / 1024) . ' GB' : '–' }} RAM · {{ $product->disk_gb ?: '–' }} GB disk</span>
                        </div>
                        <div class="nx-fx-prod-grid">
                            <div class="nx-st-field"><label>Flax ID</label><input type="number" name="upstream_product_id" value="{{ $product->upstream_product_id }}" required></div>
                            <div class="nx-st-field"><label>Flax-pris</label><input type="text" value="{{ $product->upstream_monthly_price !== null ? $money($product->upstream_monthly_price) : '–' }}" readonly disabled title="Hentes fra Flax"></div>
                            <div class="nx-st-field"><label>Kundepris</label><input type="number" step=".01" name="monthly_price" value="{{ $product->monthly_price }}" required data-price data-cost="{{ (float) $product->upstream_monthly_price }}"></div>
                            <div class="nx-st-field"><label>Valuta</label><input type="text" name="currency" value="{{ $product->currency }}" required maxlength="3"></div>
                        </div>
                        <div class="nx-fx-prod-foot">
                            <label class="nx-st-chip"><input type="checkbox" name="enabled" value="1" @checked($product->enabled)><span><i class="fa fa-eye"></i> Aktiv</span></label>
                            <label class="nx-st-chip"><input type="checkbox" name="featured" value="1" @checked($product->featured)><span><i class="fa fa-star"></i> Fremhævet</span></label>
                            @if($margin !== null)<span @class(['nx-mg-pill', 'nx-mg-pill--good' => $margin > 0, 'nx-mg-pill--bad' => $margin <= 0]) data-margin>Margin {{ $money($margin) }} {{ $product->currency }}</span>@endif
                            <span class="nx-fx-spacer"></span>
                            @unless(in_array($product->id, $usedProducts))
                                <button type="submit" form="del-prod-{{ $product->id }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" aria-label="Slet {{ $product->name }}"><i class="fa fa-trash-o"></i></button>
                            @endunless
                            <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button>
                        </div>
                    </form>
                    @unless(in_array($product->id, $usedProducts))
                        <form id="del-prod-{{ $product->id }}" method="POST" action="{{ route('admin.flax.products.delete', $product->id) }}" onsubmit="return confirm('Slet {{ addslashes($product->name) }}?')">@csrf @method('DELETE')</form>
                    @endunless
                </div>
            @empty
                <div class="nx-st-empty" style="grid-column:1/-1"><i class="fa fa-cubes"></i>Ingen produkter endnu. Importér Flax-pakkerne eller opret et nedenfor.</div>
            @endforelse
        </div>

        <details class="nx-st-card nx-sp-dept" style="margin-top:18px" @if(collect($products)->isEmpty()) open @endif>
            <summary><span class="nx-st-card-icon"><i class="fa fa-plus"></i></span><span><strong>Nyt VPS-produkt</strong><small>Manuelt, med et Flax produkt-ID</small></span><i class="fa fa-angle-down nx-sp-chev"></i></summary>
            <form method="POST" action="{{ route('admin.flax.products.store') }}">
                @csrf
                <div class="nx-st-card-body">
                    <div class="nx-st-grid" style="grid-template-columns:repeat(4,minmax(0,1fr))">
                        <div class="nx-st-field" style="grid-column:span 2"><label>Navn</label><input type="text" name="name" required placeholder="VPS Starter"></div>
                        <div class="nx-st-field"><label>Flax ID</label><input type="number" name="upstream_product_id" min="1" required></div>
                        <div class="nx-st-field"><label>Kundepris / md</label><input type="number" step=".01" name="monthly_price" required></div>
                        <div class="nx-st-field"><label>vCPU</label><input type="number" name="vcpu"></div>
                        <div class="nx-st-field"><label>RAM <span class="nx-st-opt">MB</span></label><input type="number" name="memory_mb"></div>
                        <div class="nx-st-field"><label>Disk <span class="nx-st-opt">GB</span></label><input type="number" name="disk_gb"></div>
                        <div class="nx-st-field"><label>IPv4</label><input type="number" name="ipv4_count" value="1" required></div>
                        <div class="nx-st-field" style="grid-column:span 2"><label>Båndbredde</label><input type="text" name="bandwidth" placeholder="fx 10 TB / md"></div>
                        <div class="nx-st-field"><label>Sortering</label><input type="number" name="sort_order" value="0"></div>
                        <div class="nx-st-field"><label>Valuta</label><input type="text" name="currency" value="DKK" maxlength="3" required></div>
                        <div class="nx-st-field" style="grid-column:1/-1"><label>Beskrivelse</label><textarea name="description" rows="2" style="min-height:70px"></textarea></div>
                    </div>
                </div>
                <div class="nx-st-card-foot">
                    <span class="nx-st-actions"><label class="nx-st-chip"><input type="checkbox" name="enabled" value="1" checked><span><i class="fa fa-eye"></i> Aktiv</span></label><label class="nx-st-chip"><input type="checkbox" name="featured" value="1"><span><i class="fa fa-star"></i> Fremhævet</span></label></span>
                    <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-plus"></i> Opret produkt</button>
                </div>
            </form>
        </details>
    </div>

    {{-- INTEGRATION --}}
    <div class="nx-st-panel" id="nx-panel-integration" hidden>
        <div class="nx-st-cols">
            <form method="POST" action="{{ route('admin.flax.settings') }}" class="nx-st-card" data-nx-dirty>
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cloud"></i></span><div><h2>Flax API</h2><p>Forbindelse til Flax' reseller-API.</p></div>
                    @if($settings?->last_test_status)<span class="nx-mg-pill nx-mg-pill--{{ $connected ? 'good' : 'bad' }}">{{ $connected ? 'Forbundet' : 'Fejl' }}</span>@endif</div>
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <label class="nx-st-switch"><span><strong>Flax VPS Reseller aktiv</strong><small>Kunder kan bestille VPS'er.</small></span><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings->enabled ?? false))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    <div class="nx-st-field">
                        <label for="fx-url">API-adresse</label>
                        <input id="fx-url" type="url" name="api_url" value="{{ old('api_url', $settings->api_url ?? 'https://api.flaxhosting.dk/') }}" required>
                        <p class="nx-st-hint">Brug <code>https://api.flaxhosting.dk</code>. Nodexa tilføjer selv <code>/api-endpoint.php</code>.</p>
                    </div>
                    <div class="nx-st-field">
                        <label for="fx-key">API-nøgle</label>
                        <div class="nx-st-secret"><input id="fx-key" type="password" name="api_key" autocomplete="new-password" placeholder="{{ $maskedKey ? 'Gemt: ' . $maskedKey : 'Indsæt API-nøgle' }}"><button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="fx-key" aria-label="Vis eller skjul"><i class="fa fa-eye"></i></button></div>
                        <p class="nx-st-hint">{{ $maskedKey ? 'Lad feltet være tomt for at beholde den gemte nøgle.' : '' }} Lav nøglen i Flax Reseller Dashboard → API-dokumentation → Opret API-nøgle.</p>
                    </div>
                </div>
                <div class="nx-st-card-foot"><p class="nx-st-note"><span class="nx-st-dot"></span><span data-nx-dirty-text="Ikke gemt">@if($settings?->last_tested_at)Testet {{ \Carbon\Carbon::parse($settings->last_tested_at)->format('d.m.Y H:i') }}@else Ikke testet endnu @endif</span></p><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem</button></div>
            </form>
            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-stethoscope"></i></span><div><h2>Test og synk</h2></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:8px">
                        <form method="POST" action="{{ route('admin.flax.test') }}">@csrf<button class="nx-st-btn" style="width:100%"><i class="fa fa-plug"></i> Test forbindelse</button></form>
                        <form method="POST" action="{{ route('admin.flax.templates.sync') }}">@csrf<button class="nx-st-btn" style="width:100%"><i class="fa fa-refresh"></i> Synk OS-skabeloner</button></form>
                        @if($settings?->last_test_message)<p class="nx-st-hint" style="margin:4px 0 0">{{ $settings->last_test_message }}</p>@endif
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-linux"></i></span><div><h2>OS-skabeloner</h2><p>Fra VirtFusion hos Flax.</p></div><span class="nx-st-badge">{{ $templates->count() }}</span></div>
                    <div class="nx-st-card-body">
                        <div class="nx-op-mini" style="max-height:360px;overflow:auto">
                            @forelse($templates as $template)
                                <div><span><strong>{{ $template->label }}</strong><small>Flax #{{ $template->upstream_id }}</small></span></div>
                            @empty
                                <div class="nx-st-empty" style="display:block"><i class="fa fa-linux"></i>Ingen skabeloner. Gem API'et og tryk "Synk OS-skabeloner".</div>
                            @endforelse
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-goto]').forEach(function (a) {
            a.addEventListener('click', function (e) { var t = document.querySelector('[data-nx-tabs] [data-tab="' + a.getAttribute('data-goto') + '"]'); if (t) { e.preventDefault(); t.click(); } });
        });
        document.querySelectorAll('[data-price]').forEach(function (input) {
            var pill = input.closest('form').querySelector('[data-margin]'), cost = parseFloat(input.getAttribute('data-cost'));
            if (!pill || !cost) return;
            input.addEventListener('input', function () {
                var m = (parseFloat(input.value) || 0) - cost;
                pill.textContent = 'Margin ' + m.toLocaleString('da-DK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                pill.className = 'nx-mg-pill nx-mg-pill--' + (m > 0 ? 'good' : 'bad');
            });
        });
    });
    </script>
@endsection
