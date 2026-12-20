@php $nxCurrencies = \Pterodactyl\Services\Nodexa\Currencies::enabled(); $nxCurrent = \Pterodactyl\Services\Nodexa\Currencies::display(); @endphp
@if(count($nxCurrencies) > 1)
<form method="POST" action="{{ route('store.currency') }}" class="nxCurrencySwitch" style="display:flex;align-items:center;gap:8px;margin:{{ $margin ?? '10px 0 0' }};font-size:11px;color:#7f97b2">
    @csrf
    <label for="nxCurrency{{ $id ?? '' }}">Vis priser i</label>
    <select id="nxCurrency{{ $id ?? '' }}" name="currency" onchange="this.form.submit()" style="background:#06111d;color:#dbe8f5;border:1px solid #203b56;border-radius:7px;padding:4px 6px;font:inherit">
        @foreach($nxCurrencies as $code => $c)<option value="{{ $code }}" @selected($code === $nxCurrent)>{{ $code }}</option>@endforeach
    </select>
    <noscript><button type="submit">OK</button></noscript>
</form>
@if($nxCurrent !== 'DKK')
    <p style="margin:6px 0 0;font-size:10px;color:#6f88a3">Du betaler i DKK. Omregnede priser er vejledende.</p>
@endif
@endif
