{{-- Shared header + tabs for admin/nodes/view/*. Expects $node and $nodeTab. --}}
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-node-view.css') }}?v=1a">
@php
    $nxNodeTabs = [
        'about' => ['admin.nodes.view', 'info-circle', 'Oversigt'],
        'settings' => ['admin.nodes.view.settings', 'sliders', 'Indstillinger'],
        'configuration' => ['admin.nodes.view.configuration', 'file-code-o', 'Konfiguration'],
        'allocation' => ['admin.nodes.view.allocation', 'plug', 'Porte'],
        'servers' => ['admin.nodes.view.servers', 'gamepad', 'Servere'],
    ];
@endphp
<div class="nx-nv-head">
    <div class="nx-nv-id">
        <span class="nx-nv-status" id="nx-nv-status" data-ping="{{ route('admin.nodes.health', $node->id) }}" title="Tjekker…">
            <i class="fa fa-server"></i><span class="nx-mg-dot is-wait"></span>
        </span>
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.nodes') }}">Nodes</a><i class="fa fa-angle-right"></i><span>{{ $node->name }}</span></div>
            <h1>{{ $node->name }}</h1>
            <div class="nx-nv-meta">
                @if($node->location)
                    <span>@include('partials.admin.location-flag', ['short' => $node->location->short, 'class' => 'nx-nv-flag']) {{ $node->location->short }}</span>
                @endif
                <span class="nx-st-mono"><i class="fa fa-globe"></i> {{ $node->fqdn }}:{{ $node->daemonListen }}</span>
                <span id="nx-nv-status-text">Tjekker forbindelse…</span>
                @if($node->maintenance_mode)<span class="nx-mg-pill nx-mg-pill--warn"><i class="fa fa-wrench"></i> Vedligehold</span>@endif
            </div>
        </div>
    </div>
</div>
<nav class="nx-st-tabs nx-nv-tabs" aria-label="Node">
    @foreach($nxNodeTabs as $key => [$route, $icon, $label])
        <a href="{{ route($route, $node->id) }}" @class(['nx-st-tab', 'is-active' => $key === $nodeTab]) @if($key === $nodeTab) aria-current="page" @endif>
            <span class="nx-st-tab-icon"><i class="fa fa-{{ $icon }}"></i></span><span><strong>{{ $label }}</strong></span>
        </a>
    @endforeach
</nav>
@if(session('success'))
    <div class="nx-st-alert nx-st-alert--good" role="status"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
@endif
@push('nx-node-scripts')
<script>
(function () {
    var el = document.getElementById('nx-nv-status'), text = document.getElementById('nx-nv-status-text');
    if (!el) return;
    function ping() {
        $.ajax({ type: 'GET', url: el.getAttribute('data-ping'), timeout: 7000 })
            .done(function (d) { el.className = 'nx-nv-status is-ok'; el.querySelector('.nx-mg-dot').className = 'nx-mg-dot is-ok'; text.textContent = 'Online' + (d.version ? ' · Wings ' + d.version : ''); el.title = text.textContent; })
            .fail(function () { el.className = 'nx-nv-status is-bad'; el.querySelector('.nx-mg-dot').className = 'nx-mg-dot is-bad'; text.textContent = 'Offline · panelet kan ikke nå Wings'; el.title = text.textContent; })
            .always(function () { setTimeout(ping, 15000); });
    }
    ping();
})();
</script>
@endpush
