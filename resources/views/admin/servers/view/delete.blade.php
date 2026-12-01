@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Slet
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv nx-sv">
    @include('admin.servers.partials.navigation')

    <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-triangle"></i><p><strong>Sletning kan ikke fortrydes.</strong> Alle serverens filer, databaser, backups og underbrugere fjernes.</p></div>

    <div class="nx-sv-manage">
        <form id="deleteform" action="{{ route('admin.servers.view.delete', $server->id) }}" method="POST" class="nx-st-card nx-nv-danger">
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-trash-o"></i></span>
                <div><h2>Slet sikkert</h2><p>Anbefalet.</p></div>
            </div>
            <div class="nx-st-card-body">
                <p>Serveren slettes fra både panelet og Wings. Melder en af dem fejl, afbrydes sletningen, så intet efterlades halvt.</p>
                <div class="nx-sv-confirm">
                    <label class="nx-st-label" for="nx-del-name">Skriv <code>{{ $server->name }}</code> for at bekræfte</label>
                    <input id="nx-del-name" type="text" autocomplete="off" spellcheck="false" data-confirm-for="deletebtn">
                </div>
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button id="deletebtn" type="submit" class="nx-st-btn nx-st-btn--danger" disabled><i class="fa fa-trash-o"></i> Slet server</button>
            </div>
        </form>

        <form id="forcedeleteform" action="{{ route('admin.servers.view.delete', $server->id) }}" method="POST" class="nx-st-card nx-nv-danger">
            @csrf
            <input type="hidden" name="force_delete" value="1">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-bolt"></i></span>
                <div><h2>Tving sletning</h2><p>Kun hvis noden ikke svarer.</p></div>
            </div>
            <div class="nx-st-card-body">
                <p>Serveren slettes fra panelet, også hvis Wings ikke svarer eller melder fejl. Der kan blive efterladt filer på noden, som skal ryddes op manuelt.</p>
                <div class="nx-sv-confirm">
                    <label class="nx-st-label" for="nx-fdel-name">Skriv <code>{{ $server->name }}</code> for at bekræfte</label>
                    <input id="nx-fdel-name" type="text" autocomplete="off" spellcheck="false" data-confirm-for="forcedeletebtn">
                </div>
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button id="forcedeletebtn" type="submit" class="nx-st-btn nx-st-btn--danger" disabled><i class="fa fa-bolt"></i> Tving sletning</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var name = @json($server->name);
        document.querySelectorAll('[data-confirm-for]').forEach(function (input) {
            var btn = document.getElementById(input.getAttribute('data-confirm-for'));
            input.addEventListener('input', function () { btn.disabled = input.value.trim() !== name.trim(); });
            btn.form.addEventListener('submit', function (e) {
                if (btn.disabled) { e.preventDefault(); return; }
                btn.disabled = true; btn.innerHTML = '<i class="fa fa-refresh fa-spin"></i> Sletter…';
            });
        });
    })();
    </script>
@endsection
