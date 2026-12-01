@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Administrér
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv nx-sv nx-skin">
    @include('admin.servers.partials.navigation')

    <div class="nx-sv-manage">
        @if(! $server->isSuspended())
            <section class="nx-st-card nx-sv-warn">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-pause"></i></span>
                    <div><h2>Suspendér</h2><p>Spær midlertidigt for serveren.</p></div>
                </div>
                <div class="nx-st-card-body"><p>Serveren stoppes, og ejeren kan hverken starte den, se filerne eller bruge API'et, før suspenderingen ophæves.</p></div>
                <div class="nx-st-card-foot">
                    <span></span>
                    <form action="{{ route('admin.servers.view.manage.suspension', $server->id) }}" method="POST" onsubmit="return confirm('Suspendér {{ addslashes($server->name) }}? Serveren stoppes med det samme.');">
                        @csrf
                        <input type="hidden" name="action" value="suspend">
                        <button type="submit" class="nx-st-btn" @disabled(! is_null($server->transfer))><i class="fa fa-pause"></i> Suspendér server</button>
                    </form>
                </div>
            </section>
        @else
            <section class="nx-st-card nx-sv-good">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-play"></i></span>
                    <div><h2>Ophæv suspendering</h2><p>Serveren er suspenderet lige nu.</p></div>
                    <span class="nx-st-badge nx-st-badge--warn"><i class="fa fa-pause"></i> Suspenderet</span>
                </div>
                <div class="nx-st-card-body"><p>Giver ejeren normal adgang igen. Serveren startes ikke automatisk.</p></div>
                <div class="nx-st-card-foot">
                    <span></span>
                    <form action="{{ route('admin.servers.view.manage.suspension', $server->id) }}" method="POST">
                        @csrf
                        <input type="hidden" name="action" value="unsuspend">
                        <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-play"></i> Ophæv suspendering</button>
                    </form>
                </div>
            </section>
        @endif

        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-exchange"></i></span>
                <div><h2>Flyt til anden node</h2><p>Overfør serveren og dens filer.</p></div>
                @unless(is_null($server->transfer))<span class="nx-st-badge nx-st-badge--accent"><i class="fa fa-refresh fa-spin"></i> I gang</span>@endunless
            </div>
            <div class="nx-st-card-body">
                @if(! is_null($server->transfer))
                    <p>Serveren bliver flyttet lige nu. Overførslen startede <strong>{{ $server->transfer->created_at }}</strong>.</p>
                @elseif($canTransfer)
                    <p>Vælg en ny node og port. Serveren stoppes under flytningen. Funktionen er ikke fuldt testet, så tag en backup først.</p>
                @else
                    <p>Der skal være mindst to noder i panelet for at kunne flytte servere.</p>
                @endif
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button type="button" class="nx-st-btn" data-dlg-open="transferServerModal" @disabled(! $canTransfer || ! is_null($server->transfer))><i class="fa fa-exchange"></i> Flyt server</button>
            </div>
        </section>

        <section class="nx-st-card nx-nv-danger">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-refresh"></i></span>
                <div><h2>Geninstallér</h2><p>Kør eggets installationsscript igen.</p></div>
            </div>
            <div class="nx-st-card-body">
                <p>Serveren stoppes og geninstalleres. <strong style="color:var(--st-bad)">Det kan overskrive serverens filer.</strong></p>
                @if(! $server->canBeReinstalled())
                    <p class="nx-st-hint" style="margin-top:10px">Serveren er sat til at springe installationsscriptet over. Slå det fra under <a href="{{ route('admin.servers.view.startup', $server->id) }}">Opstart</a> for at geninstallere.</p>
                @elseif(! $server->isInstalled())
                    <p class="nx-st-hint" style="margin-top:10px">Serveren skal være færdiginstalleret, før den kan geninstalleres.</p>
                @endif
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                @if($server->canBeReinstalled() && $server->isInstalled())
                    <form action="{{ route('admin.servers.view.manage.reinstall', $server->id) }}" method="POST" onsubmit="return confirm('Geninstallér {{ addslashes($server->name) }}? Filer kan blive overskrevet.');">
                        @csrf
                        <button type="submit" class="nx-st-btn nx-st-btn--danger"><i class="fa fa-refresh"></i> Geninstallér server</button>
                    </form>
                @else
                    <button type="button" class="nx-st-btn nx-st-btn--danger" disabled><i class="fa fa-refresh"></i> Geninstallér server</button>
                @endif
            </div>
        </section>

        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-check-square-o"></i></span>
                <div><h2>Installationsstatus</h2><p>Lige nu: <strong>{{ $server->isInstalled() ? 'installeret' : 'ikke installeret' }}</strong>.</p></div>
            </div>
            <div class="nx-st-card-body"><p>Skift manuelt mellem installeret og ikke installeret, fx hvis en installation hænger. Der køres intet script.</p></div>
            <div class="nx-st-card-foot">
                <span></span>
                <form action="{{ route('admin.servers.view.manage.toggle', $server->id) }}" method="POST">
                    @csrf
                    <button type="submit" class="nx-st-btn"><i class="fa fa-toggle-on"></i> Markér som {{ $server->isInstalled() ? 'ikke installeret' : 'installeret' }}</button>
                </form>
            </div>
        </section>
    </div>
</div>

@if($canTransfer && is_null($server->transfer))
<dialog class="nx-st nx-db-dialog nx-skin" id="transferServerModal" aria-labelledby="nx-transfer-title">
    <form action="{{ route('admin.servers.view.manage.transfer', $server->id) }}" method="POST" class="nx-st-card">
        @csrf
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-exchange"></i></span>
            <div><h2 id="nx-transfer-title">Flyt server</h2><p>Serveren stoppes under overførslen.</p></div>
            <button type="button" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost" data-dlg-close aria-label="Luk"><i class="fa fa-times"></i></button>
        </div>
        <div class="nx-st-card-body">
            <div class="nx-st-field">
                <label for="pNodeId">Ny node</label>
                <select name="node_id" id="pNodeId">
                    @foreach($locations as $location)
                        <optgroup label="{{ $location->long }} ({{ $location->short }})">
                            @foreach($location->nodes as $node)
                                @if($node->id != $server->node_id)
                                    <option value="{{ $node->id }}">{{ $node->name }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="nx-st-field" style="margin-top:14px">
                <label for="pAllocation">Hovedport</label>
                <select name="allocation_id" id="pAllocation"></select>
            </div>
            <div class="nx-st-field" style="margin-top:14px">
                <label for="pAllocationAdditional">Ekstra porte <span class="nx-st-opt">valgfri</span></label>
                <select name="allocation_additional[]" id="pAllocationAdditional" multiple></select>
            </div>
        </div>
        <div class="nx-st-card-foot">
            <button type="button" class="nx-st-btn nx-st-btn--ghost" data-dlg-close>Annullér</button>
            <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-exchange"></i> Start flytning</button>
        </div>
    </form>
</dialog>
@endif
@endsection

@section('footer-scripts')
    @parent
    {!! Theme::js('vendor/lodash/lodash.js') !!}
    @if($canTransfer && is_null($server->transfer))
        {!! Theme::js('js/admin/server/transfer.js') !!}
        <script>
        (function () {
            var dlg = document.getElementById('transferServerModal');
            document.querySelectorAll('[data-dlg-open]').forEach(function (b) { b.addEventListener('click', function () { dlg.showModal ? dlg.showModal() : dlg.setAttribute('open', ''); }); });
            dlg.querySelectorAll('[data-dlg-close]').forEach(function (b) { b.addEventListener('click', function () { dlg.close ? dlg.close() : dlg.removeAttribute('open'); }); });
        })();
        </script>
    @endif
@endsection
