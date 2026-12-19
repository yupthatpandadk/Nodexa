@extends('layouts.admin')

@section('title', 'Meddelelser')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Meddelelser</span></div>
            <h1>Meddelelser</h1>
            <p>Nyheder, vedligehold og ændringer, som kunderne ser i kundeområdet.</p>
        </div>
        <div class="nx-st-actions">
            <a class="nx-st-btn" href="{{ route('store.client.announcements') }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Se som kunde</a>
            <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.announcements.create') }}"><i class="fa fa-plus"></i> Ny meddelelse</a>
        </div>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-bullhorn"></i></span><div><h2>Alle meddelelser</h2><p>Fastgjorte vises øverst og på kundens forside.</p></div></div>
        <div class="nx-st-card-body">
            @if($announcements->isEmpty())
                <div class="nx-db-empty">
                    <span><i class="fa fa-bullhorn"></i></span>
                    <h2>Ingen meddelelser endnu</h2>
                    <p>Skriv fx om planlagt vedligehold, nye produkter eller prisændringer.</p>
                    <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.announcements.create') }}"><i class="fa fa-plus"></i> Skriv den første</a>
                </div>
            @else
                <div class="nx-st-list">
                    @foreach($announcements as $a)
                        @php $scheduled = $a->published && $a->published_at && \Carbon\Carbon::parse($a->published_at)->isFuture(); @endphp
                        <a href="{{ route('admin.announcements.edit', $a->id) }}" class="nx-st-row">
                            <span class="nx-st-row-avatar"><i class="fa {{ $a->pinned ? 'fa-thumb-tack' : 'fa-bullhorn' }}"></i></span>
                            <span class="nx-st-row-main"><strong>{{ $a->title }}</strong><small>{{ $a->published_at ? \Carbon\Carbon::parse($a->published_at)->format('d.m.Y H:i') : 'Ikke udgivet' }}{{ $a->excerpt ? ' · ' . \Illuminate\Support\Str::limit($a->excerpt, 80) : '' }}</small></span>
                            @if($a->pinned)<span class="nx-st-badge nx-st-badge--accent">Fastgjort</span>@endif
                            @if(!$a->published)
                                <span class="nx-st-badge">Kladde</span>
                            @elseif($scheduled)
                                <span class="nx-st-badge nx-st-badge--warn">Planlagt</span>
                            @else
                                <span class="nx-st-badge nx-st-badge--good">Udgivet</span>
                            @endif
                            <i class="fa fa-angle-right" style="color:var(--st-dim)"></i>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
