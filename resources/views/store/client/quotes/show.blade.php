@extends('store.client.layout')

@section('client_title', 'Tilbud ' . $quote->number)
@section('client_section', 'billing')
@section('client_crumbs')
    <a href="{{ route('store.client.quotes') }}">Tilbud</a>
    <span>{{ $quote->number }}</span>
@endsection

@php
    $labels = \Pterodactyl\Services\Nodexa\QuoteService::STATUSES;
    $money = fn ($value) => number_format((float) $value, 2, ',', '.') . ' ' . ($quote->currency ?: 'DKK');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->locale('da')->isoFormat('D. MMMM YYYY') : '–';
    $stamp = match ($quote->status) { 'accepted' => 'good', 'sent' => 'warn', 'declined' => 'bad', default => 'mute' };
    $customerName = trim($customer->name_first . ' ' . $customer->name_last) ?: $customer->username;
    $cycles = \Pterodactyl\Services\Nodexa\QuoteService::CYCLES;
    $totals = \Pterodactyl\Services\Nodexa\QuoteService::totals($items);
    $recurring = \Pterodactyl\Services\Nodexa\QuoteService::recurringText($totals['recurring'], $quote->currency ?: 'DKK');
@endphp

@section('client_sidebar')
    @if($quote->status === 'sent')
        <section class="nw-card nw-pay" id="svar">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'check']) Dit svar</h2>
            <div class="nw-pay-total">
                <span>Pris</span>
                <strong>{{ $money($quote->total) }}</strong>
                @if($recurring)<small>Derefter {{ $recurring }}</small>@endif
                @if($quote->valid_until)<small>Gælder til {{ $date($quote->valid_until) }}</small>@endif
            </div>
            <div class="nw-pay-options">
                <form method="POST" action="{{ route('store.client.quotes.accept', $quote->id) }}" class="nw-form">
                    @csrf
                    <label class="nw-check"><input type="checkbox" name="confirm" value="1" required> <span>Jeg accepterer tilbuddet og de nævnte betingelser.</span></label>
                    <button class="nw-button nw-button-primary" type="submit">@include('store.client.dashboard.icon', ['icon' => 'check']) Accepter tilbud</button>
                </form>
                <details class="nw-decline">
                    <summary>Afvis tilbuddet</summary>
                    <form method="POST" action="{{ route('store.client.quotes.decline', $quote->id) }}" class="nw-form">
                        @csrf
                        <label><span>Hvorfor? <span class="nw-dim">valgfrit</span></span><textarea name="reason" maxlength="500" rows="3" placeholder="Fx for dyrt, eller vi har fundet en anden løsning"></textarea></label>
                        <button class="nw-button nw-button-danger" type="submit">Afvis tilbud</button>
                    </form>
                </details>
            </div>
        </section>
    @elseif($quote->status === 'accepted' && $quote->invoice_id)
        <section class="nw-card">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Faktura</h2>
            <p class="nw-note">Du accepterede tilbuddet {{ $date($quote->accepted_at) }}. Vi går i gang, når fakturaen er betalt.</p>
            <a class="nw-card-link" href="{{ route('store.client.invoices.show', $quote->invoice_id) }}">Gå til fakturaen @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
        </section>
    @elseif($quote->status === 'expired')
        <section class="nw-card">
            <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'clock']) Udløbet</h2>
            <p class="nw-note">Tilbuddet gjaldt til {{ $date($quote->valid_until) }}. Skriv til os, hvis du stadig er interesseret.</p>
        </section>
    @endif
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'overview']) Handlinger</h2>
        <ul class="nw-actions">
            <li><a href="{{ route('store.client.quotes.pdf', [$quote->id, 'download' => 1]) }}">@include('store.client.dashboard.icon', ['icon' => 'download']) Download PDF</a></li>
            <li><button type="button" onclick="window.print()">@include('store.client.dashboard.icon', ['icon' => 'invoice']) Udskriv</button></li>
            <li><a href="{{ route('store.client.tickets.create') }}">@include('store.client.dashboard.icon', ['icon' => 'chat']) Spørgsmål til tilbuddet</a></li>
        </ul>
    </section>
@endsection

@section('client_content')
    <article class="nw-card nw-invoice" aria-labelledby="quote-title">
        <header class="nw-invoice-head">
            <div>
                <strong class="nw-invoice-company">{{ $company['name'] }}</strong>
                @foreach(preg_split('/\r\n|\r|\n/', $company['pay_to']) as $line)
                    @if(trim($line) !== '')<span>{{ $line }}</span>@endif
                @endforeach
            </div>
            <div class="nw-invoice-id">
                <h1 id="quote-title">Tilbud</h1>
                <span class="nw-mono">{{ $quote->number }}</span>
                <span class="nw-stamp nw-stamp-{{ $stamp }}">{{ $labels[$quote->status] ?? $quote->status }}</span>
            </div>
        </header>

        <div class="nw-invoice-meta">
            <div>
                <span>Tilbud til</span>
                <strong>{{ $customerName }}</strong>
                <em>{{ $customer->email }}</em>
            </div>
            <div><span>Emne</span><strong>{{ $quote->subject }}</strong></div>
            @if($product)
                <div><span>Produkt</span><strong>{{ $product }}</strong></div>
            @endif
            @if($service)
                <div><span>{{ $service['type'] }}</span><strong><a href="{{ $service['url'] }}">{{ $service['name'] }}</a></strong></div>
            @endif
            <div><span>Dato</span><strong>{{ $date($quote->sent_at ?? $quote->created_at) }}</strong></div>
            <div><span>Gælder til</span><strong>{{ $date($quote->valid_until) }}</strong></div>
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
                @foreach($items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="nw-num" data-label="Antal">{{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}</td>
                        <td class="nw-num" data-label="Pris">{{ $money($item->unit_price) }}</td>
                        <td class="nw-num" data-label="Beløb">{{ $money($item->total) }}@if(($item->billing_cycle ?? 'one_time') !== 'one_time')<small class="nw-sub">{{ $cycles[$item->billing_cycle][0] ?? '' }}</small>@endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <dl class="nw-totals">
            <div><dt>Subtotal</dt><dd>{{ $money($quote->subtotal) }}</dd></div>
            <div class="nw-total"><dt>{{ $recurring ? 'Første betaling' : 'Total' }}</dt><dd>{{ $money($quote->total) }}</dd></div>
            @if($recurring)
                <div><dt>Derefter</dt><dd>{{ $recurring }}</dd></div>
            @endif
        </dl>

        @if($quote->notes)
            <section class="nw-transactions">
                <h2>Bemærkninger</h2>
                <p class="nw-quote-notes">{!! nl2br(e($quote->notes)) !!}</p>
            </section>
        @endif
        @if($quote->status === 'declined')
            <p class="nw-flash nw-flash-bad">Du afviste tilbuddet {{ $date($quote->declined_at) }}.@if($quote->decline_reason) Begrundelse: {{ $quote->decline_reason }}@endif</p>
        @endif

        @if($company['footer'] !== '')
            <footer class="nw-invoice-foot">{!! nl2br(e($company['footer'])) !!}</footer>
        @endif
    </article>
@endsection
