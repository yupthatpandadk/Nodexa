@extends('layouts.admin')

@section('title', 'Kreditnota for ' . $invoice->number)

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $money = fn ($v) => number_format((float) $v, 2, ',', '.');
    $name = trim(($customer->name_first ?? '') . ' ' . ($customer->name_last ?? '')) ?: ($customer->username ?? 'Kunde');
    $oldLines = old('lines');
    $lines = $oldLines ?: collect($items)->map(fn ($i) => ['description' => $i->description, 'quantity' => (float) $i->quantity, 'unit_price' => (float) $i->unit_price, 'max' => (float) $i->total])->values()->all();
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.credit-notes') }}">Kreditnotaer</a><i class="fa fa-angle-right"></i><span>{{ $invoice->number }}</span></div>
            <h1>Kreditnota for {{ $invoice->number }}</h1>
            <p>{{ $name }} · {{ $customer->email ?? '' }} · Betalt {{ $money($invoice->total) }} {{ $invoice->currency }}@if($invoice->payment_method) med {{ ['stripe' => 'Stripe', 'wallet' => 'Wallet-kredit', 'manual' => 'manuel betaling', 'bank_transfer' => 'bankoverførsel'][$invoice->payment_method] ?? $invoice->payment_method }}@endif</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.operations') }}"><i class="fa fa-heartbeat"></i> Operations</a>
    </div>

    @if(collect($existing)->isNotEmpty())
    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-undo"></i></span><div><h2>Udstedte kreditnotaer</h2><p>Krediteret i alt {{ $money($invoice->total - $remaining) }} {{ $invoice->currency }}.</p></div></div>
        <div class="nx-st-card-body">
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <thead><tr><th>Nummer</th><th>Beløb</th><th>Refundering</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach($existing as $note)
                    <tr>
                        <td><strong>{{ $note->number }}</strong><br><small>{{ \Carbon\Carbon::parse($note->created_at)->format('d.m.Y H:i') }}</small></td>
                        <td style="white-space:nowrap">{{ $money($note->total) }} {{ $note->currency }}</td>
                        <td>{{ \Pterodactyl\Services\Nodexa\CreditNoteService::METHODS[$note->refund_method] ?? $note->refund_method }}@if($note->reason)<br><small>{{ $note->reason }}</small>@endif</td>
                        <td>
                            @if($note->refunded_at)
                                <span class="nx-mg-pill nx-mg-pill--good">Refunderet</span>@if($note->refund_reference && $note->refund_reference !== 'wallet')<br><small>{{ $note->refund_reference }}</small>@endif
                            @else
                                <span class="nx-mg-pill nx-mg-pill--warn">Afventer</span>@if($note->refund_reference)<br><small style="color:#f87171">{{ $note->refund_reference }}</small>@endif
                            @endif
                        </td>
                        <td style="white-space:nowrap">
                            <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.credit-notes.pdf', $note->id) }}" target="_blank"><i class="fa fa-file-pdf-o"></i> PDF</a>
                            @if(!$note->refunded_at && $note->refund_method === 'bank_transfer')
                                <form method="POST" action="{{ route('admin.credit-notes.refund', $note->id) }}" style="display:inline-flex;gap:6px;margin-top:6px">@csrf<input name="reference" maxlength="120" placeholder="Reference (valgfri)" style="width:140px"><button class="nx-st-btn nx-st-btn--sm">Markér overført</button></form>
                            @elseif(!$note->refunded_at && $note->refund_method !== 'none')
                                <form method="POST" action="{{ route('admin.credit-notes.refund', $note->id) }}" style="display:inline">@csrf<button class="nx-st-btn nx-st-btn--sm">Prøv igen</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    </section>
    @endif

    @if(!in_array($invoice->status, ['paid', 'refunded'], true))
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-st-empty"><i class="fa fa-info-circle"></i>Fakturaen er ikke betalt. Annullér den i stedet for at kreditere den.</div></div></section>
    @elseif($remaining <= 0)
        <section class="nx-st-card"><div class="nx-st-card-body"><div class="nx-st-empty"><i class="fa fa-check"></i>Fakturaen er krediteret fuldt ud.</div></div></section>
    @else
    <form method="POST" action="{{ route('admin.credit-notes.store', $invoice->id) }}" id="cn-form">
        @csrf
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-list"></i></span><div><h2>Hvad krediteres?</h2><p>Ret beløbene for en delvis kreditnota. Der kan højst krediteres {{ $money($remaining) }} {{ $invoice->currency }} mere.</p></div>
                <button type="button" class="nx-st-btn nx-st-btn--sm" id="cn-full">Hele fakturaen</button></div>
            <div class="nx-st-card-body" style="display:grid;gap:10px">
                <div id="cn-lines" style="display:grid;gap:8px">
                    @foreach($lines as $i => $line)
                    <div class="cn-line" style="display:grid;grid-template-columns:minmax(0,1fr) 80px 120px 34px;gap:8px;align-items:center">
                        <input name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}" maxlength="255" placeholder="Beskrivelse" aria-label="Beskrivelse">
                        <input name="lines[{{ $i }}][quantity]" value="{{ $line['quantity'] ?? 1 }}" type="number" step="0.01" min="0.01" aria-label="Antal" data-q>
                        <input name="lines[{{ $i }}][unit_price]" value="{{ $line['unit_price'] ?? '' }}" type="number" step="0.01" min="0" aria-label="Stykpris" data-p>
                        <button type="button" class="nx-st-btn nx-st-btn--sm" data-remove aria-label="Fjern linje"><i class="fa fa-times"></i></button>
                    </div>
                    @endforeach
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                    <button type="button" class="nx-st-btn nx-st-btn--sm" id="cn-add"><i class="fa fa-plus"></i> Tilføj linje</button>
                    <strong>Kreditnota i alt: <span id="cn-total">0,00</span> {{ $invoice->currency }}</strong>
                </div>
                @error('lines')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-money"></i></span><div><h2>Refundering</h2><p>Hvordan kunden får pengene tilbage.</p></div></div>
            <div class="nx-st-card-body" style="display:grid;gap:12px">
                @foreach($methods as $key => $label)
                <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer">
                    <input type="radio" name="refund_method" value="{{ $key }}" @checked(old('refund_method', array_key_first($methods)) === $key) style="margin-top:3px">
                    <span><strong>{{ $label }}</strong><br><small class="nx-st-hint">{{ ['wallet' => 'Beløbet lægges på kundens Wallet og kan bruges på næste faktura.', 'stripe' => 'Stripe sender beløbet tilbage til det kort, MobilePay eller PayPal der blev brugt. Tager typisk 5-10 dage.', 'bank_transfer' => 'Du overfører selv beløbet og markerer det bagefter.', 'none' => 'Kun en regnskabsmæssig rettelse. Kunden får ingen penge.'][$key] }}</small></span>
                </label>
                @endforeach
                <div class="nx-st-field">
                    <label for="cn-reason">Årsag (vises på kreditnotaen)</label>
                    <input id="cn-reason" name="reason" maxlength="500" value="{{ old('reason') }}" placeholder="Fx nedetid i april">
                </div>
                <div><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-undo"></i> Opret kreditnota</button></div>
            </div>
        </section>
    </form>
    <script>
    (function () {
        var box = document.getElementById('cn-lines'), totalEl = document.getElementById('cn-total');
        var original = @json(collect($items)->map(fn ($i) => ['description' => $i->description, 'quantity' => (float) $i->quantity, 'unit_price' => (float) $i->unit_price])->values());
        var fmt = function (n) { return n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
        function renumber() {
            box.querySelectorAll('.cn-line').forEach(function (row, i) {
                row.querySelectorAll('input').forEach(function (el) { el.name = el.name.replace(/lines\[\d+\]/, 'lines[' + i + ']'); });
            });
        }
        function total() {
            var t = 0;
            box.querySelectorAll('.cn-line').forEach(function (row) {
                t += (parseFloat(row.querySelector('[data-q]').value) || 0) * (parseFloat(row.querySelector('[data-p]').value) || 0);
            });
            totalEl.textContent = fmt(t);
        }
        function add(line) {
            var row = (box.querySelector('.cn-line') || null);
            var tpl = document.createElement('div');
            tpl.className = 'cn-line';
            tpl.style.cssText = 'display:grid;grid-template-columns:minmax(0,1fr) 80px 120px 34px;gap:8px;align-items:center';
            tpl.innerHTML = '<input name="lines[0][description]" maxlength="255" placeholder="Beskrivelse" aria-label="Beskrivelse"><input name="lines[0][quantity]" type="number" step="0.01" min="0.01" value="1" aria-label="Antal" data-q><input name="lines[0][unit_price]" type="number" step="0.01" min="0" aria-label="Stykpris" data-p><button type="button" class="nx-st-btn nx-st-btn--sm" data-remove aria-label="Fjern linje"><i class="fa fa-times"></i></button>';
            if (line) {
                tpl.children[0].value = line.description; tpl.children[1].value = line.quantity; tpl.children[2].value = line.unit_price;
            }
            box.appendChild(tpl); renumber(); total();
        }
        box.addEventListener('input', total);
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-remove]');
            if (!b) return;
            if (box.querySelectorAll('.cn-line').length > 1) { b.closest('.cn-line').remove(); renumber(); total(); }
        });
        document.getElementById('cn-add').addEventListener('click', function () { add(null); });
        document.getElementById('cn-full').addEventListener('click', function () { box.innerHTML = ''; original.forEach(add); });
        total();
    })();
    </script>
    @endif
</div>
@endsection
