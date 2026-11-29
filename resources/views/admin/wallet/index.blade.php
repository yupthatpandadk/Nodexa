@extends('layouts.admin')
@section('title','Nodexa Wallet')
@section('content-header')
<h1>Nodexa Wallet <small>Kreditsaldo, manuelle tilgodehavender og historik.</small></h1>
<ol class="breadcrumb"><li><a href="{{ route('admin.index') }}">Admin</a></li><li class="active">Wallet</li></ol>
@endsection
@section('content')
<style>
    .nodexa-wallet-page .wallet-options {display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,230px),1fr));gap:12px}
    .nodexa-wallet-page .wallet-option {cursor:pointer;display:block;margin:0;border:1px solid currentColor;border-color:rgba(128,128,128,.35);border-radius:10px;padding:16px;background:transparent;min-width:0}
    .nodexa-wallet-page .wallet-option:has(input:checked) {border-color:var(--nodexa-theme-accent,currentColor);background:color-mix(in srgb,var(--nodexa-theme-accent,currentColor) 9%,transparent)}
    .nodexa-wallet-page .wallet-option input {accent-color:var(--nodexa-theme-accent,auto)}
    .nodexa-wallet-page .wallet-table {margin:0;width:100%;background:transparent!important;color:inherit!important}
    .nodexa-wallet-page .wallet-table th,.nodexa-wallet-page .wallet-table td {background:transparent!important;color:inherit;border-color:rgba(128,128,128,.22)!important;padding:12px 10px;vertical-align:middle;overflow-wrap:anywhere}
    .nodexa-wallet-page .wallet-table tr {background:transparent!important}
    .nodexa-wallet-page .wallet-table tbody tr:hover {background:rgba(128,128,128,.07)!important}
    .nodexa-wallet-page .wallet-amount {white-space:nowrap;font-variant-numeric:tabular-nums}
    .nodexa-wallet-page .wallet-ref {display:inline-block;padding:3px 7px;margin:2px 4px 2px 0;border:1px solid rgba(128,128,128,.35);border-radius:5px;font-weight:600;white-space:nowrap}
    .nodexa-wallet-page .wallet-note {border-left:3px solid var(--nodexa-theme-accent,currentColor);padding:12px 15px;margin:0 0 20px;border-radius:6px;background:rgba(128,128,128,.08)}
    .nodexa-wallet-page .wallet-note p {margin:5px 0 0}
    .nodexa-wallet-page .wallet-subline {display:block;margin-top:3px;font-size:12px;overflow-wrap:anywhere}
    .nodexa-wallet-page .box-title {max-width:100%;white-space:normal}
    .nodexa-wallet-page .wallet-settings-status {display:inline-block;margin:5px 0}
    @media(max-width:767px) {
        .nodexa-wallet-page .wallet-table,.nodexa-wallet-page .wallet-table tbody,.nodexa-wallet-page .wallet-table tr {display:block;width:100%}
        .nodexa-wallet-page .wallet-table thead {position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}
        .nodexa-wallet-page .wallet-table tbody tr {border:1px solid rgba(128,128,128,.25);border-radius:8px;padding:8px 10px;margin-bottom:10px}
        .nodexa-wallet-page .wallet-table td {display:grid;grid-template-columns:minmax(78px,35%) minmax(0,1fr);gap:8px;padding:7px 0!important;border:0!important;text-align:left;white-space:normal}
        .nodexa-wallet-page .wallet-table td[data-label]::before {content:attr(data-label);font-size:12px;font-weight:600;opacity:.8}
        .nodexa-wallet-page .wallet-table td[colspan] {display:block}
        .nodexa-wallet-page .wallet-table td[colspan]::before {display:none}
        .nodexa-wallet-page .wallet-table .wallet-amount {white-space:normal}
        .nodexa-wallet-page .box-footer .btn {width:100%;white-space:normal}
    }
</style>
<div class="nodexa-wallet-page">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="box box-primary">
  <div class="box-header with-border">
    <h3 class="box-title"><i class="fa fa-sliders"></i> Wallet – hvilke produkter må betales med kredit?</h3>
    <span class="wallet-settings-status label {{ $walletAllowsVps ? 'label-success' : 'label-primary' }}">{{ $walletAllowsVps ? 'VPS + Pterodactyl' : 'Kun Pterodactyl' }}</span>
  </div>
  <form method="POST" action="{{ route('admin.wallet.settings') }}">
    @csrf
    <div class="box-body">
      <p class="text-muted" style="margin-bottom:16px">Vælg hvad kundernes Wallet-saldo må bruges til. Begrænsningen gælder også blandede kurve og ubetalte ordrer, og den kontrolleres på serveren før pengene reserveres eller trækkes.</p>
      <div class="wallet-options">
        <label class="wallet-option">
          <input type="radio" name="allow_vps" value="1" {{ old('allow_vps', $walletAllowsVps ? '1' : '0') === '1' ? 'checked' : '' }}>
          <strong style="margin-left:6px">Pterodactyl + VPS</strong>
          <span class="text-muted" style="display:block;margin:8px 0 0 20px;font-weight:normal">Wallet-kredit kan bruges til både gameservere og VPS-hosting.</span>
        </label>
        <label class="wallet-option">
          <input type="radio" name="allow_vps" value="0" {{ old('allow_vps', $walletAllowsVps ? '1' : '0') === '0' ? 'checked' : '' }}>
          <strong style="margin-left:6px">Kun Pterodactyl</strong>
          <span class="text-muted" style="display:block;margin:8px 0 0 20px;font-weight:normal">Wallet-kredit kan kun betale gameservere. VPS-delen betales med Stripe.</span>
        </label>
      </div>
      <p class="help-block" style="margin-top:13px">Eksisterende saldi ændres ikke. Stripe-betalinger og allerede reserverede beløb påvirkes ikke bagudrettet.</p>
    </div>
    <div class="box-footer text-right"><button class="btn btn-primary" type="submit"><i class="fa fa-save"></i> Gem Wallet-indstillinger</button></div>
  </form>
</div>
<div class="row">
  <div class="col-md-5">
    <div class="box box-primary">
      <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-credit-card"></i> Tilføj kundekredit</h3></div>
      <form method="POST" action="{{ route('admin.wallet.credit') }}">
        @csrf
        <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div class="box-body">
          <div class="form-group"><label>Kundens e-mail</label><input class="form-control" name="email" type="email" value="{{ old('email') }}" placeholder="kunde@eksempel.dk"></div>
          <div class="form-group"><label>Alternativt kunde-ID</label><input class="form-control" name="user_id" type="number" min="1" value="{{ old('user_id') }}" placeholder="F.eks. 24"></div>
          <p class="help-block">Angiv mindst én af de to. Hvis du angiver begge, skal de matche samme konto.</p>
          <div class="form-group"><label>Beløb (DKK)</label><input class="form-control" name="amount" type="text" inputmode="decimal" required placeholder="F.eks. 69,00" value="{{ old('amount') }}"></div>
          <div class="form-group"><label>Årsag (gemmes i historikken)</label><textarea class="form-control" name="reason" rows="3" maxlength="500" required>{{ old('reason') }}</textarea></div>
          <p class="help-block">Kredit er ikke en automatisk Stripe-refundering. Brug kun denne formular til godkendte, manuelle tilgodehavender.</p>
        </div>
        <div class="box-footer"><button class="btn btn-primary" type="submit">Tilføj Wallet-kredit</button></div>
      </form>
    </div>
    <div class="wallet-note">
      <strong>Refusion af fejlordre</strong>
      <p>Åbn <a href="{{ route('admin.operations') }}">Operations → Samlede checkouts</a> og vælg kredit til Wallet på en betalt, fejlet ordre. Kontrollér service og kundens samtykke først.</p>
    </div>
  </div>
  <div class="col-md-7">
    <div class="box box-default">
      <div class="box-header with-border"><h3 class="box-title">Kundesaldi</h3></div>
      <div class="box-body table-responsive">
        <table class="table wallet-table">
          <thead><tr><th>Kunde</th><th>Wallet-saldo</th><th>Opdateret</th></tr></thead>
          <tbody>
            @forelse($wallets as $wallet)
            <tr><td data-label="Kunde"><div><strong>#{{ $wallet->user_id }}</strong><small class="wallet-subline">{{ $wallet->email ?: $wallet->username }}</small></div></td>
            <td data-label="Wallet-saldo"><strong class="wallet-amount">{{ number_format($wallet->balance_cents/100,2,',','.') }} DKK</strong></td><td data-label="Opdateret">{{ $wallet->updated_at }}</td></tr>
            @empty<tr><td colspan="3">Ingen wallets oprettet endnu.</td></tr>@endforelse
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<div class="box box-default">
      <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-history"></i> Seneste 100 transaktioner</h3></div>
      <div class="box-body table-responsive">
        <table class="table wallet-table">
          <thead><tr><th>Tid</th><th>Kunde</th><th>Type</th><th>VPS-ID / ordre</th><th>Beløb</th><th>Årsag</th></tr></thead>
          <tbody>
          @forelse($transactions as $transaction)
          <tr>
          <td data-label="Tid">{{ $transaction->created_at }}</td>
          <td data-label="Kunde"><div><strong>#{{ $transaction->user_id }}</strong><small class="wallet-subline">{{ $transaction->email }}</small></div></td>
          <td data-label="Type">{{ ['refund_credit'=>'Refundering','wallet_payment'=>'Wallet-betaling','admin_credit'=>'Manuel kredit','wallet_hold'=>'Reservation','wallet_release'=>'Frigivet reservation'][$transaction->type] ?? $transaction->type }}</td>
          <td data-label="VPS-ID / ordre"><div>
            @forelse($vpsItems->get($transaction->checkout_id, []) as $vpsItem)
                @if($vpsItem->reference_id)
                    <span class="wallet-ref">VPS #{{ $vpsItem->reference_id }}</span>
                @else
                    <span class="text-muted">VPS: ID ikke tildelt</span>
                @endif
            @empty
                <span class="text-muted">—</span>
            @endforelse
            @if($transaction->checkout_id)
                <a class="wallet-subline" href="{{ route('admin.operations') }}#checkout-{{ $transaction->checkout_id }}">{{ $transaction->checkout_number }}</a>
            @endif
          </div></td>
          <td data-label="Beløb"><strong class="wallet-amount {{ $transaction->amount_cents >= 0 ? 'text-success' : 'text-danger' }}">{{ $transaction->amount_cents > 0 ? '+' : '' }}{{ number_format($transaction->amount_cents/100,2,',','.') }} DKK</strong></td>
          <td data-label="Årsag">{{ $transaction->description }}</td></tr>
          @empty<tr><td colspan="6">Ingen transaktioner.</td></tr>@endforelse
          </tbody>
        </table>
      </div>
</div>
</div>
@endsection
