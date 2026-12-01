
@extends('layouts.admin')

@section('title')
    Mount: {{ $mount->name }}
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
@php
    $ro = (string) (int) old('read_only', $mount->read_only);
    $um = (string) (int) old('user_mountable', $mount->user_mountable);
    $attachedEggs = $mount->eggs->pluck('id')->all();
    $attachedNodes = $mount->nodes->pluck('id')->all();
@endphp
<style>.nx-mv-row { grid-template-columns: 70px minmax(0, 1fr) auto; } .nx-mv-row--node { grid-template-columns: 70px minmax(0, 1fr) minmax(0, 1fr) auto; } @media (max-width: 900px) { .nx-mv-row, .nx-mv-row--node { grid-template-columns: minmax(0, 1fr) auto; } .nx-mv-row > :first-child, .nx-mv-row--node > :first-child, .nx-mv-row--node > :nth-child(3) { display: none; } }</style>
<div class="nx-st nx-db nx-mg nx-sv nx-skin">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.mounts') }}">Mounts</a><i class="fa fa-angle-right"></i><span>{{ $mount->name }}</span></div>
            <h1>{{ $mount->name }}</h1>
            <p class="nx-st-mono" style="font-size:13px">{{ $mount->source }} → {{ $mount->target }}</p>
        </div>
        <a href="{{ route('admin.mounts') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle mounts</a>
    </div>

    <div class="nx-st-cols nx-st-cols--even">
        <form action="{{ route('admin.mounts.view', $mount->id) }}" method="POST" class="nx-st-card" data-nx-dirty>
            @csrf
            @method('PATCH')
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-hdd-o"></i></span>
                <div><h2>Detaljer</h2><p>Hvad der monteres, og hvor.</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-field">
                    <label for="PUniqueID">UUID <span class="nx-st-opt">kun visning</span></label>
                    <input type="text" id="PUniqueID" class="nx-st-mono" value="{{ $mount->uuid }}" disabled data-nx-ignore>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pName">Navn</label>
                    <input type="text" id="pName" name="name" value="{{ old('name', $mount->name) }}" required>
                </div>
                <div class="nx-st-field" style="margin-top:14px">
                    <label for="pDescription">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                    <textarea id="pDescription" name="description" rows="3">{{ old('description', $mount->description) }}</textarea>
                </div>
                <div class="nx-st-grid" style="margin-top:14px">
                    <div class="nx-st-field">
                        <label for="pSource">Kilde <span class="nx-st-opt">på noden</span></label>
                        <input type="text" id="pSource" name="source" class="nx-st-mono" spellcheck="false" value="{{ old('source', $mount->source) }}" required>
                    </div>
                    <div class="nx-st-field">
                        <label for="pTarget">Mål <span class="nx-st-opt">i serveren</span></label>
                        <input type="text" id="pTarget" name="target" class="nx-st-mono" spellcheck="false" value="{{ old('target', $mount->target) }}" required>
                    </div>
                </div>
                <div class="nx-st-grid" style="margin-top:14px">
                    <div class="nx-st-field">
                        <span class="nx-st-label">Adgang</span>
                        <div class="nx-st-seg nx-st-seg--block">
                            <label><input type="radio" id="pReadOnlyFalse" name="read_only" value="0" @checked($ro === '0')><span><i class="fa fa-pencil"></i> Læse/skrive</span></label>
                            <label><input type="radio" id="pReadOnly" name="read_only" value="1" @checked($ro === '1')><span><i class="fa fa-lock"></i> Kun læse</span></label>
                        </div>
                    </div>
                    <div class="nx-st-field">
                        <span class="nx-st-label">Kunden kan montere</span>
                        <div class="nx-st-seg nx-st-seg--block">
                            <label><input type="radio" id="pUserMountableFalse" name="user_mountable" value="0" @checked($um === '0')><span>Nej</span></label>
                            <label><input type="radio" id="pUserMountable" name="user_mountable" value="1" @checked($um === '1')><span>Ja</span></label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="nx-st-card-foot">
                <button name="action" value="delete" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger" onclick="return confirm('Slet mounten {{ addslashes($mount->name) }}?');"><i class="fa fa-trash-o"></i> Slet mount</button>
                <button name="action" value="edit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button>
            </div>
        </form>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-cube"></i></span>
                    <div><h2>Eggs</h2><p>Servere med disse eggs kan bruge mounten.</p></div>
                    <button type="button" class="nx-st-btn nx-st-btn--sm" data-dlg-open="addEggsModal"><i class="fa fa-plus"></i> Tilføj</button>
                </div>
                <div class="nx-st-card-body">
                    @if($mount->eggs->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-cube"></i>Ingen eggs tilknyttet.</div>
                    @else
                        <div class="nx-sv-rows">
                            @foreach($mount->eggs as $egg)
                                <div class="nx-sv-row nx-mv-row">
                                    <span class="nx-st-mono">#{{ $egg->id }}</span>
                                    <a href="{{ route('admin.nests.egg.view', $egg->id) }}" style="text-decoration:none"><strong>{{ $egg->name }}</strong></a>
                                    <span class="nx-sv-row-act"><button type="button" data-action="detach-egg" data-id="{{ $egg->id }}" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" title="Fjern" aria-label="Fjern {{ $egg->name }}"><i class="fa fa-times"></i></button></span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-server"></i></span>
                    <div><h2>Noder</h2><p>Noder, hvor kilde-mappen findes.</p></div>
                    <button type="button" class="nx-st-btn nx-st-btn--sm" data-dlg-open="addNodesModal"><i class="fa fa-plus"></i> Tilføj</button>
                </div>
                <div class="nx-st-card-body">
                    @if($mount->nodes->isEmpty())
                        <div class="nx-st-empty"><i class="fa fa-server"></i>Ingen noder tilknyttet.</div>
                    @else
                        <div class="nx-sv-rows">
                            @foreach($mount->nodes as $node)
                                <div class="nx-sv-row nx-mv-row--node">
                                    <span class="nx-st-mono">#{{ $node->id }}</span>
                                    <a href="{{ route('admin.nodes.view', $node->id) }}" style="text-decoration:none"><strong>{{ $node->name }}</strong></a>
                                    <span class="nx-st-mono">{{ $node->fqdn }}</span>
                                    <span class="nx-sv-row-act"><button type="button" data-action="detach-node" data-id="{{ $node->id }}" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" title="Fjern" aria-label="Fjern {{ $node->name }}"><i class="fa fa-times"></i></button></span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>

<dialog class="nx-st nx-db-dialog nx-skin" id="addEggsModal" aria-labelledby="nx-mv-eggs-t">
    <form action="{{ route('admin.mounts.eggs', $mount->id) }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-cube"></i></span>
            <div><h2 id="nx-mv-eggs-t">Tilføj eggs</h2></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <div class="nx-st-field">
                <label for="pEggs">Eggs</label>
                <select id="pEggs" name="eggs[]" multiple>
                    @foreach ($nests as $nest)
                        <optgroup label="{{ $nest->name }}">
                            @foreach ($nest->eggs as $egg)
                                @continue(in_array($egg->id, $attachedEggs, true))
                                <option value="{{ $egg->id }}">{{ $egg->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="nx-st-card-foot"><button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annullér</button><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Tilføj</button></div>
    </form>
</dialog>

<dialog class="nx-st nx-db-dialog nx-skin" id="addNodesModal" aria-labelledby="nx-mv-nodes-t">
    <form action="{{ route('admin.mounts.nodes', $mount->id) }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-server"></i></span>
            <div><h2 id="nx-mv-nodes-t">Tilføj noder</h2></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <div class="nx-st-field">
                <label for="pNodes">Noder</label>
                <select id="pNodes" name="nodes[]" multiple>
                    @foreach ($locations as $location)
                        <optgroup label="{{ $location->long }} ({{ $location->short }})">
                            @foreach ($location->nodes as $node)
                                @continue(in_array($node->id, $attachedNodes, true))
                                <option value="{{ $node->id }}">{{ $node->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="nx-st-card-foot"><button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annullér</button><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-plus"></i> Tilføj</button></div>
    </form>
</dialog>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    $(document).ready(function () {
        $('#pEggs').select2({ placeholder: 'Vælg eggs…', width: '100%', dropdownParent: $('#addEggsModal') });
        $('#pNodes').select2({ placeholder: 'Vælg noder…', width: '100%', dropdownParent: $('#addNodesModal') });

        document.querySelectorAll('[data-dlg-open]').forEach(function (b) {
            b.addEventListener('click', function () { var d = document.getElementById(b.getAttribute('data-dlg-open')); d.showModal ? d.showModal() : d.setAttribute('open', ''); });
        });
        document.querySelectorAll('dialog [data-dlg-close]').forEach(function (b) {
            b.addEventListener('click', function () { var d = b.closest('dialog'); d.close ? d.close() : d.removeAttribute('open'); });
        });

        function detach(kind, label) {
            $('button[data-action="detach-' + kind + '"]').on('click', function (event) {
                event.preventDefault();
                var element = $(this);
                $.ajax({
                    method: 'DELETE',
                    url: '/admin/mounts/{{ $mount->id }}/' + kind + 's/' + element.data('id'),
                    headers: { 'X-CSRF-TOKEN': $('meta[name="_token"]').attr('content') },
                }).done(function () {
                    element.closest('.nx-sv-row').addClass('is-gone').slideUp(250);
                    swal({ type: 'success', title: label + ' er fjernet' });
                }).fail(function (jqXHR) {
                    swal({ type: 'error', title: 'Det lykkedes ikke', text: (jqXHR.responseJSON && jqXHR.responseJSON.error) || 'Prøv igen.' });
                });
            });
        }
        detach('egg', 'Egget');
        detach('node', 'Noden');
    });
    </script>
@endsection
