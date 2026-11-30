@extends('layouts.admin')

@section('title')
    Locations &rarr; {{ $location->short }}
@endsection

@section('content-header')
@endsection

@section('content')
@php $serverTotal = $location->nodes->sum(fn ($n) => $n->servers->count()); @endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent1">
<link rel="stylesheet" href="{{ asset('css/nodexa-databases.css') }}?v=1a">
<link rel="stylesheet" href="{{ asset('css/nodexa-locations.css') }}?v=1a">

<div class="nx-st nx-db nx-lo">
    <div class="nx-st-head">
        <div class="nx-lo-title">
            @include('partials.admin.location-flag', ['short' => $location->short, 'class' => 'nx-lo-flag--lg'])
            <div>
                <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.locations') }}">Locations</a><i class="fa fa-angle-right"></i><span>{{ $location->short }}</span></div>
                <h1>{{ $location->short }}</h1>
                <p>{{ $location->long ?: 'Ingen beskrivelse' }}</p>
            </div>
        </div>
        <a href="{{ route('admin.locations') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle locations</a>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-hashtag"></i><span><small>ID</small><strong>{{ $location->id }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-sitemap"></i><span><small>Nodes</small><strong>{{ $location->nodes->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-gamepad"></i><span><small>Servere</small><strong>{{ $serverTotal }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-sitemap"></i></span>
                <div><h2>Nodes</h2><p>Nodes placeret i denne location.</p></div>
                <a href="{{ route('admin.nodes.new') }}" class="nx-st-btn nx-st-btn--sm"><i class="fa fa-plus"></i> Ny node</a>
            </div>
            <div class="nx-st-card-body">
                @if($location->nodes->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-sitemap"></i>Ingen nodes her endnu. Vælg denne location, når du opretter eller redigerer en node.</div>
                @else
                    <div class="nx-lo-nodes">
                        @foreach($location->nodes as $node)
                            <a href="{{ route('admin.nodes.view', $node->id) }}" class="nx-st-row">
                                <span class="nx-st-row-avatar"><i class="fa fa-server"></i></span>
                                <span class="nx-st-row-main"><strong>{{ $node->name }}</strong><small class="nx-st-mono">{{ $node->fqdn }}</small></span>
                                <span class="nx-st-badge">{{ $node->servers->count() }} {{ $node->servers->count() === 1 ? 'server' : 'servere' }}</span>
                                <i class="fa fa-angle-right" style="color:var(--st-dim)"></i>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <form action="{{ route('admin.locations.view', $location->id) }}" method="POST" class="nx-st-card" data-nx-dirty>
            @csrf
            @method('PATCH')
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-pencil"></i></span>
                <div><h2>Detaljer</h2><p>Kode og beskrivelse.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-field">
                    <label for="pShort">Kode</label>
                    <input type="text" id="pShort" name="short" maxlength="60" required value="{{ old('short', $location->short) }}" spellcheck="false">
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pLong">Beskrivelse</label>
                    <textarea id="pLong" name="long" rows="3" maxlength="190" style="min-height:90px">{{ old('long', $location->long) }}</textarea>
                </div>
            </div>
            <div class="nx-st-card-foot">
                <button name="action" value="delete" class="nx-st-btn nx-st-btn--ghost nx-st-btn--danger nx-st-btn--sm"
                        @if($location->nodes->count()) disabled title="Flyt de {{ $location->nodes->count() }} nodes først" @else onclick="return confirm('Slet location {{ addslashes($location->short) }}?');" @endif>
                    <i class="fa fa-trash-o"></i> Slet
                </button>
                <button name="action" value="edit" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
@endsection
