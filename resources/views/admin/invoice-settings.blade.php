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
