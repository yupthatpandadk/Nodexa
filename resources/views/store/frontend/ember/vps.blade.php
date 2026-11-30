@extends('store.layout')
@section('title','VPS Hosting · Nodexa')
@section('description','VPS med root-adgang, valgfrit styresystem og automatisk oprettelse i Nodexa.')
@section('content')
<main class="nx-theme-page nx-ember-page nx-vps-page nx-ember-vps">
    <section class="nx-ember-pagehead">
        <div class="container nx-ember-pagehead-grid">
            <div>
                <span class="nx-ember-kicker">VPS</span>
                <h1>Din egen server.<br><span>Fuld root-adgang.</span></h1>
                <p class="nx-theme-lead">Vælg ressourcer og styresystem. Din VPS oprettes automatisk efter betaling og styres fra kundeområdet.</p>
                <div class="nx-theme-ctas"><a href="#nxVpsPlans" class="nx-theme-primary">Se VPS-pakker ↓</a></div>
            </div>
            <div class="nx-ember-pagehead-facts">
                <div><b>Root</b><span>fuld adgang</span></div>
                <div><b>Linux</b><span>vælg styresystem</span></div>
                <div><b>IPv4</b><span>fast adresse</span></div>
            </div>
        </div>
    </section>

    <section class="nx-theme-section" id="nxVpsPlans">
        <div class="container">
            <div class="nx-ember-heading"><div><span class="nx-ember-kicker">VPS-PAKKER</span><h2>Vælg din VPS.</h2></div><p>Sammenlign CPU, RAM og lagerplads.</p></div>
            @if(!$configured)<div class="nx-theme-vps-warning" role="status">VPS-bestilling er midlertidigt utilgængelig, fordi VPS-tjenesten ikke er tilgængelig.</div>@endif
            @include('store.frontend.parts.vps-cards', ['variant' => 'ember'])
        </div>
    </section>

    <section class="nx-theme-section nx-ember-alt">
        <div class="container">
            <ol class="nx-ember-how">
                <li><b>1</b><h3>Vælg pakke og OS</h3><p>Vælg ressourcer og styresystem til din VPS.</p></li>
                <li><b>2</b><h3>Betal</h3><p>Første faktura oprettes, og du betaler sikkert online.</p></li>
                <li><b>3</b><h3>Log ind</h3><p>Din VPS oprettes automatisk og vises i kundeområdet med IP og status.</p></li>
            </ol>
        </div>
    </section>
</main>
@endsection
