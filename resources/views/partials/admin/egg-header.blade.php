{{-- Shared header + tabs for admin/eggs/*. Expects $egg and $eggTab. --}}
@include('partials.admin.manage-assets')
@php
    $nxEggTabs = [
        'configuration' => ['admin.nests.egg.view', 'sliders', 'Konfiguration'],
        'variables' => ['admin.nests.egg.variables', 'code', 'Variabler'],
        'scripts' => ['admin.nests.egg.scripts', 'terminal', 'Installationsscript'],
    ];
@endphp
<div class="nx-st-head">
    <div>
        <div class="nx-st-crumb">
            <a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i>
            <a href="{{ route('admin.nests') }}">Nests</a><i class="fa fa-angle-right"></i>
            <a href="{{ route('admin.nests.view', $egg->nest->id) }}">{{ $egg->nest->name }}</a><i class="fa fa-angle-right"></i>
            <span>{{ $egg->name }}</span>
        </div>
        <h1>{{ $egg->name }}</h1>
        <p>{{ \Illuminate\Support\Str::limit($egg->description, 120) ?: 'Egg #' . $egg->id }}</p>
    </div>
    <div class="nx-st-actions">
        <span class="nx-st-badge"><i class="fa fa-gamepad"></i> {{ $egg->servers()->count() }} servere</span>
        <a href="{{ route('admin.nests.egg.export', ['egg' => $egg->id]) }}" class="nx-st-btn nx-st-btn--sm"><i class="fa fa-download"></i> Download JSON</a>
    </div>
</div>
<nav class="nx-st-tabs nx-nv-tabs" aria-label="Egg">
    @foreach($nxEggTabs as $key => [$route, $icon, $label])
        <a href="{{ route($route, $egg->id) }}" @class(['nx-st-tab', 'is-active' => $key === $eggTab]) @if($key === $eggTab) aria-current="page" @endif>
            <span class="nx-st-tab-icon"><i class="fa fa-{{ $icon }}"></i></span><span><strong>{{ $label }}</strong></span>
        </a>
    @endforeach
</nav>
@if($egg->author === 'support@pterodactyl.io')
    <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-exclamation-triangle"></i><p><strong>Officielt egg.</strong> Ændringer her kan ødelægge servere, der bruger det. Lav hellere en kopi (download og importér).</p></div>
@endif
