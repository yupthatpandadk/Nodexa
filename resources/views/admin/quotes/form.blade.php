@extends('layouts.admin')

@section('title', $quote ? 'Tilbud ' . $quote->number : 'Nyt tilbud')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $q = $quote;
    $labels = \Pterodactyl\Services\Nodexa\QuoteService::STATUSES;
    $editable = !$q || in_array($q->status, ['draft', 'sent', 'expired'], true);
    $rows = old('items', $items->map(fn ($i) => ['description' => $i->description, 'quantity' => rtrim(rtrim(number_format((float) $i->quantity, 2, '.', ''), '0'), '.'), 'unit_price' => number_format((float) $i->unit_price, 2, '.', ''), 'billing_cycle' => $i->billing_cycle ?? 'one_time'])->all());
    if (count($rows) === 0) { $rows = [['description' => '', 'quantity' => '1', 'unit_price' => '', 'billing_cycle' => 'one_time']]; }
    $cycles = \Pterodactyl\Services\Nodexa\QuoteService::CYCLES;
    $selectedProduct = old('product', $q && $q->product_type ? $q->product_type . ':' . $q->product_id : '');
    $customerValue = (string) old('customer', $customer->id ?? '');
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.quotes') }}">Tilbud</a><i class="fa fa-angle-right"></i><span>{{ $q ? $q->number : 'Nyt' }}</span></div>
            <h1>{{ $q ? $q->subject : 'Nyt tilbud' }}</h1>
            <p>
                @if($q)
                    {{ $q->number }} · <strong>{{ $labels[$q->status] ?? $q->status }}</strong>
                    @if($q->status === 'accepted') · accepteret {{ \Carbon\Carbon::parse($q->accepted_at)->format('d.m.Y H:i') }}@endif
                    @if($q->status === 'declined') · afvist {{ \Carbon\Carbon::parse($q->declined_at)->format('d.m.Y H:i') }}@endif
                    @if($q->sent_at && $q->status === 'sent') · sendt {{ \Carbon\Carbon::parse($q->sent_at)->format('d.m.Y H:i') }}@endif
                @else
                    Skriv linjerne. Gem som kladde, eller send tilbuddet direkte til kunden.
                @endif
            </p>
        </div>
        <div class="nx-st-actions">
            @if($q && $q->invoice_id)<a class="nx-st-btn" href="{{ route('admin.operations') }}#fakturaer"><i class="fa fa-file-text"></i> Faktura oprettet</a>@endif
            <a class="nx-st-btn" href="{{ route('admin.quotes') }}"><i class="fa fa-arrow-left"></i> Tilbud</a>
        </div>
    </div>

    @if($q && $q->status === 'declined' && $q->decline_reason)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-comment-o"></i><p><strong>Kundens begrundelse:</strong> {{ $q->decline_reason }}</p></div>
    @endif
    @if($q && $q->status === 'accepted')
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check"></i><p><strong>Kunden har accepteret.</strong> Fakturaen er sendt til kunden. Lever ydelsen, når den er betalt.</p></div>
    @endif

    @if($q && $q->product_type === 'game' && $q->order_id)
        @if($q->apply_error && empty($q->service_type))
            <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-triangle"></i><p><strong>Serveren mangler.</strong> {{ $q->apply_error }}</p>
                <form method="POST" action="{{ route('admin.quotes.retry', $q->id) }}" style="margin:0 0 0 auto">@csrf<button class="nx-st-btn nx-st-btn--sm" type="submit"><i class="fa fa-refresh"></i> Prøv igen</button></form>
            </div>
        @elseif($q->service_id)
            <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check"></i><p><strong>Serveren er oprettet:</strong> {{ $q->server_name ?: 'server' }}. <a href="{{ route('admin.servers.view', $q->service_id) }}">Åbn serveren</a></p></div>
        @endif
    @elseif($q && $q->product_type === 'vps' && empty($q->service_type) && $q->apply_error)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-cloud"></i><p><strong>Betalt.</strong> {{ $q->apply_error }}</p></div>
    @endif

    @if($q && $q->product_type === 'cfx_eup' && $q->apply_error && !$q->applied_at)
        <div class="nx-st-alert nx-st-alert--bad"><p>{{ $q->apply_error }} Tilføj flere nøgler under CFX EUP Keys.</p></div>
    @elseif($q && $q->service_type)
        @php $plan = \Pterodactyl\Services\Nodexa\QuoteService::billingPlan($q, $items); $upgradeText = \Pterodactyl\Services\Nodexa\QuoteService::upgradeText($q); @endphp
        @if($q->apply_error)
            <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-triangle"></i><p><strong>Opgraderingen kunne ikke gennemføres automatisk.</strong> {{ $q->apply_error }} Ret serveren under Servers. Prisen på abonnementet er opdateret.</p></div>
        @elseif($q->applied_at)
            <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check"></i><p><strong>Aktiveret {{ \Carbon\Carbon::parse($q->applied_at)->format('d.m.Y H:i') }}.</strong> {{ $upgradeText ? $upgradeText . ' er tilføjet serveren.' : '' }} Abonnementet er opdateret.</p></div>
        @elseif(in_array($q->status, ['draft', 'sent'], true) && ($plan['subscription'] || $upgradeText))
            <div class="nx-st-alert nx-st-alert--info"><i class="fa fa-calculator"></i><p>
                <strong>Accepterer kunden i dag:</strong>
                betaler {{ number_format($plan['now'], 2, ',', '.') }} DKK nu{{ $plan['prorated'] ? ' (' . $plan['remaining_days'] . ' af ' . $plan['period_days'] . ' dage frem til ' . $plan['period_end']->format('d.m.Y') . ')' : '' }}.
                @if($plan['subscription'] && $plan['increase'] > 0)
                    Abonnementet går fra {{ number_format((float) $plan['subscription']->amount, 2, ',', '.') }} til {{ number_format((float) $plan['subscription']->amount + $plan['increase'], 2, ',', '.') }} DKK{{ \Pterodactyl\Services\Nodexa\QuoteService::intervalSuffix($plan['interval']) }}
                @endif
                @if($upgradeText) Serveren får {{ $upgradeText }}, når fakturaen er betalt.@endif
            </p></div>
        @endif
    @endif

    <form method="POST" action="{{ $q ? route('admin.quotes.update', $q->id) : route('admin.quotes.store') }}">
        @csrf
        @if($q) @method('PATCH') @endif
        <fieldset @disabled(!$editable) style="border:0;padding:0;margin:0;min-width:0">
        <div style="display:grid;gap:16px">
            <section class="nx-st-card">
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <div class="nx-st-field">
                        <label for="qt-subject">Emne</label>
                        <input id="qt-subject" name="subject" required maxlength="160" value="{{ old('subject', $q?->subject) }}" placeholder="Fx Dedikeret Minecraft-server med opsætning">
                    </div>
                    @php $qtCurrencies = \Pterodactyl\Services\Nodexa\Currencies::enabled(); $qtCurrency = old('currency', $q?->currency ?: 'DKK'); @endphp
                    @if(count($qtCurrencies) > 1)
                    <div class="nx-st-field" style="max-width:260px">
                        <label for="qt-currency">Valuta</label>
                        <select id="qt-currency" name="currency">
                            @foreach($qtCurrencies as $code => $c)<option value="{{ $code }}" @selected($qtCurrency === $code)>{{ $code }} · {{ $c->name }}</option>@endforeach
                        </select>
                        <p class="nx-st-hint">Andre valutaer end DKK kan kun bruges til engangsbeløb uden server eller produkt. Kunden betaler med kort via Stripe.</p>
                    </div>
                    @else
                    <input type="hidden" name="currency" value="DKK" id="qt-currency">
                    @endif
                    <div class="nx-st-field">
                        <label>Linjer</label>
                        <div style="overflow-x:auto"><table class="nx-mg-table" id="qt-lines" style="min-width:760px;table-layout:fixed">
                            <colgroup><col><col style="width:80px"><col style="width:130px"><col style="width:150px"><col style="width:120px"><col style="width:52px"></colgroup>
                            <thead><tr><th>Beskrivelse</th><th>Antal</th><th>Stykpris</th><th>Periode</th><th style="text-align:right">I alt</th><th></th></tr></thead>
                            <tbody>
                            @foreach($rows as $i => $row)
                                <tr>
                                    <td><input name="items[{{ $i }}][description]" maxlength="255" value="{{ $row['description'] ?? '' }}" placeholder="Fx 16 GB RAM, 1 måned" style="width:100%"></td>
                                    <td><input name="items[{{ $i }}][quantity]" type="number" step="0.01" min="0.01" value="{{ $row['quantity'] ?? 1 }}" style="width:100%;min-width:0;padding-left:8px;padding-right:8px" data-qty></td>
                                    <td><input name="items[{{ $i }}][unit_price]" type="number" step="0.01" min="0" value="{{ $row['unit_price'] ?? '' }}" style="width:100%;min-width:0;padding-left:8px;padding-right:8px" data-price></td>
                                    <td><select name="items[{{ $i }}][billing_cycle]" data-cycle style="width:100%;min-width:0;padding-left:8px;padding-right:4px">
                                        @foreach($cycles as $key => [$label])<option value="{{ $key }}" @selected(($row['billing_cycle'] ?? 'one_time') === $key)>{{ $label }}</option>@endforeach
                                    </select></td>
                                    <td style="text-align:right" data-line>0,00</td>
                                    <td><button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" data-remove aria-label="Fjern linje"><i class="fa fa-times"></i></button></td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot>
                                <tr><td colspan="4" style="text-align:right"><strong>Første betaling</strong></td><td style="text-align:right"><strong id="qt-total">0,00</strong></td><td></td></tr>
                                <tr id="qt-recurring-row" hidden><td colspan="4" style="text-align:right;color:var(--st-muted)">Derefter</td><td style="text-align:right;color:var(--st-muted)" id="qt-recurring" colspan="2"></td></tr>
                            </tfoot>
                        </table></div>
                        <button type="button" class="nx-st-btn nx-st-btn--sm" id="qt-add" style="justify-self:start;margin-top:8px"><i class="fa fa-plus"></i> Tilføj linje</button>
                        @error('items')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                    </div>
                    <div class="nx-st-field">
                        <label for="qt-notes">Bemærkninger til kunden <span class="nx-st-opt">valgfrit</span></label>
                        <textarea id="qt-notes" name="notes" rows="4" maxlength="5000" placeholder="Fx leveringstid, betingelser eller hvad prisen dækker.">{{ old('notes', $q?->notes) }}</textarea>
                    </div>
                </div>
            </section>
            <div style="display:grid;gap:16px;align-content:start;order:-1">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-user"></i></span><div><h2>Kunde og produkt</h2></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px 18px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));align-items:start">
                        <div class="nx-st-field">
                            <label>Kunde</label>
                            @include('admin.quotes.partials.customer-picker', ['pickerId' => 'qt-customer', 'mode' => 'select', 'field' => 'customer', 'selected' => ctype_digit((string) $customerValue) ? $customerValue : ($customer->id ?? null)])
                            @error('customer')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                            @if($customer && isset($customer->username))<p class="nx-st-hint"><a href="{{ route('admin.users.view', $customer->id) }}">{{ trim(($customer->name_first ?? '') . ' ' . ($customer->name_last ?? '')) ?: $customer->username }}</a></p>@endif
                        </div>
                        <div class="nx-st-field">
                            <label for="qt-product">Produkt <span class="nx-st-opt">det kunden får</span></label>
                            <select id="qt-product" name="product">
                                <option value="">Intet bestemt produkt</option>
                                @foreach($products as $group)
                                    <optgroup label="{{ $group['group'] }}">
                                        @foreach($group['items'] as $p)
                                            <option value="{{ $p['value'] }}" data-label="{{ $p['label'] }}" data-specs="{{ $p['specs'] }}" data-cycle="{{ $p['cycle'] }}" data-price="{{ $p['price'] === null ? '' : number_format($p['price'], 2, '.', '') }}" @selected($selectedProduct === $p['value'])>{{ $p['name'] }}{{ $p['specs'] ? ' · ' . $p['specs'] : '' }}@if($p['price'] !== null) · {{ number_format($p['price'], 2, ',', '.') }} kr./md.@endif</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <p class="nx-st-hint">Serverpakker tilføjes som en månedlig linje. For EUP Key angiver du selv engangsprisen. Kunden får én ledig nøgle pr. tilbud efter betaling.</p>
                            @error('product')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                        </div>
                        <div class="nx-st-field">
                            <label for="qt-valid">Gælder til</label>
                            <input id="qt-valid" type="date" style="color-scheme:dark" name="valid_until" value="{{ old('valid_until', $q?->valid_until ? \Carbon\Carbon::parse($q->valid_until)->format('Y-m-d') : now()->addDays(14)->format('Y-m-d')) }}">
                        </div>
                        <details class="qt-existing" style="grid-column:1/-1" @if(old('service', $q?->service_type)) open @endif>
                            <summary>Er tilbuddet til en server, kunden allerede har? <span class="nx-st-opt">fx en opgradering</span></summary>
                        <div class="nx-st-field">
                            <label for="qt-service">Kundens nuværende server</label>
                            <select id="qt-service" name="service" data-selected="{{ old('service', $q && $q->service_type ? $q->service_type . ':' . $q->service_id : '') }}">
                                <option value="">Vælg først en kunde</option>
                            </select>
                            <p class="nx-st-hint" id="qt-service-hint">Til tilbud på en server, kunden allerede har, fx en opgradering.</p>
                            @error('service')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                        </div>
                            <div class="qt-upgrade" id="qt-upgrade">
                                <p class="nx-st-hint" style="margin:10px 0 6px"><strong>Opgradering af gameserveren</strong> · tilføjes automatisk, når fakturaen er betalt.</p>
                                <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px">
                                    <div class="nx-st-field"><label for="qt-up-mem">+ RAM (GB)</label><input id="qt-up-mem" type="number" name="upgrade_memory_gb" min="0" max="1024" step="0.5" value="{{ old('upgrade_memory_gb', $q && $q->upgrade_memory ? rtrim(rtrim(number_format($q->upgrade_memory / 1024, 2, '.', ''), '0'), '.') : '') }}" placeholder="0"></div>
                                    <div class="nx-st-field"><label for="qt-up-cpu">+ CPU (%)</label><input id="qt-up-cpu" type="number" name="upgrade_cpu" min="0" max="10000" step="25" value="{{ old('upgrade_cpu', $q && $q->upgrade_cpu ? $q->upgrade_cpu : '') }}" placeholder="0"></div>
                                    <div class="nx-st-field"><label for="qt-up-disk">+ Disk (GB)</label><input id="qt-up-disk" type="number" name="upgrade_disk_gb" min="0" max="10240" step="1" value="{{ old('upgrade_disk_gb', $q && $q->upgrade_disk ? rtrim(rtrim(number_format($q->upgrade_disk / 1024, 2, '.', ''), '0'), '.') : '') }}" placeholder="0"></div>
                                </div>
                                <p class="nx-st-hint" style="margin-top:6px">Månedlige linjer lægges oven i serverens abonnement. Kunden betaler kun forholdsmæssigt for resten af den periode, der allerede er betalt.</p>
                            </div>
                        </details>
                    </div>
                    @if($editable)
                        <div class="nx-st-card-foot" style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end">
                            <button class="nx-st-btn" type="submit" name="send" value="0"><i class="fa fa-save"></i> Gem</button>
                            <button class="nx-st-btn nx-st-btn--primary" type="submit" name="send" value="1"><i class="fa fa-paper-plane"></i> {{ $q && $q->status === 'sent' ? 'Gem og send igen' : 'Gem og send' }}</button>
                        </div>
                    @endif
                </section>
            </div>
        </div>
        </fieldset>
    </form>

    @if($q)
        @include('admin.quotes.partials.delete', ['quote' => $q, 'full' => true])
    @endif
</div>
<script type="application/json" id="qt-services-data">@json((object) $services)</script>
<script>
(function () {
    var services = JSON.parse(document.getElementById('qt-services-data').textContent || '{}');
    var select = document.getElementById('qt-service');
    var hint = document.getElementById('qt-service-hint');
    var picker = document.getElementById('qt-customer');
    var hidden = picker && picker.querySelector('[data-picker-value]');
    function fill(userId) {
        var list = (userId && services[userId]) || [];
        var keep = select.value || select.dataset.selected || '';
        select.innerHTML = '';
        var none = document.createElement('option');
        none.value = '';
        none.textContent = !userId ? 'Vælg først en kunde' : (list.length ? 'Ingen bestemt server' : 'Kunden har ingen servere');
        select.appendChild(none);
        ['Gameserver', 'VPS'].forEach(function (type) {
            var items = list.filter(function (s) { return s.type === type; });
            if (!items.length) return;
            var group = document.createElement('optgroup');
            group.label = type === 'VPS' ? 'VPS' : 'Gameservere';
            items.forEach(function (s) {
                var o = document.createElement('option');
                o.value = s.value; o.textContent = s.label;
                if (s.value === keep) o.selected = true;
                group.appendChild(o);
            });
            select.appendChild(group);
        });
        select.disabled = !userId || !list.length || select.closest('fieldset[disabled]') !== null;
        select.dataset.selected = '';
        hint.textContent = userId && list.length
            ? list.length + (list.length === 1 ? ' server' : ' servere') + ' fundet. Knyt tilbuddet til en af dem, fx til en opgradering.'
            : 'Knyt tilbuddet til en af kundens servere, fx til en opgradering.';
    }
    var upgrade = document.getElementById('qt-upgrade');
    function toggleUpgrade() { if (upgrade) upgrade.hidden = !/^server:/.test(select.value); }
    select.addEventListener('change', toggleUpgrade);
    if (picker) picker.addEventListener('customer-change', function (e) { select.dataset.selected = ''; select.value = ''; fill(e.detail.id); toggleUpgrade(); });
    fill(hidden && hidden.value ? hidden.value : null);
    toggleUpgrade();
})();
(function () {
    var table = document.getElementById('qt-lines');
    if (!table) return;
    var body = table.tBodies[0];
    var fmt = function (n) { return n.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    var suffix = @json(collect($cycles)->map(fn ($c) => $c[1]));
    var order = Object.keys(suffix);
    function recalc() {
        var total = 0, recurring = {};
        Array.prototype.forEach.call(body.rows, function (row) {
            var line = (parseFloat(row.querySelector('[data-qty]').value) || 0) * (parseFloat(row.querySelector('[data-price]').value) || 0);
            var cycle = row.querySelector('[data-cycle]').value;
            row.querySelector('[data-line]').textContent = fmt(line) + (suffix[cycle] || '');
            total += line;
            if (cycle !== 'one_time') recurring[cycle] = (recurring[cycle] || 0) + line;
        });
        var cur = (document.getElementById('qt-currency') || {}).value || 'DKK';
        document.getElementById('qt-total').textContent = fmt(total) + ' ' + cur;
        var parts = order.filter(function (c) { return recurring[c]; }).map(function (c) { return fmt(recurring[c]) + ' ' + cur + suffix[c]; });
        document.getElementById('qt-recurring-row').hidden = !parts.length;
        document.getElementById('qt-recurring').textContent = parts.join(' + ');
    }
    function renumber() {
        Array.prototype.forEach.call(body.rows, function (row, i) {
            row.querySelectorAll('input, select').forEach(function (input) { input.name = input.name.replace(/items\[\d+\]/, 'items[' + i + ']'); });
        });
    }
    table.addEventListener('input', recalc);
    var qtCur = document.getElementById('qt-currency'); if (qtCur) qtCur.addEventListener('change', recalc);
    table.addEventListener('change', recalc);
    table.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-remove]');
        if (!btn || body.rows.length === 1) return;
        btn.closest('tr').remove();
        renumber();
        recalc();
    });
    var add = document.getElementById('qt-add');
    if (add) add.addEventListener('click', function () {
        var row = body.rows[body.rows.length - 1].cloneNode(true);
        row.querySelectorAll('input').forEach(function (input) { input.value = input.hasAttribute('data-qty') ? '1' : ''; });
        row.querySelector('[data-cycle]').value = 'one_time';
        body.appendChild(row);
        renumber();
        recalc();
        row.querySelector('input').focus();
        return row;
    });
    // Picking a package adds it as a monthly line (or fills the first empty line).
    var product = document.getElementById('qt-product');
    if (product) product.addEventListener('change', function () {
        var o = product.selectedOptions[0];
        if (!o || !o.value) return;
        var text = o.dataset.label + (o.dataset.specs ? ' (' + o.dataset.specs + ')' : '');
        var exists = Array.prototype.some.call(body.rows, function (r) { return r.querySelector('input').value === text; });
        if (exists) return;
        var target = Array.prototype.find.call(body.rows, function (r) { return !r.querySelector('input').value && !r.querySelector('[data-price]').value; });
        if (!target) { add.click(); target = body.rows[body.rows.length - 1]; }
        target.querySelector('input').value = text;
        target.querySelector('[data-qty]').value = '1';
        target.querySelector('[data-price]').value = o.dataset.price;
        target.querySelector('[data-cycle]').value = o.dataset.cycle;
        var subject = document.getElementById('qt-subject');
        if (subject && !subject.value) subject.value = 'Tilbud på ' + o.dataset.label;
        recalc();
    });
    recalc();
})();
</script>
<style>.qt-existing{margin-top:4px;padding-top:12px;border-top:1px solid var(--st-line,#2a2d33)}.qt-existing summary{cursor:pointer;font-size:13px;font-weight:600;color:var(--st-muted,#9aa0a6)}.qt-existing[open] summary{margin-bottom:12px}</style>
@endsection
