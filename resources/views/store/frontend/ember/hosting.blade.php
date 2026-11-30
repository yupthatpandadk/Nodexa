@extends('store.layout')
@section('title','Game Server Hosting · Nodexa')
@section('description','Minecraft, FiveM og andre game servere med Nodexa-kontrolpanelet. Sammenlign pakker og bestil.')
@section('content')
<main class="nx-theme-page nx-ember-page nx-catalog-page nx-ember-hosting">
    <section class="nx-ember-pagehead">
        <div class="container nx-ember-pagehead-grid">
            <div>
                <span class="nx-ember-kicker">GAME SERVERE</span>
                <h1>Hosting bygget<br><span>omkring din server.</span></h1>
                <p class="nx-theme-lead">Sammenlign ressourcer og pris. Vælg en pakke og fortsæt direkte til konfiguration.</p>
            </div>
            <div class="nx-ember-pagehead-facts">
                <div><b>{{ $products->count() }}</b><span>aktive pakker</span></div>
                <div><b>&lt; 1 min</b><span>til serveren kører</span></div>
                <div><b>0 kr</b><span>i oprettelse</span></div>
            </div>
        </div>
    </section>

    <section class="nx-theme-section nx-ember-catalog">
        <div class="container">
            <div class="nx-ember-toolbar">
                @include('store.frontend.parts.catalog-filters')
                <a href="{{ route('store.vps') }}" class="nx-theme-secondary">Leder du efter VPS? →</a>
            </div>
            <div id="nxThemeCatalog">@include('store.frontend.parts.game-cards', ['variant' => 'ember'])</div>
            <div class="nx-theme-empty" id="nxThemeNoMatches" hidden>Ingen pakker i den valgte kategori. Vælg et andet spil.</div>
        </div>
    </section>

    <section class="nx-theme-section nx-ember-alt">
        <div class="container">
            <div class="nx-ember-heading"><div><span class="nx-ember-kicker">INKLUDERET I ALLE PAKKER</span><h2>Samme platform. Uanset pakke.</h2></div></div>
            <div class="nx-ember-included">
                <div><b>Nodexa-panelet</b><span>Live konsol, serverstatus og forbrug ét sted.</span></div>
                <div><b>Filer og SFTP</b><span>Redigér i browseren eller forbind direkte.</span></div>
                <div><b>Backups og planlægning</b><span>Automatisk drift, så du kan fokusere på spillet.</span></div>
                <div><b>Dansk support</b><span>Tickets og vidensbase, når du har brug for hjælp.</span></div>
            </div>
        </div>
    </section>
</main>
<script>
(function () {
    var game = new URLSearchParams(window.location.search).get('game');
    if (!game) return;
    var run = function () {
        var button = document.querySelector('#nxThemeFilters button[data-filter="' + game.replace(/[^a-z]/g, '') + '"]');
        if (button) button.click();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run, { once: true }); else run();
})();
</script>
@endsection
