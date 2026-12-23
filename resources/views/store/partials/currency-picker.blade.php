{{-- Compact currency picker for the site header. Prices are charged in DKK; other currencies are shown as approximate prices. --}}
@php
    $nxPickCurrencies = \Pterodactyl\Services\Nodexa\Currencies::enabled();
    $nxPickCurrent = \Pterodactyl\Services\Nodexa\Currencies::display();
    $nxPickId = 'nxCur' . \Illuminate\Support\Str::random(5);
@endphp
@if(count($nxPickCurrencies) > 1)
<form method="POST" action="{{ route('store.currency') }}" class="nxCurrencyPicker" title="Vis priser i en anden valuta. Du betaler i DKK.">
    @csrf
    <label for="{{ $nxPickId }}" class="nxCurrencyPickerLabel">{{ $pickerLabel ?? '' }}</label>
    <select id="{{ $nxPickId }}" name="currency" onchange="this.form.submit()" aria-label="Valuta">
        @foreach($nxPickCurrencies as $code => $c)
            <option value="{{ $code }}" @selected($code === $nxPickCurrent)>{{ $code }}</option>
        @endforeach
    </select>
    <noscript><button type="submit">OK</button></noscript>
</form>
@else
<span class="nxCurrencyPicker nxCurrencyPicker--static">{{ $pickerLabel ?? '' }}DKK</span>
@endif
@once
<style>
.nxCurrencyPicker{display:inline-flex;align-items:center;gap:4px;margin:0;font-size:12px;font-weight:720;color:var(--muted,#8fa3bd)}
.nxCurrencyPicker select{appearance:none;-webkit-appearance:none;cursor:pointer;background:transparent url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' fill='none' stroke='%238fa3bd' stroke-width='1.6'%3E%3Cpath d='m1 1 4 4 4-4'/%3E%3C/svg%3E") no-repeat right 8px center;color:var(--text,#f5f8ff);border:1px solid var(--line2,#213b59);border-radius:7px;padding:7px 24px 7px 9px;font:inherit;font-size:12px;font-weight:720;line-height:1}
.nxCurrencyPicker select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6' fill='none' stroke='%238fa3bd' stroke-width='1.6'%3E%3Cpath d='m1 1 4 4 4-4'/%3E%3C/svg%3E")!important;background-repeat:no-repeat!important;background-position:right 8px center!important;padding-right:24px!important}
.nxCurrencyPicker select:focus-visible{outline:2px solid var(--blue,#3d8dff);outline-offset:1px}
.nxCurrencyPicker select option{background:#0b1828;color:#f5f8ff}
.topline .nxCurrencyPicker select{padding:3px 20px 3px 6px;font-size:11px;border-color:transparent;background-position:right 5px center}
.nxCurrencyPickerLabel:empty{display:none}
.nx-ember-drawer-currency{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;margin:4px 0 8px;border-top:1px solid rgba(255,255,255,.08);border-bottom:1px solid rgba(255,255,255,.08);color:#a1a1aa;font-size:13px}
</style>
@endonce
