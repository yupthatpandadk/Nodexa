@extends('store.client.layout')

@section('client_title', 'Faktura ' . $invoice->number)
@section('client_section', 'billing')
@section('client_crumbs')
    <a href="{{ route('store.client.invoices') }}">Fakturaer</a>
    <span>{{ $invoice->number }}</span>
@endsection

@php
    $money = fn ($value) => number_format((float) $value, 2, ',', '.') . ' ' . ($invoice->currency ?: 'DKK');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMMM YYYY') : '–';
    $open = in_array($invoice->status, ['unpaid', 'overdue'], true);
    $stamp = match ($invoice->status) {
        'paid' => 'good',
        'overdue' => 'bad',
        'unpaid' => 'warn',
        default => 'mute',
    };
    $methods = ['stripe' => 'Kort (Stripe)', 'wallet' => 'Wallet-kredit', 'manual' => 'Manuel betaling', 'bank_transfer' => 'Bankoverførsel', 'discount' => 'Rabat'];
    $customerName = trim($customer->name_first . ' ' . $customer->name_last) ?: $customer->username;
@endphp

@section('client_sidebar')
    @if($open)
        <section class="nw-card nw-pay" id="betal">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'card']) Betal fakturaen</h2>
            <div class="nw-pay-total">
                <span>Til betaling</span>
                <strong>{{ $money($invoice->total) }}</strong>
                <small>{{ $invoice->status === 'overdue' ? 'Forfaldt' : 'Forfalder' }} {{ $date($invoice->due_at) }}</small>
            </div>
            <div class="nw-pay-options">
                @if(($autopayMethod ?? null) && $autopayMethod->autopay && !$options['checkout_order'])
                    @if($invoice->autopay_error ?? null)
                        <p class="nw-flash nw-flash-bad">{{ $invoice->autopay_error === 'processing' ? 'Betalingen med ' . \Pterodactyl\Services\Nodexa\AutoPayService::label($autopayMethod) . ' behandles.' : 'Automatisk betaling fejlede: ' . $invoice->autopay_error }}</p>
                    @elseif($invoice->status === 'unpaid')
                        <p class="nw-dim">Trækkes automatisk på {{ \Pterodactyl\Services\Nodexa\AutoPayService::label($autopayMethod) }} {{ $date($invoice->due_at) }}. Du kan også betale nu.</p>
                    @endif
                @endif
                @if($options['checkout_order'])
                    <p class="nw-dim">Fakturaen hører til en ordre. Betal den fra ordresiden, så din service bliver oprettet.</p>
                    <a class="nw-button nw-button-primary" href="{{ route('store.cart.order', $options['checkout_order']) }}">Gå til ordren</a>
                @else
                    @if($options['card'])
                        <form method="POST" action="{{ route('store.client.invoices.pay.card', $invoice->id) }}">
                            @csrf
                            <button class="nw-button nw-button-primary" type="submit">@include('store.client.dashboard.icon', ['icon' => 'card']) Betal med {{ $options['card_label'] ?? 'kort' }}</button>
                        </form>
                    @endif
                    @if($options['wallet_allowed'])
                        <form method="POST" action="{{ route('store.client.invoices.pay.wallet', $invoice->id) }}"
                              onsubmit="return confirm('Betal {{ $money($invoice->total) }} med din Wallet-kredit?');">
                            @csrf
                            <button class="nw-button" type="submit" @disabled(!$options['wallet_enough'])>
                                @include('store.client.dashboard.icon', ['icon' => 'wallet']) Betal med kredit
                            </button>
                        </form>
                        <p class="nw-dim">
                            Din kredit: {{ number_format($options['wallet_balance_cents'] / 100, 2, ',', '.') }} kr.
                            @unless($options['wallet_enough']) Ikke nok til hele fakturaen. @endunless
                        </p>
                    @endif
                    @if($options['bank'])
                        <details class="nw-decline nw-bank" @if($options['transfer_reported_at']) open @endif>
                            <summary>Betal med bankoverførsel</summary>
                            <dl class="nw-bank-details">
                                <div><dt>Beløb</dt><dd>{{ $money($invoice->total) }}</dd></div>
                                <div><dt>Tekst til modtager</dt><dd class="nw-mono">{{ $invoice->number }}</dd></div>
                            </dl>
                            <p class="nw-bank-text">{!! nl2br(e($options['bank_details'])) !!}</p>
                            @if($options['transfer_reported_at'])
                                <p class="nw-dim">Du meldte overførslen {{ $date($options['transfer_reported_at']) }}. Vi markerer fakturaen som betalt, når pengene er modtaget.</p>
                            @else
                                <form method="POST" action="{{ route('store.client.invoices.transfer', $invoice->id) }}">
                                    @csrf
                                    <button class="nw-button" type="submit">Jeg har overført beløbet</button>
                                </form>
                                <p class="nw-dim">Husk fakturanummeret som tekst, så vi kan finde betalingen.</p>
                            @endif
                        </details>
                    @endif
                    @if(!$options['card'] && !$options['bank'] && !($options['wallet_allowed'] && $options['wallet_enough']))
                        <p class="nw-dim">Fakturaen kan ikke betales online lige nu. <a href="{{ route('store.client.tickets.create') }}">Kontakt support</a>, så hjælper vi.</p>
                    @endif
                @endif
            </div>
        </section>
    @endif
    @if(collect($creditNotes ?? [])->isNotEmpty())
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Kreditnotaer</h2>
        <ul class="nw-credit-notes">
            @foreach($creditNotes as $note)
                <li>
                    <a href="{{ route('store.client.invoices.credit-note', [$invoice->id, $note->id]) }}" target="_blank" rel="noopener"><strong>{{ $note->number }}</strong></a>
                    <span>{{ $money($note->total) }}</span>
                    <small class="nw-dim">{{ ['wallet' => 'Lagt på din kredit', 'stripe' => 'Tilbageført til din betalingsmetode', 'bank_transfer' => $note->refunded_at ? 'Overført til din bank' : 'Overføres til din bank', 'none' => 'Rettelse'][$note->refund_method] ?? '' }}@if($note->refunded_at) · {{ $date($note->refunded_at) }}@else · afventer @endif</small>
                </li>
            @endforeach
        </ul>
    </section>
    @endif
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'overview']) Handlinger</h2>
        <ul class="nw-actions">
            <li><a href="{{ route('store.client.invoices.pdf', [$invoice->id, 'download' => 1]) }}">@include('store.client.dashboard.icon', ['icon' => 'download']) Download PDF</a></li>
            <li><a href="{{ route('store.client.invoices.pdf', $invoice->id) }}" target="_blank" rel="noopener">@include('store.client.dashboard.icon', ['icon' => 'external']) Åbn PDF</a></li>
            <li><button type="button" onclick="window.print()">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Udskriv</button></li>
            @if($service)
                <li><a href="{{ route('store.client.services.show', $service) }}">@include('store.client.dashboard.icon', ['icon' => 'server']) Gå til servicen</a></li>
            @endif
            <li><a href="{{ route('store.client.tickets.create') }}">@include('store.client.dashboard.icon', ['icon' => 'chat']) Spørgsmål til fakturaen</a></li>
        </ul>
    </section>
@endsection

@section('client_content')
    <article class="nw-card nw-invoice" aria-labelledby="invoice-title">
        <header class="nw-invoice-head">
            <div>
                <strong class="nw-invoice-company">{{ $company['name'] }}</strong>
                @foreach(preg_split('/\r\n|\r|\n/', $company['pay_to']) as $line)
                    @if(trim($line) !== '')<span>{{ $line }}</span>@endif
                @endforeach
            </div>
            <div class="nw-invoice-id">
                <h1 id="invoice-title">Faktura</h1>
                <span class="nw-mono">{{ $invoice->number }}</span>
                <span class="nw-stamp nw-stamp-{{ $stamp }}">{{ $labels[$invoice->status] ?? $invoice->status }}</span>
            </div>
        </header>

        <div class="nw-invoice-meta">
            <div>
                <span>Faktureres til</span>
                <strong>{{ $customerName }}</strong>
                <em>{{ $customer->email }}</em>
            </div>
            <div><span>Fakturadato</span><strong>{{ $date($invoice->created_at) }}</strong></div>
            <div><span>Forfaldsdato</span><strong>{{ $date($invoice->due_at) }}</strong></div>
            @if($invoice->status === 'paid')
                <div><span>Betalt</span><strong>{{ $date($invoice->paid_at) }}</strong></div>
            @endif
        </div>

        <table class="nw-table nw-invoice-items">
            <thead>
                <tr>
                    <th scope="col">Beskrivelse</th>
                    <th scope="col" class="nw-num">Antal</th>
                    <th scope="col" class="nw-num">Pris</th>
                    <th scope="col" class="nw-num">Beløb</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="nw-num" data-label="Antal">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}</td>
                        <td class="nw-num" data-label="Pris">{{ $money($item->unit_price) }}</td>
                        <td class="nw-num" data-label="Beløb">{{ $money($item->total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="nw-dim">Ingen linjer.</td></tr>
                @endforelse
            </tbody>
        </table>

        <dl class="nw-totals">
            <div><dt>Subtotal</dt><dd>{{ $money($invoice->subtotal) }}</dd></div>
            @if((float) ($invoice->discount ?? 0) > 0)
                <div><dt>Rabat</dt><dd>− {{ $money($invoice->discount) }}</dd></div>
            @endif
            @if((float) ($invoice->tax ?? 0) > 0)
                <div><dt>Moms</dt><dd>{{ $money($invoice->tax) }}</dd></div>
            @endif
            <div class="nw-total"><dt>Total</dt><dd>{{ $money($invoice->total) }}</dd></div>
            @php $vat = \Pterodactyl\Services\Nodexa\InvoiceSettings::invoiceVat($invoice); @endphp
            @if($vat)
                <div class="nw-vat"><dt>Heraf moms {{ \Pterodactyl\Services\Nodexa\InvoiceSettings::rateLabel($vat['rate']) }}</dt><dd>{{ $money($vat['vat']) }}</dd></div>
                <div class="nw-vat"><dt>Beløb uden moms</dt><dd>{{ $money($vat['net']) }}</dd></div>
            @endif
        </dl>

        @if($invoice->status === 'paid')
            <section class="nw-transactions">
                <h2>Betaling</h2>
                <table class="nw-table">
                    <thead><tr><th scope="col">Dato</th><th scope="col">Metode</th><th scope="col">Reference</th><th scope="col" class="nw-num">Beløb</th></tr></thead>
                    <tbody>
                        <tr>
                            <td data-label="Dato">{{ $date($invoice->paid_at) }}</td>
                            <td data-label="Metode">{{ $methods[$invoice->payment_method] ?? ($invoice->payment_method ?: '–') }}</td>
                            <td data-label="Reference" class="nw-mono">{{ $invoice->payment_reference ? \Illuminate\Support\Str::limit($invoice->payment_reference, 28) : '–' }}</td>
                            <td class="nw-num" data-label="Beløb">{{ $money($invoice->total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        @endif

        @if($company['footer'] !== '')
            <footer class="nw-invoice-foot">{!! nl2br(e($company['footer'])) !!}</footer>
        @endif
    </article>
@endsection
