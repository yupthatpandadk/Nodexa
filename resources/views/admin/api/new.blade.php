@extends('layouts.admin')

@section('title')
    Ny API-nøgle
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $nxApiNames = [
        'servers' => ['gamepad', 'Servere'], 'nodes' => ['server', 'Noder'], 'allocations' => ['plug', 'Porte'],
        'users' => ['users', 'Brugere'], 'locations' => ['map-marker', 'Locations'], 'nests' => ['th-large', 'Nests'],
        'eggs' => ['cube', 'Eggs'], 'database_hosts' => ['database', 'Database-hosts'], 'server_databases' => ['database', 'Serverdatabaser'],
    ];
@endphp
<style>
.nx-api-perms { border: 1px solid var(--st-line); border-radius: 14px; overflow: hidden; }
.nx-api-perm { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 14px; align-items: center; padding: 10px 14px; border-top: 1px solid var(--st-line); background: var(--st-field); }
.nx-api-perm:first-child { border-top: 0; }
.nx-api-perm > span { display: flex; align-items: center; gap: 10px; color: var(--st-text); font-weight: 600; }
.nx-api-perm > span i { display: grid; place-items: center; width: 30px; height: 30px; border-radius: 9px; background: var(--st-accent-soft); color: var(--st-accent); font-size: 13px; }
.nx-api-perm .nx-st-seg { min-width: 330px; }
@media (max-width: 700px) { .nx-api-perm { grid-template-columns: 1fr; } .nx-api-perm .nx-st-seg { min-width: 0; } }
</style>
<div class="nx-st nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.api.index') }}">Application API</a><i class="fa fa-angle-right"></i><span>Ny</span></div>
            <h1>Ny API-nøgle</h1>
            <p>Giv kun den adgang, systemet har brug for.</p>
        </div>
        <a href="{{ route('admin.api.index') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle nøgler</a>
    </div>

    <form method="POST" action="{{ route('admin.api.new') }}">
        @csrf
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-lock"></i></span>
                    <div><h2>Rettigheder</h2><p>Læse, læse og skrive, eller ingen adgang pr. område.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-toolbar" style="margin-bottom:12px">
                        <span class="nx-st-hint" style="margin:0">Sæt alle til:</span>
                        <div class="nx-st-actions">
                            <button type="button" class="nx-st-btn nx-st-btn--sm" data-bulk="n">Ingen</button>
                            <button type="button" class="nx-st-btn nx-st-btn--sm" data-bulk="r">Læse</button>
                            <button type="button" class="nx-st-btn nx-st-btn--sm" data-bulk="rw">Læse og skrive</button>
                        </div>
                    </div>
                    <div class="nx-api-perms">
                        @foreach($resources as $resource)
                            @php [$icon, $label] = $nxApiNames[$resource] ?? ['circle-o', str_replace('_', ' ', title_case($resource))]; @endphp
                            <div class="nx-api-perm">
                                <span><i class="fa fa-{{ $icon }}"></i>{{ $label }}</span>
                                <div class="nx-st-seg nx-st-seg--block" role="radiogroup" aria-label="{{ $label }}">
                                    <label><input type="radio" id="n_{{ $resource }}" name="r_{{ $resource }}" value="{{ $permissions['n'] }}" data-level="n" checked><span>Ingen</span></label>
                                    <label><input type="radio" id="r_{{ $resource }}" name="r_{{ $resource }}" value="{{ $permissions['r'] }}" data-level="r"><span><i class="fa fa-eye"></i> Læse</span></label>
                                    <label><input type="radio" id="rw_{{ $resource }}" name="r_{{ $resource }}" value="{{ $permissions['rw'] }}" data-level="rw"><span><i class="fa fa-pencil"></i> Skrive</span></label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-tag"></i></span>
                        <div><h2>Beskrivelse</h2><p>Så du kan kende nøglen igen.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="memoField">Beskrivelse</label>
                            <input id="memoField" type="text" name="memo" maxlength="500" required placeholder="Fx WHMCS eller Webshop" value="{{ old('memo') }}">
                        </div>
                        <div class="nx-st-alert nx-st-alert--info" style="margin:14px 0 0"><i class="fa fa-info-circle"></i><p>Rettighederne kan ikke ændres bagefter. Skal noget ændres, opretter du en ny nøgle og tilbagekalder den gamle.</p></div>
                    </div>
                    <div class="nx-st-card-foot">
                        <span class="nx-st-hint" id="nx-api-sum" style="margin:0"></span>
                        <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-key"></i> Opret nøgle</button>
                    </div>
                </section>
            </div>
        </div>
    </form>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var sum = document.getElementById('nx-api-sum');
        function update() {
            var r = document.querySelectorAll('input[data-level="r"]:checked').length, rw = document.querySelectorAll('input[data-level="rw"]:checked').length;
            sum.textContent = (r + rw) ? (rw + ' med skriveadgang, ' + r + ' kun læse') : 'Ingen adgang valgt endnu';
        }
        document.querySelectorAll('[data-bulk]').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('input[data-level="' + b.getAttribute('data-bulk') + '"]').forEach(function (i) { i.checked = true; });
                update();
            });
        });
        document.addEventListener('change', function (e) { if (e.target.matches('input[data-level]')) update(); });
        update();
    })();
    </script>
@endsection
