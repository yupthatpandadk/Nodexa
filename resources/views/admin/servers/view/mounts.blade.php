@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Mounts
@endsection

@section('content-header')
@endsection

@section('content')
@php $mountedIds = $server->mounts->pluck('id')->all(); @endphp
<div class="nx-st nx-db nx-mg nx-nv nx-sv">
    @include('admin.servers.partials.navigation')

    <section class="nx-st-card">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-hdd-o"></i></span>
            <div><h2>Mounts</h2><p>Mapper fra noden, der kan monteres i serveren. {{ count($mountedIds) }} er monteret.</p></div>
            <a href="{{ route('admin.mounts') }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost"><i class="fa fa-cog"></i> Administrér mounts</a>
        </div>
        <div class="nx-st-card-body">
            @if($mounts->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-hdd-o"></i>Ingen mounts passer til denne servers egg og node. <a href="{{ route('admin.mounts') }}">Opret en mount</a>.</div>
            @else
                <div class="nx-sv-rows">
                    <div class="nx-sv-row nx-sv-row--mount nx-sv-row--head"><span>Navn</span><span>Kilde (node)</span><span>Mål (server)</span><span>Status</span><span></span></div>
                    @foreach($mounts as $mount)
                        @php $on = in_array($mount->id, $mountedIds, true); @endphp
                        <div class="nx-sv-row nx-sv-row--mount">
                            <span><a href="{{ route('admin.mounts.view', $mount->id) }}" style="text-decoration:none"><strong>{{ $mount->name }}</strong></a><small>#{{ $mount->id }}</small></span>
                            <span class="nx-st-mono" title="{{ $mount->source }}">{{ $mount->source }}</span>
                            <span class="nx-st-mono" title="{{ $mount->target }}">{{ $mount->target }}</span>
                            <span>@if($on)<span class="nx-mg-pill nx-mg-pill--good"><i class="fa fa-check"></i> Monteret</span>@else<span class="nx-mg-pill nx-mg-pill--mute">Ikke monteret</span>@endif</span>
                            <span class="nx-sv-row-act">
                                @if($on)
                                    <form action="{{ route('admin.servers.view.mounts.delete', ['server' => $server->id, 'mount' => $mount->id]) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger"><i class="fa fa-times"></i> Afmontér</button>
                                    </form>
                                @else
                                    <form action="{{ route('admin.servers.view.mounts.store', ['server' => $server->id]) }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="mount_id" value="{{ $mount->id }}">
                                        <button type="submit" class="nx-st-btn nx-st-btn--sm"><i class="fa fa-plus"></i> Montér</button>
                                    </form>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
                <p class="nx-st-hint" style="margin-top:12px">Ændringer træder i kraft, næste gang serveren genstartes.</p>
            @endif
        </div>
    </section>
</div>
@endsection
