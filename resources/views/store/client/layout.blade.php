{{--
    Shared WHMCS-style Client Area layout, in the Nodexa design.

    Sections a page can fill:
      client_title    page title (browser tab)
      client_section  active top menu item: home, services, billing, support, account
      client_crumbs   breadcrumb items after "Kundeområde" (links or spans)
      client_sidebar  extra panels above the account panels (filters, actions)
      client_content  the page itself
      client_wide     set (to anything) for pages with their own side column;
                      the content then uses the full width without side panels
--}}
@extends('store.layout')

@section('title', trim($__env->yieldContent('client_title', 'Kundeområde')) . ' · Kundeområde')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-dashboard.css') }}?v=4c">
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-whmcs.css') }}?v=7a">
@endpush

@section('content')
@php
    $nwUser = auth()->user();
    $nwWalletCents = 0;
    try {
        $nwWalletCents = app(\Pterodactyl\Services\Nodexa\WalletService::class)->balanceCents((int) $nwUser->id);
    } catch (\Throwable $exception) {
        report($exception);
    }
    try {
        $nwOpenInvoices = \Illuminate\Support\Facades\DB::table('nodexa_invoices')
            ->where('user_id', $nwUser->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where(fn ($q) => $q->whereNull('hidden_from_client')->orWhere('hidden_from_client', false))
            ->orderByRaw("CASE WHEN status = 'overdue' THEN 0 ELSE 1 END")->orderBy('due_at')
            ->get(['id', 'number', 'status', 'total', 'currency', 'due_at']);
    } catch (\Throwable) {
        // Billing tables are optional (e.g. a fresh install before migrations).
        $nwOpenInvoices = collect();
    }
    $nwUnpaid = $nwOpenInvoices->count();
    $nwOverdue = $nwOpenInvoices->where('status', 'overdue')->count();
    $nwSum = fn ($rows) => $rows->groupBy(fn ($i) => $i->currency ?: 'DKK')
        ->map(fn ($g, $cur) => number_format((float) $g->sum('total'), 2, ',', '.') . ($cur === 'DKK' ? ' kr.' : ' ' . $cur))->implode(' og ');
    $nwDue = $nwSum($nwOpenInvoices);
    $nwOverdueDue = $nwSum($nwOpenInvoices->where('status', 'overdue'));
    // Not on the invoice pages themselves, where the invoice is already in front of the customer.
    $nwShowInvoiceAlert = $nwUnpaid > 0 && !request()->routeIs('store.client.invoices*');
    $nwInvoicesUrl = \Illuminate\Support\Facades\Route::has('store.client.invoices')
        ? route('store.client.invoices', ['status' => 'unpaid'])
        : route('store.client.billing') . '#fakturaer';
@endphp
<div class="container nd-dashboard nw">
    <a class="nd-skip" href="#client-main">Gå til indhold</a>
    @include('store.client.partials.topnav', ['section' => trim($__env->yieldContent('client_section', 'home'))])

    <nav class="nw-crumbs" aria-label="Brødkrumme">
        <a href="{{ route('store.client') }}">Kundeområde</a>
        @yield('client_crumbs')
    </nav>

    @if($nwShowInvoiceAlert)
        @php
            $nwFirst = $nwOpenInvoices->first();
            // One invoice to act on (the only one, or the only overdue one): go straight to it.
            $nwTarget = $nwUnpaid === 1 || $nwOverdue === 1 ? $nwFirst : null;
            $nwPayUrl = $nwTarget && \Illuminate\Support\Facades\Route::has('store.client.invoices.show') ? route('store.client.invoices.show', $nwTarget->id) : $nwInvoicesUrl;
        @endphp
        <a class="nw-invoice-alert {{ $nwOverdue ? 'is-overdue' : 'is-unpaid' }}" href="{{ $nwPayUrl }}" role="alert">
            <span class="nw-invoice-alert-icon" aria-hidden="true">@include('store.client.dashboard.icon', ['icon' => $nwOverdue ? 'alert' : 'invoice'])</span>
            <span class="nw-invoice-alert-text">
                <strong>
                    @if($nwOverdue)
                        {{ $nwOverdue === 1 ? 'Du har en forfalden faktura' : 'Du har ' . $nwOverdue . ' forfaldne fakturaer' }} · {{ $nwOverdueDue }}
                    @else
                        {{ $nwUnpaid === 1 ? 'Du har en ubetalt faktura' : 'Du har ' . $nwUnpaid . ' ubetalte fakturaer' }}
                        · {{ $nwDue }}
                    @endif
                </strong>
                <small>
                    @if($nwOverdue)
                        Betal nu, så dine services ikke bliver suspenderet.@if($nwUnpaid > $nwOverdue) I alt {{ $nwUnpaid }} ubetalte fakturaer på {{ $nwDue }}@endif
                    @elseif($nwFirst->due_at)
                        Forfalder {{ \Illuminate\Support\Carbon::parse($nwFirst->due_at)->locale('da')->isoFormat('D. MMMM YYYY') }}. Betal med kort eller kredit.
                    @else
                        Betal med kort eller kredit.
                    @endif
                </small>
            </span>
            <span class="nw-invoice-alert-button">{{ $nwTarget ? 'Betal nu' : 'Se fakturaer' }} @include('store.client.dashboard.icon', ['icon' => 'arrow'])</span>
        </a>
    @endif

    <div class="nw-shell @hasSection('client_wide') nw-shell-wide @endif">
        @sectionMissing('client_wide')
        <aside class="nw-side" aria-label="Sidepaneler">
            @yield('client_sidebar')

            <section class="nw-card nw-info">
                <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'profile']) Dine oplysninger</h2>
                <div class="nw-card-body">
                    <strong>{{ trim($nwUser->name_first . ' ' . $nwUser->name_last) ?: $nwUser->username }}</strong>
                    <span>{{ $nwUser->email }}</span>
                    <span class="nw-dim">Kunde siden {{ \Illuminate\Support\Carbon::parse($nwUser->created_at)->locale('da')->isoFormat('MMMM YYYY') }}</span>
                </div>
                <a class="nw-card-link" href="{{ route('store.client.profile') }}">Opdater oplysninger @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
            </section>

            <section class="nw-card">
                <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'wallet']) Konto</h2>
                <dl class="nw-facts">
                    <div><dt>Kredit</dt><dd>{{ number_format($nwWalletCents / 100, 2, ',', '.') }} kr.</dd></div>
                    <div>
                        <dt>Ubetalte fakturaer</dt>
                        <dd>@if($nwUnpaid > 0)<a href="{{ $nwInvoicesUrl }}" class="nw-alert-link">{{ $nwUnpaid }}</a>@else 0 @endif</dd>
                    </div>
                </dl>
                <a class="nw-card-link" href="{{ route('store.client.wallet') }}">Se kredit @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
            </section>
        </aside>
        @endif

        <main id="client-main" class="nw-main" tabindex="-1">
            @if(session('success'))
                <p class="nw-flash nw-flash-good" role="status">{{ session('success') }}</p>
            @endif
            @if(session('warning'))
                <p class="nw-flash nw-flash-warn" role="status">{{ session('warning') }}</p>
            @endif
            @if(session('error'))
                <p class="nw-flash nw-flash-bad" role="alert">{{ session('error') }}</p>
            @endif
            @if($errors->any())
                <p class="nw-flash nw-flash-bad" role="alert">{{ $errors->first() }}</p>
            @endif
            @yield('client_content')
        </main>
    </div>
</div>
@endsection
