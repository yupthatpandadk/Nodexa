@extends('layouts.admin')

@section('title', 'Kreditnotaer')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php $money = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Kreditnotaer</span></div>
            <h1>Kreditnotaer</h1>
            <p>Kreditnotaer og refunderinger. Opret en ny fra en betalt faktura i Operations Center.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.operations') }}"><i class="fa fa-heartbeat"></i> Operations</a>
    </div>
    <section class="nx-st-card">
        <div class="nx-st-card-body">
            @if($notes->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-undo"></i>Ingen kreditnotaer endnu.</div>
            @else
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <thead><tr><th>Nummer</th><th>Kunde</th><th>Faktura</th><th>Beløb</th><th>Refundering</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach($notes as $note)
                    <tr>
                        <td><strong>{{ $note->number }}</strong><br><small>{{ \Carbon\Carbon::parse($note->created_at)->format('d.m.Y') }}</small></td>
                        <td>{{ trim(($note->name_first ?? '') . ' ' . ($note->name_last ?? '')) ?: $note->username }}<br><small>{{ $note->email }}</small></td>
                        <td><a href="{{ route('admin.credit-notes.create', $note->invoice_id) }}">{{ $note->invoice_number }}</a></td>
                        <td style="white-space:nowrap">{{ $money($note->total) }} {{ $note->currency }}</td>
                        <td>{{ \Pterodactyl\Services\Nodexa\CreditNoteService::METHODS[$note->refund_method] ?? $note->refund_method }}</td>
                        <td>@if($note->refunded_at)<span class="nx-mg-pill nx-mg-pill--good">Refunderet</span>@else<span class="nx-mg-pill nx-mg-pill--warn">Afventer</span>@endif</td>
                        <td><a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.credit-notes.pdf', $note->id) }}" target="_blank"><i class="fa fa-file-pdf-o"></i> PDF</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div style="margin-top:12px">{{ $notes->links() }}</div>
            @endif
        </div>
    </section>
</div>
@endsection
