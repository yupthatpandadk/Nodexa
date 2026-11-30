@extends('layouts.admin')

@section('title')
    Nests &rarr; {{ $nest->name }}
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php $official = $nest->author === 'support@pterodactyl.io'; $totalServers = $nest->eggs->sum(fn ($e) => $e->servers->count()); @endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.nests') }}">Nests</a><i class="fa fa-angle-right"></i><span>{{ $nest->name }}</span></div>
            <h1>{{ $nest->name }}</h1>
            <p>{{ $nest->description ?: 'Ingen beskrivelse' }}</p>
        </div>
        <div class="nx-st-actions">
            <a href="{{ route('admin.nests') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle nests</a>
            <a href="{{ route('admin.nests.egg.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Nyt egg</a>
        </div>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-cube"></i><span><small>Eggs</small><strong>{{ $nest->eggs->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-gamepad"></i><span><small>Servere</small><strong>{{ $totalServers }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-user"></i><span><small>Forfatter</small><strong style="font-size:14px">{{ $official ? 'Pterodactyl (officiel)' : $nest->author }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cube"></i></span><div><h2>Eggs</h2><p>Tryk på et egg for at redigere det.</p></div></div>
            <div class="nx-st-card-body">
                <div class="nx-eg-list">
                    @forelse($nest->eggs as $egg)
                        <div class="nx-eg-row">
                            <a href="{{ route('admin.nests.egg.view', $egg->id) }}" class="nx-eg-main">
                                <span class="nx-mg-icon"><i class="fa fa-cube"></i></span>
                                <span>
                                    <strong>{{ $egg->name }} <small class="nx-st-mono">#{{ $egg->id }}</small></strong>
                                    <small class="nx-eg-desc">{{ $egg->description ?: 'Ingen beskrivelse' }}</small>
                                </span>
                            </a>
                            <span class="nx-st-badge" title="Servere med dette egg"><i class="fa fa-gamepad"></i> {{ $egg->servers->count() }}</span>
                            <a href="{{ route('admin.nests.egg.export', ['egg' => $egg->id]) }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--icon" title="Download som JSON" aria-label="Download {{ $egg->name }}"><i class="fa fa-download"></i></a>
                        </div>
                    @empty
                        <div class="nx-st-empty"><i class="fa fa-cube"></i>Ingen eggs i denne nest endnu.</div>
                    @endforelse
                </div>
            </div>
        </section>

        <div class="nx-st-stack">
            <form action="{{ route('admin.nests.view', $nest->id) }}" method="POST" class="nx-st-card" data-nx-dirty>
                @csrf
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-pencil"></i></span><div><h2>Detaljer</h2></div></div>
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <div class="nx-st-field"><label for="nest-name">Navn</label><input type="text" id="nest-name" name="name" value="{{ $nest->name }}" required></div>
                    <div class="nx-st-field"><label for="nest-desc">Beskrivelse</label><textarea id="nest-desc" name="description" rows="4" style="min-height:100px">{{ $nest->description }}</textarea></div>
                </div>
                <div class="nx-st-card-foot">
                    <button type="submit" name="_method" value="DELETE" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger"
                        @if($nest->eggs->count()) disabled title="Slet eller flyt de {{ $nest->eggs->count() }} eggs først" @else onclick="return confirm('Slet nesten {{ addslashes($nest->name) }}?')" @endif><i class="fa fa-trash-o"></i> Slet</button>
                    <button type="submit" name="_method" value="PATCH" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem</button>
                </div>
            </form>
            <section class="nx-st-card">
                <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-info-circle"></i></span><div><h2>Info</h2></div></div>
                <div class="nx-st-card-body">
                    <dl class="nx-nv-facts" style="grid-template-columns:1fr">
                        <div><dt>Nest-ID</dt><dd class="nx-st-mono">{{ $nest->id }}</dd></div>
                        <div><dt>Forfatter</dt><dd>{{ $nest->author }}</dd></div>
                        <div><dt>UUID</dt><dd class="nx-st-mono" style="font-size:12px">{{ $nest->uuid }}</dd></div>
                    </dl>
                    @if($official)<p class="nx-st-hint"><i class="fa fa-exclamation-triangle" style="color:var(--st-warn)"></i> Officiel nest. Redigér helst ikke dens eggs.</p>@endif
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
@endsection
