@extends('layouts.admin')

@section('title')
    {{ $node->name }}: Porte
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $totalAllocs = $node->allocations->total();
    $usedAllocs = \Pterodactyl\Models\Allocation::query()->where('node_id', $node->id)->whereNotNull('server_id')->count();
@endphp
<div class="nx-st nx-db nx-mg nx-nv nx-skin">
    @include('partials.admin.node-header', ['nodeTab' => 'allocation'])

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-plug"></i><span><small>Porte i alt</small><strong>{{ $totalAllocs }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-gamepad"></i><span><small>I brug</small><strong>{{ $usedAllocs }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-check-circle"></i><span><small>Ledige</small><strong>{{ max(0, $totalAllocs - $usedAllocs) }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-list"></i></span>
                <div><h2>Porte</h2><p>Alias gemmes automatisk, mens du skriver.</p></div>
                @if($allocations->count())
                    <button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger" data-dlg-open="nx-block-dialog"><i class="fa fa-minus-square"></i> Fjern IP</button>
                @endif
            </div>
            <div class="nx-st-card-body">
                @if($node->allocations->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-plug"></i>Ingen porte endnu. Tilføj dem i formularen.</div>
                @else
                    <div class="nx-st-toolbar">
                        <div class="nx-st-seg" role="radiogroup" aria-label="Vis">
                            <label><input type="radio" name="nx-al-filter" value="all" checked><span>Alle</span></label>
                            <label><input type="radio" name="nx-al-filter" value="free"><span>Ledige</span></label>
                            <label><input type="radio" name="nx-al-filter" value="used"><span>I brug</span></label>
                        </div>
                        <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-al-search" placeholder="Søg port, alias eller server" autocomplete="off"></div>
                    </div>
                    <div class="nx-nv-allocs" id="nx-al-list">
                        <div class="nx-nv-alloc nx-nv-alloc--head">
                            <span><input type="checkbox" id="nx-al-all" aria-label="Vælg alle ledige"></span>
                            <span>IP:port</span><span>Alias</span><span>Port</span><span>Server</span><span></span>
                        </div>
                        @foreach($node->allocations as $allocation)
                            @php $free = is_null($allocation->server_id); @endphp
                            <div @class(['nx-nv-alloc', 'is-free' => $free]) data-id="{{ $allocation->id }}" data-addr="{{ $allocation->ip }}:{{ $allocation->port }}"
                                 data-search="{{ mb_strtolower($allocation->ip . ':' . $allocation->port . ' ' . $allocation->ip_alias . ' ' . ($allocation->server->name ?? '')) }}">
                                <span><input type="checkbox" class="nx-al-pick" aria-label="Vælg {{ $allocation->ip }}:{{ $allocation->port }}" @disabled(! $free)></span>
                                <span class="nx-st-mono">{{ $allocation->ip }}:{{ $allocation->port }}</span>
                                <span><input type="text" value="{{ $allocation->ip_alias }}" data-action="set-alias" data-id="{{ $allocation->id }}" placeholder="Intet alias" aria-label="Alias for {{ $allocation->ip }}:{{ $allocation->port }}"></span>
                                <span class="nx-st-mono">{{ $allocation->port }}</span>
                                <span>
                                    @if($allocation->server)
                                        <a href="{{ route('admin.servers.view', $allocation->server_id) }}"><i class="fa fa-gamepad" style="color:var(--st-dim)"></i> {{ $allocation->server->name }}</a>
                                    @else
                                        <span class="nx-nv-free"><i class="fa fa-circle-o"></i> Ledig</span>
                                    @endif
                                </span>
                                <span>
                                    @if($free)
                                        <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" data-action="deallocate" data-id="{{ $allocation->id }}" aria-label="Slet port {{ $allocation->port }}"><i class="fa fa-trash-o"></i></button>
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                    <div class="nx-st-empty" id="nx-al-none" hidden style="margin-top:10px"><i class="fa fa-search"></i>Ingen porte matcher på denne side.</div>
                    @if($node->allocations->hasPages())
                        <div class="nx-mg-pages">{!! $node->allocations->render() !!}</div>
                    @endif
                    <div class="nx-nv-bulk" id="nx-al-bulk" hidden>
                        <p><span id="nx-al-count">0</span> ledige porte valgt</p>
                        <div class="nx-st-actions">
                            <button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" id="nx-al-clear">Fravælg</button>
                            <button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--danger" id="nx-al-delete"><i class="fa fa-trash-o"></i> Slet valgte</button>
                        </div>
                    </div>
                @endif
            </div>
        </section>

        <form action="{{ route('admin.nodes.view.allocation', $node->id) }}" method="POST" class="nx-st-card">
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-plus"></i></span>
                <div><h2>Tilføj porte</h2><p>Én IP og et eller flere porte/intervaller.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-field">
                    <label for="pAllocationIP">IP-adresse</label>
                    <select name="allocation_ip" id="pAllocationIP" multiple>
                        @foreach($allocations as $allocation)
                            <option value="{{ $allocation->ip }}">{{ $allocation->ip }}</option>
                        @endforeach
                    </select>
                    <p class="nx-st-hint">Vælg en eksisterende IP eller skriv en ny.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pAllocationAlias">Alias <span class="nx-st-opt">valgfri</span></label>
                    <input type="text" id="pAllocationAlias" name="allocation_alias" placeholder="Fx play.nordicnode.org">
                    <p class="nx-st-hint">Vises for kunden i stedet for IP'en.</p>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pAllocationPorts">Porte</label>
                    <select name="allocation_ports[]" id="pAllocationPorts" multiple></select>
                    <p class="nx-st-hint">Skriv porte eller intervaller adskilt af komma eller mellemrum, fx <code>25565</code> eller <code>25565-25600</code>.</p>
                </div>
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Tilføj porte</button>
            </div>
        </form>
    </div>
</div>

<dialog class="nx-st nx-db-dialog" id="nx-block-dialog" aria-labelledby="nx-block-title">
    <form action="{{ route('admin.nodes.view.allocation.removeBlock', $node->id) }}" method="POST" class="nx-st-card" onsubmit="return confirm('Slet alle ledige porte på den valgte IP?');">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon" style="background:rgba(248,113,113,.12);color:var(--st-bad)"><i class="fa fa-minus-square"></i></span>
            <div><h2 id="nx-block-title">Fjern alle porte på en IP</h2><p>Porte, der bruges af servere, bliver ikke slettet.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <div class="nx-st-field">
                <label for="nx-block-ip">IP-adresse</label>
                <select id="nx-block-ip" name="ip">
                    @foreach($allocations as $allocation)
                        <option value="{{ $allocation->ip }}">{{ $allocation->ip }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annuller</button>
            <button type="submit" class="nx-st-btn nx-st-btn--danger"><i class="fa fa-trash-o"></i> Slet porte</button>
        </div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    @stack('nx-node-scripts')
    <script>
    (function () {
        var nodeId = {{ (int) $node->id }};
        var token = $('meta[name="_token"]').attr('content');

        $('#pAllocationIP').select2({ tags: true, maximumSelectionLength: 1, selectOnClose: true, tokenSeparators: [',', ' '] });
        $('#pAllocationPorts').select2({ tags: true, selectOnClose: true, tokenSeparators: [',', ' '] });

        // Dialog
        var dlg = document.getElementById('nx-block-dialog');
        document.querySelectorAll('[data-dlg-open]').forEach(function (b) { b.addEventListener('click', function () { dlg.showModal ? dlg.showModal() : dlg.setAttribute('open', ''); }); });
        dlg.querySelectorAll('[data-dlg-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close ? dlg.close() : dlg.removeAttribute('open'); }); });

        // Filter + search
        var rows = function () { return document.querySelectorAll('#nx-al-list .nx-nv-alloc[data-id]'); };
        function filter() {
            var mode = ($('input[name="nx-al-filter"]:checked').val() || 'all'), t = ($('#nx-al-search').val() || '').trim().toLowerCase(), n = 0;
            rows().forEach(function (r) {
                var free = r.classList.contains('is-free');
                var on = (mode === 'all' || (mode === 'free' ? free : !free)) && (!t || r.getAttribute('data-search').indexOf(t) !== -1) && !r.classList.contains('is-gone');
                r.hidden = !on; if (on) n++;
            });
            $('#nx-al-none').prop('hidden', n > 0);
        }
        $('input[name="nx-al-filter"]').on('change', filter);
        $('#nx-al-search').on('input', filter);

        // Selection
        function picked() { return $('.nx-al-pick:checked').filter(function () { return !$(this).closest('.nx-nv-alloc').prop('hidden'); }); }
        function syncBulk() { var n = picked().length; $('#nx-al-count').text(n); $('#nx-al-bulk').prop('hidden', n === 0); }
        $(document).on('change', '.nx-al-pick', syncBulk);
        $('#nx-al-all').on('change', function () {
            var on = this.checked;
            $('.nx-al-pick:not(:disabled)').each(function () { if (!$(this).closest('.nx-nv-alloc').prop('hidden')) this.checked = on; });
            syncBulk();
        });
        $('#nx-al-clear').on('click', function () { $('.nx-al-pick, #nx-al-all').prop('checked', false); syncBulk(); });

        function gone(row) { $(row).addClass('is-gone').find('input').prop('checked', false); setTimeout(function () { $(row).remove(); filter(); syncBulk(); }, 300); }

        // Single delete
        $(document).on('click', 'button[data-action="deallocate"]', function () {
            var row = $(this).closest('.nx-nv-alloc'), id = $(this).data('id');
            swal({ title: '', text: 'Slet porten ' + row.data('addr') + '?', type: 'warning', showCancelButton: true, closeOnConfirm: false, confirmButtonText: 'Slet', cancelButtonText: 'Annuller', confirmButtonColor: '#ef4444', showLoaderOnConfirm: true }, function () {
                $.ajax({ method: 'DELETE', url: '/admin/nodes/view/' + nodeId + '/allocation/remove/' + id, headers: { 'X-CSRF-TOKEN': token } })
                    .done(function () { gone(row); swal({ type: 'success', title: 'Porten er slettet' }); })
                    .fail(function (x) { swal({ title: 'Fejl', text: (x.responseJSON && x.responseJSON.error) || 'Kunne ikke slette porten.', type: 'error' }); });
            });
        });

        // Bulk delete
        $('#nx-al-delete').on('click', function () {
            var sel = picked().closest('.nx-nv-alloc'), ids = [], names = [];
            sel.each(function () { ids.push({ id: $(this).data('id') }); names.push($(this).data('addr')); });
            if (!ids.length) return;
            var list = names.slice(0, 5).join(', ') + (names.length > 5 ? ' og ' + (names.length - 5) + ' mere' : '');
            swal({ type: 'warning', title: '', text: 'Slet ' + ids.length + ' porte: ' + list + '?', showCancelButton: true, closeOnConfirm: false, confirmButtonText: 'Slet', cancelButtonText: 'Annuller', confirmButtonColor: '#ef4444', showLoaderOnConfirm: true }, function () {
                $.ajax({ method: 'DELETE', url: '/admin/nodes/view/' + nodeId + '/allocations', headers: { 'X-CSRF-TOKEN': token }, data: JSON.stringify({ allocations: ids }), contentType: 'application/json', processData: false })
                    .done(function () { sel.each(function () { gone(this); }); $('#nx-al-all').prop('checked', false); swal({ type: 'success', title: 'Portene er slettet' }); })
                    .fail(function () { swal({ type: 'error', title: 'Fejl', text: 'Kunne ikke slette portene. Prøv igen.' }); });
            });
        });

        // Alias autosave
        var timers = {};
        $(document).on('input', 'input[data-action="set-alias"]', function () {
            var el = $(this), id = el.data('id');
            el.removeClass('is-ok is-bad');
            clearTimeout(timers[id]);
            timers[id] = setTimeout(function () {
                $.ajax({ method: 'POST', url: '/admin/nodes/view/' + nodeId + '/allocation/alias', headers: { 'X-CSRF-TOKEN': token }, data: { alias: el.val(), allocation_id: id } })
                    .done(function () { el.addClass('is-ok'); })
                    .fail(function () { el.addClass('is-bad'); })
                    .always(function () { setTimeout(function () { el.removeClass('is-ok is-bad'); }, 2500); });
            }, 400);
        });
    })();
    </script>
@endsection
