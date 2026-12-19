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
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-whmcs.css') }}?v=1b">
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
    $nwUnpaid = \Illuminate\Support\Facades\DB::table('nodexa_invoices')
        ->where('user_id', $nwUser->id)
        ->whereIn('status', ['unpaid', 'overdue'])
        ->where(fn ($q) => $q->whereNull('hidden_from_client')->orWhere('hidden_from_client', false))
        ->count();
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
                <a class="nw-card-link" href="{{ route('store.client.wallet') }}">Se Wallet @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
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
