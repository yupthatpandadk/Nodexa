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
    $rows = old('items', $items->map(fn ($i) => ['description' => $i->description, 'quantity' => rtrim(rtrim(number_format((float) $i->quantity, 2, '.', ''), '0'), '.'), 'unit_price' => number_format((float) $i->unit_price, 2, '.', '')])->all());
    if (count($rows) === 0) { $rows = [['description' => '', 'quantity' => '1', 'unit_price' => '']]; }
    $customerValue = old('customer', $customer->email ?? '');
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

    <form method="POST" action="{{ $q ? route('admin.quotes.update', $q->id) : route('admin.quotes.store') }}">
        @csrf
        @if($q) @method('PATCH') @endif
        <fieldset @disabled(!$editable) style="border:0;padding:0;margin:0;min-width:0">
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <div class="nx-st-field">
                        <label for="qt-subject">Emne</label>
                        <input id="qt-subject" name="subject" required maxlength="160" value="{{ old('subject', $q?->subject) }}" placeholder="Fx Dedikeret Minecraft-server med opsætning">
                    </div>
                    <div class="nx-st-field">
                        <label>Linjer</label>
                        <div style="overflow-x:auto"><table class="nx-mg-table" id="qt-lines" style="min-width:640px;table-layout:fixed">
                            <colgroup><col><col style="width:96px"><col style="width:150px"><col style="width:120px"><col style="width:52px"></colgroup>
                            <thead><tr><th>Beskrivelse</th><th>Antal</th><th>Pris (DKK)</th><th style="text-align:right">I alt</th><th></th></tr></thead>
                            <tbody>
                            @foreach($rows as $i => $row)
                                <tr>
                                    <td><input name="items[{{ $i }}][description]" maxlength="255" value="{{ $row['description'] ?? '' }}" placeholder="Fx 16 GB RAM, 1 måned" style="width:100%"></td>
                                    <td><input name="items[{{ $i }}][quantity]" type="number" step="0.01" min="0.01" value="{{ $row['quantity'] ?? 1 }}" style="width:100%;min-width:0;padding-left:8px;padding-right:8px" data-qty></td>
                                    <td><input name="items[{{ $i }}][unit_price]" type="number" step="0.01" min="0" value="{{ $row['unit_price'] ?? '' }}" style="width:100%;min-width:0;padding-left:8px;padding-right:8px" data-price></td>
                                    <td style="text-align:right" data-line>0,00</td>
                                    <td><button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" data-remove aria-label="Fjern linje"><i class="fa fa-times"></i></button></td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot><tr><td colspan="3" style="text-align:right"><strong>Total</strong></td><td style="text-align:right"><strong id="qt-total">0,00</strong></td><td></td></tr></tfoot>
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
            <div style="display:grid;gap:16px;align-content:start">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-user"></i></span><div><h2>Kunde og gyldighed</h2></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px">
                        <div class="nx-st-field">
                            <label for="qt-customer">Kunde</label>
                            <input id="qt-customer" name="customer" required value="{{ $customerValue }}" placeholder="E-mail, brugernavn eller ID">
                            @error('customer')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                            @if($customer && isset($customer->username))<p class="nx-st-hint"><a href="{{ route('admin.users.view', $customer->id) }}">{{ trim(($customer->name_first ?? '') . ' ' . ($customer->name_last ?? '')) ?: $customer->username }}</a></p>@endif
                        </div>
                        <div class="nx-st-field">
                            <label for="qt-valid">Gælder til</label>
                            <input id="qt-valid" type="date" style="color-scheme:dark" name="valid_until" value="{{ old('valid_until', $q?->valid_until ? \Carbon\Carbon::parse($q->valid_until)->format('Y-m-d') : now()->addDays(14)->format('Y-m-d')) }}">
                        </div>
                    </div>
                    @if($editable)
                        <div class="nx-st-card-foot" style="display:flex;gap:8px;flex-wrap:wrap">
                            <button class="nx-st-btn" type="submit" name="send" value="0"><i class="fa fa-save"></i> Gem</button>
                            <button class="nx-st-btn nx-st-btn--primary" type="submit" name="send" value="1"><i class="fa fa-paper-plane"></i> {{ $q && $q->status === 'sent' ? 'Gem og send igen' : 'Gem og send' }}</button>
                        </div>
                    @endif
                </section>
            </div>
        </div>
        </fieldset>
    </form>

    @if($q && in_array($q->status, ['draft', 'declined', 'expired'], true))
        <form method="POST" action="{{ route('admin.quotes.delete', $q->id) }}" onsubmit="return confirm('Slet tilbuddet?')" style="margin-top:16px">
            @csrf @method('DELETE')
            <button class="nx-st-btn nx-st-btn--danger" type="submit"><i class="fa fa-trash"></i> Slet tilbud</button>
        </form>
    @endif
</div>
<script>
(function () {
    var table = document.getElementById('qt-lines');
    if (!table) return;
    var body = table.tBodies[0];
    var fmt = function (n) { return n.toLocaleString('da-DK', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };
    function recalc() {
        var total = 0;
        Array.prototype.forEach.call(body.rows, function (row) {
            var line = (parseFloat(row.querySelector('[data-qty]').value) || 0) * (parseFloat(row.querySelector('[data-price]').value) || 0);
            row.querySelector('[data-line]').textContent = fmt(line);
            total += line;
        });
        document.getElementById('qt-total').textContent = fmt(total) + ' DKK';
    }
    function renumber() {
        Array.prototype.forEach.call(body.rows, function (row, i) {
            row.querySelectorAll('input').forEach(function (input) { input.name = input.name.replace(/items\[\d+\]/, 'items[' + i + ']'); });
        });
    }
    table.addEventListener('input', recalc);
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
        body.appendChild(row);
        renumber();
        recalc();
        row.querySelector('input').focus();
    });
    recalc();
})();
</script>
@endsection
