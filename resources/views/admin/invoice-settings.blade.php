@extends('layouts.admin')

@section('title', 'Fakturaindstillinger')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $s = $settings;
    $rate = (float) old('vat_rate', $s['vat_rate']);
    $example = 100;
    $exampleVat = $rate > 0 ? round($example * $rate / (100 + $rate), 2) : 0;
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Fakturaindstillinger</span></div>
            <h1>Fakturaindstillinger</h1>
            <p>Firmaoplysninger, CVR og moms på fakturaer, tilbud, PDF'er og mails.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.quotes') }}"><i class="fa fa-file-text-o"></i> Tilbud</a>
    </div>

    <form method="POST" action="{{ route('admin.invoice-settings.update') }}">
        @csrf
        @method('PATCH')
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-building"></i></span><div><h2>Firma</h2><p>Står øverst på fakturaer og tilbud.</p></div></div>
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <div class="nx-st-field">
                        <label for="is-company">Firmanavn</label>
                        <input id="is-company" name="company" required maxlength="120" value="{{ old('company', $s['company']) }}">
                        @error('company')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                    </div>
                    <div class="nx-st-field">
                        <label for="is-payto">Adresse og kontakt</label>
                        <textarea id="is-payto" name="pay_to" rows="4" maxlength="1000" placeholder="Gade 1&#10;1000 København K&#10;kontakt@nordicnode.org">{{ old('pay_to', $s['pay_to']) }}</textarea>
                    </div>
                    <div class="nx-st-field">
                        <label for="is-cvr">CVR-nummer <span class="nx-st-opt">valgfrit</span></label>
                        <input id="is-cvr" name="cvr" maxlength="20" value="{{ old('cvr', $s['cvr']) }}" placeholder="12345678" inputmode="numeric">
                        @error('cvr')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                    </div>
                    <div class="nx-st-field">
                        <label for="is-footer">Fodnote <span class="nx-st-opt">valgfrit</span></label>
                        <textarea id="is-footer" name="footer" rows="3" maxlength="1000" placeholder="Fx bankoplysninger eller betalingsbetingelser">{{ old('footer', $s['footer']) }}</textarea>
                    </div>
                </div>
            </section>
            <div style="display:grid;gap:16px;align-content:start">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-percent"></i></span><div><h2>Moms</h2><p>Dine priser er inkl. moms.</p></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px">
                        <div class="nx-st-field">
                            <label for="is-vat">Momssats (%)</label>
                            <input id="is-vat" type="number" name="vat_rate" min="0" max="100" step="0.01" value="{{ old('vat_rate', $s['vat_rate'] > 0 ? rtrim(rtrim(number_format($s['vat_rate'], 2, '.', ''), '0'), '.') : '') }}" placeholder="0">
                            <p class="nx-st-hint">Dansk moms er 25 %. Lad feltet stå tomt eller 0, hvis du ikke er momsregistreret.</p>
                            @error('vat_rate')<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                        </div>
                        <div class="nx-st-alert nx-st-alert--info" style="margin:0"><i class="fa fa-info-circle"></i><p>
                            @if($rate > 0)
                                Eksempel: en faktura på {{ number_format($example, 2, ',', '.') }} kr. viser <strong>heraf moms {{ number_format($exampleVat, 2, ',', '.') }} kr.</strong> og {{ number_format($example - $exampleVat, 2, ',', '.') }} kr. uden moms. Kunden betaler stadig {{ number_format($example, 2, ',', '.') }} kr.
                            @else
                                Uden momssats vises der ingen moms på fakturaerne.
                            @endif
                        </p></div>
                        <p class="nx-st-hint">Betalte fakturaer gemmer momsen, så en senere ændring af satsen ikke ændrer gamle fakturaer.</p>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-credit-card"></i></span><div><h2>Betalingsmetoder</h2><p>Hvad kunderne kan betale med.</p></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px">
                        <div class="nx-st-field">
                            <label>Via Stripe</label>
                            @php $methods = old('stripe_methods', array_filter(explode(',', $s['stripe_methods']))); @endphp
                            @foreach(\Pterodactyl\Services\Nodexa\InvoiceSettings::STRIPE_METHODS as $key => $label)
                                <label style="display:flex;gap:8px;align-items:center;font-weight:500"><input type="checkbox" name="stripe_methods[]" value="{{ $key }}" @checked(in_array($key, $methods, true))> {{ $label }}</label>
                            @endforeach
                            <p class="nx-st-hint">MobilePay og PayPal skal også slås til i Stripe Dashboard → Settings → Payment methods. Vælger du ingen, viser Stripe de metoder, der er slået til dér.</p>
                        </div>
                        <label class="nx-st-switch"><span><strong>Bankoverførsel</strong><small>Kunden overfører selv, og du markerer fakturaen som betalt under Operations.</small></span><input type="hidden" name="bank_enabled" value="0"><input type="checkbox" name="bank_enabled" value="1" @checked(old('bank_enabled', $s['bank_enabled']))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        <div class="nx-st-field">
                            <label for="is-bank">Bankoplysninger</label>
                            <textarea id="is-bank" name="bank_details" rows="4" maxlength="1000" placeholder="Reg.nr. 1234 · Kontonr. 1234567890&#10;IBAN DK00 1234 1234 5678 90 · BIC DABADKKK">{{ old('bank_details', $s['bank_details']) }}</textarea>
                        </div>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-bell"></i></span><div><h2>Rykkere og lukning</h2><p>Hvad der sker, når en faktura ikke bliver betalt. Dage tælles fra forfaldsdatoen.</p></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
                        <div class="nx-st-field">
                            <label for="is-suspend">Suspendér efter (dage)</label>
                            <input id="is-suspend" name="suspend_days" type="number" min="0" max="365" value="{{ old('suspend_days', $s['suspend_days']) }}">
                            <p class="nx-st-hint">0 = samme dag som fakturaen forfalder.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="is-fee">Rykkergebyr (kr.)</label>
                            <input id="is-fee" name="late_fee" type="number" min="0" max="10000" step="0.01" value="{{ old('late_fee', $s['late_fee']) }}">
                            <p class="nx-st-hint">0 = slået fra. Højst 100 kr. pr. rykker efter dansk lov. Momsfrit.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="is-feedays">Rykkergebyr efter (dage)</label>
                            <input id="is-feedays" name="late_fee_days" type="number" min="1" max="365" value="{{ old('late_fee_days', $s['late_fee_days']) }}">
                            <p class="nx-st-hint">Kunden skal have mindst 10 dage til at betale en rykker.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="is-term">Luk servicen efter (dage)</label>
                            <input id="is-term" name="terminate_days" type="number" min="0" max="365" value="{{ old('terminate_days', $s['terminate_days']) }}">
                            <p class="nx-st-hint">0 = aldrig automatisk. Kunden varsles 3 dage før. Gameserver-filer slettes ikke.</p>
                        </div>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-envelope"></i></span><div><h2>Mails</h2></div></div>
                    <div class="nx-st-card-body">
                        <label class="nx-st-switch"><span><strong>Fakturamails</strong><small>Nye fakturaer, påmindelser, forfaldne fakturaer, kvitteringer og tilbud.</small></span><input type="hidden" name="emails" value="0"><input type="checkbox" name="emails" value="1" @checked(old('emails', $s['emails']))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    </div>
                    <div class="nx-st-card-foot"><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> Gem indstillinger</button></div>
                </section>
            </div>
        </div>
    </form>
</div>
@endsection
