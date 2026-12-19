@extends('layouts.admin')

@section('title', 'Tilbud')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $labels = \Pterodactyl\Services\Nodexa\QuoteService::STATUSES;
    $badge = ['draft' => '', 'sent' => 'nx-st-badge--warn', 'accepted' => 'nx-st-badge--good', 'declined' => 'nx-st-badge--bad', 'expired' => ''];
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Tilbud</span></div>
            <h1>Tilbud</h1>
            <p>Send et tilbud til en kunde. Når kunden accepterer, oprettes der automatisk en faktura.</p>
        </div>
        <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.quotes.create') }}"><i class="fa fa-plus"></i> Nyt tilbud</a>
    </div>

    <div class="nx-sp-kpis" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:16px">
        <div class="nx-db-kpi"><i class="fa fa-paper-plane-o"></i><span><small>Afventer svar</small><strong>{{ $counts['sent'] ?? 0 }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-check-circle"></i><span><small>Accepteret</small><strong>{{ $counts['accepted'] ?? 0 }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-times-circle"></i><span><small>Afvist</small><strong>{{ $counts['declined'] ?? 0 }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-pencil"></i><span><small>Kladder</small><strong>{{ $counts['draft'] ?? 0 }}</strong></span></div>
    </div>

    @php
        $filterCustomer = $customerId ? $customers->firstWhere('id', $customerId) : null;
        $keep = array_filter(['q' => $search, 'user' => $customerId ?: null]);
    @endphp
    <div class="nx-st-cols">
    <section class="nx-st-card" style="min-width:0">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-file-text-o"></i></span><div><h2>{{ $filterCustomer ? 'Tilbud til ' . $filterCustomer['name'] : 'Alle tilbud' }}</h2>@if($filterCustomer)<p>{{ $filterCustomer['email'] }} · <a href="{{ route('admin.quotes', array_filter(['status' => $status, 'q' => $search])) }}">Vis alle kunder</a></p>@endif</div></div>
        <div class="nx-st-card-body">
            <form method="GET" action="{{ route('admin.quotes') }}" class="qt-search" role="search">
                @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                @if($customerId)<input type="hidden" name="user" value="{{ $customerId }}">@endif
                <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" name="q" value="{{ $search }}" placeholder="Søg i tilbud: nummer, emne eller kunde" aria-label="Søg i tilbud"></div>
                <button class="nx-st-btn" type="submit">Søg</button>
                @if($search !== '')<a class="nx-st-btn nx-st-btn--ghost" href="{{ route('admin.quotes', array_filter(['status' => $status, 'user' => $customerId ?: null])) }}">Ryd</a>@endif
            </form>
            <div class="nx-st-seg nx-st-seg--wrap" style="margin-bottom:14px">
                <a href="{{ route('admin.quotes', $keep) }}" class="nx-st-btn nx-st-btn--sm {{ !$status ? 'nx-st-btn--primary' : '' }}">Alle</a>
                @foreach($labels as $key => $label)
                    <a href="{{ route('admin.quotes', $keep + ['status' => $key]) }}" class="nx-st-btn nx-st-btn--sm {{ $status === $key ? 'nx-st-btn--primary' : '' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
                @endforeach
            </div>
            @if($quotes->isEmpty())
                <div class="nx-db-empty">
                    <span><i class="fa fa-file-text-o"></i></span>
                    @if($search !== '' || $customerId || $status)
                        <h2>Ingen tilbud fundet</h2>
                        <p>{{ $search !== '' ? 'Intet matcher "' . $search . '".' : 'Prøv en anden status eller kunde.' }}</p>
                        <a class="nx-st-btn" href="{{ route('admin.quotes') }}">Vis alle tilbud</a>
                    @else
                        <h2>Ingen tilbud endnu</h2>
                        <p>Brug tilbud til fx større servere, opsætning eller specialaftaler.</p>
                        <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.quotes.create') }}"><i class="fa fa-plus"></i> Nyt tilbud</a>
                    @endif
                </div>
            @else
                <p class="nx-st-hint" style="margin:0 0 10px">{{ $quotes->total() }} {{ $quotes->total() === 1 ? 'tilbud' : 'tilbud' }}{{ $search !== '' ? ' matcher "' . $search . '"' : '' }}</p>
                <div style="overflow-x:auto"><table class="nx-mg-table">
                    <thead><tr><th>Tilbud</th><th>Kunde</th><th>Emne</th><th>Beløb</th><th>Gælder til</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach($quotes as $q)
                        <tr>
                            <td class="nx-st-mono" style="white-space:nowrap">{{ $q->number }}</td>
                            <td><a href="{{ route('admin.quotes', ['user' => $q->user_id]) }}" title="Vis alle tilbud til kunden">{{ trim($q->name_first . ' ' . $q->name_last) ?: $q->username }}</a><br><small style="color:var(--st-dim)">{{ $q->email }}</small></td>
                            <td>{{ $q->subject }}@if($q->product_type)<br><small style="color:var(--st-dim)"><i class="fa fa-cube"></i> {{ $productNames[$q->product_type . ':' . $q->product_id] ?? 'Produkt' }}</small>@endif @if($q->service_type)<br><small style="color:var(--st-dim)"><i class="fa {{ $q->service_type === 'vps' ? 'fa-cloud' : 'fa-server' }}"></i> {{ $serviceNames[$q->service_type . ':' . $q->service_id] ?? ($q->service_type === 'vps' ? 'VPS #' : 'Server #') . $q->service_id }}</small>@endif</td>
                            <td style="white-space:nowrap">{{ number_format((float) $q->total, 2, ',', '.') }} {{ $q->currency }}</td>
                            <td>{{ $q->valid_until ? \Carbon\Carbon::parse($q->valid_until)->format('d.m.Y') : '–' }}</td>
                            <td><span class="nx-st-badge {{ $badge[$q->status] ?? '' }}">{{ $labels[$q->status] ?? $q->status }}</span></td>
                            <td style="white-space:nowrap"><a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.quotes.edit', $q->id) }}">Åbn</a> @include('admin.quotes.partials.delete', ['quote' => $q, 'full' => false])</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <div style="margin-top:12px">{{ $quotes->links() }}</div>
            @endif
        </div>
    </section>

    <section class="nx-st-card" style="min-width:0;align-self:start">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-users"></i></span><div><h2>Kunder</h2><p>Find en kunde, se deres tilbud, eller lav et nyt.</p></div></div>
        <div class="nx-st-card-body">
            @include('admin.quotes.partials.customer-picker', ['pickerId' => 'qt-customers', 'mode' => 'browse'])
        </div>
    </section>
    </div>
<style>
    .qt-search { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
    .qt-search .nx-st-input-icon { flex: 1; min-width: 200px; }
    .qt-search .nx-st-input-icon input { width: 100%; }
</style>
</div>
@endsection
