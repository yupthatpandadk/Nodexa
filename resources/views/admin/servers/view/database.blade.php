@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Databaser
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv nx-sv nx-skin">
    @include('admin.servers.partials.navigation')

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-database"></i></span>
                <div><h2>Databaser</h2><p>{{ $server->databases->count() }} af {{ $server->database_limit ?? 0 }} tilladt. Adgangskoder ses på <a href="/server/{{ $server->uuidShort }}/databases" target="_blank" rel="noopener">serverens side</a>.</p></div>
            </div>
            <div class="nx-st-card-body">
                @if($server->databases->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-database"></i>Serveren har ingen databaser endnu.</div>
                @else
                    <div class="nx-sv-rows">
                        <div class="nx-sv-row nx-sv-row--db nx-sv-row--head"><span>Database</span><span>Forbindelser fra</span><span>Maks.</span><span>Host</span><span></span><span></span></div>
                        @foreach($server->databases as $database)
                            <div class="nx-sv-row nx-sv-row--db">
                                <span><strong class="nx-st-mono">{{ $database->database }}</strong><small>Bruger: {{ $database->username }}</small></span>
                                <span class="nx-st-mono">{{ $database->remote }}</span>
                                <span>{{ $database->max_connections ?? 'Ubegrænset' }}</span>
                                <span><small>{{ $database->host->name }}</small><span class="nx-st-mono">{{ $database->host->host }}:{{ $database->host->port }}</span></span>
                                <span></span>
                                <span class="nx-sv-row-act">
                                    <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-action="reset-password" data-id="{{ $database->id }}" title="Nulstil adgangskode" aria-label="Nulstil adgangskode for {{ $database->database }}"><i class="fa fa-refresh"></i></button>
                                    <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" data-action="remove" data-id="{{ $database->id }}" data-name="{{ $database->database }}" title="Slet database" aria-label="Slet {{ $database->database }}"><i class="fa fa-trash-o"></i></button>
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        <form action="{{ route('admin.servers.view.database', $server->id) }}" method="POST" class="nx-st-card">
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-plus"></i></span>
                <div><h2>Ny database</h2><p>Brugernavn og adgangskode laves automatisk.</p></div>
            </div>
            <div class="nx-st-card-body">
                @if($hosts->isEmpty())
                    <div class="nx-st-alert nx-st-alert--warn" style="margin:0"><i class="fa fa-exclamation-triangle"></i><p>Der er ingen database-hosts. <a href="{{ route('admin.databases') }}">Tilføj en først</a>.</p></div>
                @else
                    <div class="nx-st-field">
                        <label for="pDatabaseHostId">Database-host</label>
                        <select id="pDatabaseHostId" name="database_host_id">
                            @foreach($hosts as $host)
                                <option value="{{ $host->id }}">{{ $host->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="pDatabaseName">Navn</label>
                        <div class="nx-sv-prefix"><span>s{{ $server->id }}_</span><input id="pDatabaseName" type="text" name="database" placeholder="database" autocomplete="off" spellcheck="false" value="{{ old('database') }}"></div>
                    </div>
                    <div class="nx-st-grid" style="margin-top:14px">
                        <div class="nx-st-field">
                            <label for="pRemote">Forbindelser fra</label>
                            <input id="pRemote" type="text" name="remote" class="nx-st-mono" value="{{ old('remote', '%') }}">
                            <p class="nx-st-hint"><code>%</code> tillader alle IP'er.</p>
                        </div>
                        <div class="nx-st-field">
                            <label for="pmax_connections">Maks. forbindelser <span class="nx-st-opt">valgfri</span></label>
                            <input id="pmax_connections" type="text" inputmode="numeric" name="max_connections" placeholder="Ubegrænset" value="{{ old('max_connections') }}">
                        </div>
                    </div>
                @endif
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled($hosts->isEmpty())><i class="fa fa-plus"></i> Opret database</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var token = $('meta[name="_token"]').attr('content');
        function err(x) { return (x.responseJSON && x.responseJSON.error) ? x.responseJSON.error : 'Noget gik galt. Prøv igen.'; }
        $('[data-action="remove"]').on('click', function () {
            var btn = $(this);
            swal({
                title: 'Slet ' + btn.data('name') + '?', type: 'warning',
                text: 'Alle data i databasen slettes med det samme. Det kan ikke fortrydes.',
                showCancelButton: true, confirmButtonText: 'Slet', cancelButtonText: 'Annullér', confirmButtonColor: '#ef4444',
                closeOnConfirm: false, showLoaderOnConfirm: true,
            }, function () {
                $.ajax({ method: 'DELETE', url: '/admin/servers/view/{{ $server->id }}/database/' + btn.data('id') + '/delete', headers: { 'X-CSRF-TOKEN': token } })
                    .done(function () { btn.closest('.nx-sv-row').addClass('is-gone').slideUp(250); swal.close(); })
                    .fail(function (x) { swal({ type: 'error', title: 'Kunne ikke slette', text: err(x) }); });
            });
        });
        $('[data-action="reset-password"]').on('click', function () {
            var btn = $(this).prop('disabled', true);
            btn.find('i').addClass('fa-spin');
            $.ajax({ type: 'PATCH', url: '/admin/servers/view/{{ $server->id }}/database', headers: { 'X-CSRF-TOKEN': token }, data: { database: btn.data('id') } })
                .done(function () { swal({ type: 'success', title: 'Adgangskoden er nulstillet', text: 'Den nye kode kan ses på serverens side.' }); })
                .fail(function (x) { swal({ type: 'error', title: 'Kunne ikke nulstille', text: err(x) }); })
                .always(function () { btn.prop('disabled', false).find('i').removeClass('fa-spin'); });
        });
    })();
    </script>
@endsection
