@extends('store.client.layout')

@section('client_title', 'Mine services')
@section('client_section', 'services')
@section('client_crumbs')<span>Mine services</span>@endsection

@php
    $money = fn ($value, $currency = 'DKK') => number_format((float) $value, 2, ',', '.') . ($currency === 'DKK' ? ' kr.' : ' ' . $currency);
    $date = fn ($value) => $value ? $value->locale('da')->isoFormat('D. MMM YYYY') : '–';
    $badge = fn ($status) => match ($status) {
        'active' => 'nd-badge-good',
        'pending', 'cancelled' => 'nd-badge-warn',
        'suspended' => 'nd-badge-bad',
        default => 'nd-badge-mute',
    };
    $filterUrl = fn ($value) => route('store.client.services', array_filter(['status' => $value, 'q' => $search]));
@endphp

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'list']) Vis</h2>
        <ul class="nw-filter">
            <li><a href="{{ $filterUrl('') }}" @if($status === '') aria-current="true" @endif>Alle services <span class="nw-count">{{ $counts['all'] }}</span></a></li>
            @foreach($statusLabels as $key => $label)
                <li><a href="{{ $filterUrl($key) }}" @if($status === $key) aria-current="true" @endif>{{ $label }} <span class="nw-count">{{ $counts[$key] }}</span></a></li>
            @endforeach
        </ul>
    </section>
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'plus']) Bestil</h2>
        <ul class="nw-actions">
            <li><a href="{{ route('store.hosting') }}">@include('store.client.dashboard.icon', ['icon' => 'server']) Gameserver</a></li>
            <li><a href="{{ route('store.vps') }}">@include('store.client.dashboard.icon', ['icon' => 'cloud']) VPS</a></li>
        </ul>
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Mine services</h1>
            <p>Alle dine produkter med pris, næste forfaldsdato og status.</p>
        </div>
        <a class="nw-button nw-button-primary" href="{{ route('store.hosting') }}">@include('store.client.dashboard.icon', ['icon' => 'plus']) Bestil ny service</a>
    </div>

    <section class="nw-card">
        <form class="nw-toolbar" method="GET" action="{{ route('store.client.services') }}" role="search">
            @if($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
            <label class="nw-search">
                @include('store.client.dashboard.icon', ['icon' => 'search'])
                <input type="search" name="q" value="{{ $search }}" placeholder="Søg efter navn, produkt eller IP" aria-label="Søg i services">
            </label>
            <span class="nw-dim">{{ $services->count() }} {{ $services->count() === 1 ? 'service' : 'services' }}</span>
        </form>

        @if($services->isEmpty())
            <p class="nd-empty">
                @if($search !== '' || $status !== '')
                    Ingen services matcher. <a href="{{ route('store.client.services') }}">Vis alle</a>
                @else
                    Du har endnu ingen services. <a href="{{ route('store.hosting') }}">Bestil din første server</a>
                @endif
            </p>
        @else
            <table class="nw-table">
                <thead>
                    <tr>
                        <th scope="col">Produkt / service</th>
                        <th scope="col" class="nw-num">Pris</th>
                        <th scope="col">Næste forfald</th>
                        <th scope="col">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($services as $service)
                        <tr>
                            <td>
                                <a class="nw-rowlink nw-service" href="{{ $service->detail_url }}">
                                    <span class="nw-service-icon">@include('store.client.dashboard.icon', ['icon' => $service->icon])</span>
                                    <span>
                                        <strong>{{ $service->name }}</strong>
                                        <small>{{ $service->product }}@if($service->address) · <span class="nw-mono">{{ $service->address }}</span>@endif @if(!$service->owned) · Delt med dig @endif</small>
                                    </span>
                                </a>
                            </td>
                            <td class="nw-num" data-label="Pris">
                                @if(!empty($service->free))
                                    <span class="nd-badge nd-badge-good">Gratis{{ $service->free_until ? ' til ' . $service->free_until : '' }}</span>
                                @elseif($service->amount !== null)
                                    {{ $money($service->amount, $service->currency) }}
                                    <span class="nw-sub">{{ $service->interval_label }}</span>
                                @else
                                    <span class="nw-dim">–</span>
                                @endif
                            </td>
                            <td class="nw-nowrap" data-label="Næste forfald">
                                @if($service->cancel_at)
                                    <span class="nw-sub" style="margin:0">Ophører</span>{{ $date($service->cancel_at) }}
                                @else
                                    {{ $date($service->next_due_at) }}
                                @endif
                            </td>
                            <td data-label="Status"><span class="nd-badge {{ $badge($service->status) }}">{{ $service->status_label }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
