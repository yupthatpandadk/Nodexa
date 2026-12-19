@extends('layouts.admin')

@section('title')
    {{ $node->name }}
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $gib = fn ($mib) => $mib >= 1024 ? rtrim(rtrim(number_format($mib / 1024, 1, ',', '.'), '0'), ',') . ' GiB' : $mib . ' MiB';
    $raw = fn ($v) => (int) str_replace([',', '.'], '', (string) $v);
@endphp
<div class="nx-st nx-db nx-mg nx-nv">
    @include('partials.admin.node-header', ['nodeTab' => 'about'])

    @if($node->maintenance_mode)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-wrench"></i><p><strong>Noden er i vedligehold.</strong> Kunderne kan ikke bruge servere på den. Slå det fra under <a href="{{ route('admin.nodes.view.settings', $node->id) }}">Indstillinger</a>.</p></div>
    @endif

    <div class="nx-nv-meters">
        @foreach([['memory', 'microchip', 'RAM tildelt'], ['disk', 'hdd-o', 'Disk tildelt']] as [$key, $icon, $label])
            @php $s = $stats[$key]; $pct = min(100, round((float) $s['percent'])); @endphp
            <div class="nx-nv-meter">
                <div class="nx-nv-meter-top"><span>{{ $label }}</span><i class="fa fa-{{ $icon }}"></i></div>
                <strong>{{ $pct }}% <small>af {{ $gib($raw($s['max'])) }}</small></strong>
                <div class="nx-nv-bar" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><i class="is-{{ $s['css'] }}" style="width:{{ $pct }}%"></i></div>
                <p>{{ $gib($raw($s['value'])) }} brugt af servere</p>
            </div>
        @endforeach
        <div class="nx-nv-meter">
            <div class="nx-nv-meter-top"><span>Servere</span><i class="fa fa-gamepad"></i></div>
            <strong>{{ $node->servers_count }}</strong>
            <p><a href="{{ route('admin.nodes.view.servers', $node->id) }}" style="color:var(--st-accent)">Se servere <i class="fa fa-arrow-right"></i></a></p>
        </div>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-info-circle"></i></span>
                    <div><h2>System</h2><p>Hentes live fra Wings hvert 10. sekund.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <dl class="nx-nv-facts">
                        <div><dt>Daemon-version</dt><dd><span data-attr="info-version"><i class="fa fa-refresh fa-spin"></i></span>@if($version->getDaemon() !== 'error') <span class="nx-st-opt">(nyeste Nodexa Engine {{ $version->getDaemon() }})</span>@endif</dd></div>
                        <div><dt>Styresystem</dt><dd data-attr="info-system"><i class="fa fa-refresh fa-spin"></i></dd></div>
                        <div><dt>CPU-tråde</dt><dd data-attr="info-cpus"><i class="fa fa-refresh fa-spin"></i></dd></div>
                        <div><dt>Forbindelse</dt><dd>{{ strtoupper($node->scheme) }}{{ $node->behind_proxy ? ' · bag proxy' : '' }}</dd></div>
                        <div><dt>Daemon-port</dt><dd class="nx-st-mono">{{ $node->daemonListen }}</dd></div>
                        <div><dt>SFTP-port</dt><dd class="nx-st-mono">{{ $node->daemonSFTP }}</dd></div>
                    </dl>
                </div>
            </section>
            @if($node->description)
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-align-left"></i></span>
                        <div><h2>Beskrivelse</h2></div>
                    </div>
                    <div class="nx-st-card-body"><p class="nx-nv-desc">{{ $node->description }}</p></div>
                </section>
            @endif
        </div>

        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-bolt"></i></span>
                    <div><h2>Genveje</h2></div>
                </div>
                <div class="nx-st-card-body" style="display:grid;gap:8px">
                    <a href="{{ route('admin.nodes.view.configuration', $node->id) }}" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-terminal"></i> Installér Wings / hent config</a>
                    <a href="{{ route('admin.nodes.view.allocation', $node->id) }}" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-plug"></i> Tilføj porte</a>
                    <a href="{{ route('admin.servers.new') }}" class="nx-st-btn" style="justify-content:flex-start"><i class="fa fa-plus"></i> Opret server</a>
                </div>
            </section>
            <section class="nx-st-card nx-nv-danger">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-trash-o"></i></span>
                    <div><h2>Slet node</h2><p>Kan ikke fortrydes.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <p class="nx-st-hint" style="margin:0 0 12px">Noden fjernes straks fra panelet. Den skal være tom for servere først.</p>
                    <form action="{{ route('admin.nodes.view.delete', $node->id) }}" method="POST" onsubmit="return confirm('Slet noden {{ addslashes($node->name) }} permanent?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="nx-st-btn nx-st-btn--danger" style="width:100%" @disabled($node->servers_count > 0)>
                            <i class="fa fa-trash-o"></i> {{ $node->servers_count > 0 ? 'Flyt eller slet ' . $node->servers_count . ' servere først' : 'Slet node' }}
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    @stack('nx-node-scripts')
    <script>
    (function getInformation() {
        var esc = function (s) { var d = document.createElement('div'); d.appendChild(document.createTextNode(String(s))); return d.innerHTML; };
        $.ajax({ method: 'GET', url: '/admin/nodes/view/{{ $node->id }}/system-information', timeout: 5000 })
            .done(function (data) {
                $('[data-attr="info-version"]').html(esc(String(data.version).indexOf('nodexa-') === 0 ? 'Nodexa Engine ' + String(data.version).slice(7) : 'Wings ' + data.version));
                $('[data-attr="info-system"]').html(esc(data.system.type) + ' (' + esc(data.system.arch) + ') <span class="nx-st-mono">' + esc(data.system.release) + '</span>');
                $('[data-attr="info-cpus"]').html(esc(data.system.cpus));
            })
            .fail(function () { $('[data-attr^="info-"]').text('Ikke tilgængelig'); })
            .always(function () { setTimeout(getInformation, 10000); });
    })();
    </script>
@endsection
