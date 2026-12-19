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

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-file-text-o"></i></span><div><h2>Alle tilbud</h2></div></div>
        <div class="nx-st-card-body">
            <div class="nx-st-seg nx-st-seg--wrap" style="margin-bottom:14px">
                <a href="{{ route('admin.quotes') }}" class="nx-st-btn nx-st-btn--sm {{ !$status ? 'nx-st-btn--primary' : '' }}">Alle</a>
                @foreach($labels as $key => $label)
                    <a href="{{ route('admin.quotes', ['status' => $key]) }}" class="nx-st-btn nx-st-btn--sm {{ $status === $key ? 'nx-st-btn--primary' : '' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
                @endforeach
            </div>
            @if($quotes->isEmpty())
                <div class="nx-db-empty">
                    <span><i class="fa fa-file-text-o"></i></span>
                    <h2>Ingen tilbud{{ $status ? ' med denne status' : ' endnu' }}</h2>
                    <p>Brug tilbud til fx større servere, opsætning eller specialaftaler.</p>
                    <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.quotes.create') }}"><i class="fa fa-plus"></i> Nyt tilbud</a>
                </div>
            @else
                <div style="overflow-x:auto"><table class="nx-mg-table">
                    <thead><tr><th>Tilbud</th><th>Kunde</th><th>Emne</th><th>Beløb</th><th>Gælder til</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach($quotes as $q)
                        <tr>
                            <td class="nx-st-mono">{{ $q->number }}</td>
                            <td>{{ trim($q->name_first . ' ' . $q->name_last) ?: $q->username }}<br><small style="color:var(--st-dim)">{{ $q->email }}</small></td>
                            <td>{{ $q->subject }}</td>
                            <td>{{ number_format((float) $q->total, 2, ',', '.') }} {{ $q->currency }}</td>
                            <td>{{ $q->valid_until ? \Carbon\Carbon::parse($q->valid_until)->format('d.m.Y') : '–' }}</td>
                            <td><span class="nx-st-badge {{ $badge[$q->status] ?? '' }}">{{ $labels[$q->status] ?? $q->status }}</span></td>
                            <td><a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.quotes.edit', $q->id) }}">Åbn</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <div style="margin-top:12px">{{ $quotes->links() }}</div>
            @endif
        </div>
    </section>
</div>
@endsection
