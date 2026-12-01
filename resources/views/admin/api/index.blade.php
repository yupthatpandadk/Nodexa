@extends('layouts.admin')

@section('title')
    Application API
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
<div class="nx-st nx-db nx-mg nx-sv">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Application API</span></div>
            <h1>Application API</h1>
            <p>Nøgler, som andre systemer bruger til at styre panelet, fx en butik eller et faktureringssystem.</p>
        </div>
        <a href="{{ route('admin.api.new') }}" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Ny API-nøgle</a>
    </div>

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-key"></i><span><small>Nøgler</small><strong>{{ count($keys) }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-clock-o"></i><span><small>Brugt seneste 30 dage</small><strong>{{ collect($keys)->filter(fn ($k) => $k->last_used_at && $k->last_used_at->gt(now()->subDays(30)))->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-moon-o"></i><span><small>Aldrig brugt</small><strong>{{ collect($keys)->whereNull('last_used_at')->count() }}</strong></span></div>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-key"></i></span>
            <div><h2>API-nøgler</h2><p>Du kan kun se hele nøglen for dem, du selv har oprettet.</p></div>
        </div>
        <div class="nx-st-card-body">
            @if(count($keys) === 0)
                <div class="nx-st-empty"><i class="fa fa-key"></i>Der er ingen API-nøgler endnu. <a href="{{ route('admin.api.new') }}">Opret den første</a>.</div>
            @else
                <div class="nx-sv-rows">
                    <div class="nx-sv-row nx-sv-row--head" style="grid-template-columns:minmax(0,1.5fr) minmax(0,1.2fr) 130px 130px minmax(0,.8fr) auto"><span>Nøgle</span><span>Beskrivelse</span><span>Sidst brugt</span><span>Oprettet</span><span>Oprettet af</span><span></span></div>
                    @foreach($keys as $key)
                        @php $own = Auth::user()->is($key->user); @endphp
                        <div class="nx-sv-row" style="grid-template-columns:minmax(0,1.5fr) minmax(0,1.2fr) 130px 130px minmax(0,.8fr) auto">
                            <span>
                                @if($own)
                                    <button type="button" class="nx-mg-copy" data-copy="{{ $key->identifier . decrypt($key->token) }}" title="Kopiér hele nøglen"><span>{{ $key->identifier }}••••••••</span><i class="fa fa-clone"></i></button>
                                @else
                                    <span class="nx-st-mono">{{ $key->identifier }}••••••••</span>
                                @endif
                            </span>
                            <span><strong>{{ $key->memo ?: '–' }}</strong></span>
                            <span>@if($key->last_used_at)<small>@datetimeHuman($key->last_used_at)</small>@else<span class="nx-mg-pill nx-mg-pill--mute">Aldrig</span>@endif</span>
                            <span><small>@datetimeHuman($key->created_at)</small></span>
                            <span><a href="{{ route('admin.users.view', $key->user->id) }}" style="color:var(--st-text);font-weight:600">{{ $key->user->username }}</a></span>
                            <span class="nx-sv-row-act"><button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger" data-action="revoke-key" data-attr="{{ $key->identifier }}" data-memo="{{ $key->memo }}"><i class="fa fa-ban"></i> Tilbagekald</button></span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
</div>
@endsection

@section('footer-scripts')
    @parent
    @include('partials.admin.manage-copy')
    <script>
    $('[data-action="revoke-key"]').on('click', function () {
        var btn = $(this);
        swal({
            type: 'warning', title: 'Tilbagekald nøglen?',
            text: 'Systemer, der bruger "' + (btn.data('memo') || btn.data('attr')) + '", holder op med at virke med det samme.',
            showCancelButton: true, allowOutsideClick: true, closeOnConfirm: false, showLoaderOnConfirm: true,
            confirmButtonText: 'Tilbagekald', cancelButtonText: 'Annullér', confirmButtonColor: '#ef4444',
        }, function () {
            $.ajax({ method: 'DELETE', url: '/admin/api/revoke/' + btn.data('attr'), headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } })
                .done(function () { swal({ type: 'success', title: 'Nøglen er tilbagekaldt', text: '' }); btn.closest('.nx-sv-row').addClass('is-gone').slideUp(250); })
                .fail(function () { swal({ type: 'error', title: 'Det lykkedes ikke', text: 'Nøglen kunne ikke tilbagekaldes. Prøv igen.' }); });
        });
    });
    </script>
@endsection
