@extends('store.layout')
@section('title','Nodexa · Game Server Hosting')
@section('description','Game server hosting til Minecraft, FiveM og VPS med Nodexa-kontrolpanelet. Klar på under et minut.')
@section('content')
@php
    $nxPrice = function ($amount) use ($globalSale) {
        $value = (float) $amount;
        if ($globalSale) {
            $value = round($value * (1 - ((float) $globalSale->percent / 100)), 2);
        }
        return number_format($value, $value == floor($value) ? 0 : 2, ',', '.');
    };
    $nxFrom = function (string $game) use ($products) {
        return $products->filter(fn ($p) => mb_strtolower((string) $p->game) === $game)->min('price_monthly');
    };
    $nxMinecraft = $nxFrom('minecraft');
    $nxFivem = $nxFrom('fivem');
@endphp
<main class="nx-theme-page nx-ember-page nx-ember-home">
    <section class="nx-ember-hero">
        <div class="container nx-ember-hero-grid">
            <div class="nx-ember-hero-copy">
                <span class="nx-ember-chip nx-ember-chip--live"><i></i> Alle systemer kører</span>
                <h1>Din server.<br><span>Under fuld kontrol.</span></h1>
                <p class="nx-theme-lead">Game server hosting til Minecraft, FiveM og VPS. Bestil, betal, og styr konsol, filer og backups fra ét panel.</p>
                <div class="nx-theme-ctas">
                    <a href="{{ route('store.hosting') }}" class="nx-theme-primary">Se serverpakker →</a>
                    <a href="{{ route('store.features') }}" class="nx-theme-secondary">Udforsk platformen</a>
                </div>
                <ul class="nx-ember-checks">
                    <li>Klar på under et minut</li>
                    <li>Web-filhåndtering og SFTP</li>
                    <li>Automatiske backups</li>
                </ul>
            </div>
            <div class="nx-ember-preview" aria-hidden="true">
                <div class="nx-ember-preview-side">
                    <span class="nx-ember-preview-logo"></span>
                    <i class="is-active"></i><i></i><i></i><i></i><i></i>
                </div>
                <div class="nx-ember-preview-main">
                    <div class="nx-ember-preview-head">
                        <div><b>Nordic Roleplay</b><small>FiveM · Node CPH-02</small></div>
                        <span class="nx-ember-pill nx-ember-pill--good">Online</span>
                    </div>
                    <div class="nx-ember-preview-stats">
                        <div><small>CPU</small><b>62 %</b><i style="--w:62%"></i></div>
                        <div><small>RAM</small><b>7,1 GB</b><i style="--w:59%"></i></div>
                        <div><small>Spillere</small><b>48/64</b><i style="--w:75%"></i></div>
                    </div>
                    <div class="nx-ember-preview-console">
                        <span class="ok">✓ qb-core startet · 12 jobs indlæst</span>
                        <span class="ok">✓ Database forbundet</span>
                        <span class="info">→ Mads_K forbandt</span>
                        <span class="info">→ Sofie.R forbandt</span>
                        <span class="dim">› skriv en kommando…</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="nx-ember-strip">
        <div class="container">
            <div><b>Konsol</b><span>Live output og kommandoer</span></div>
            <div><b>Filer & SFTP</b><span>Redigér i browseren</span></div>
            <div><b>Databaser</b><span>MySQL med ét klik</span></div>
            <div><b>Backups</b><span>Planlagte og manuelle</span></div>
        </div>
    </section>

    <section class="nx-theme-section">
        <div class="container">
            <div class="nx-ember-heading">
                <div><span class="nx-ember-kicker">01 · VÆLG SPIL</span><h2>Hvad vil du hoste?</h2></div>
                <a href="{{ route('store.hosting') }}" class="nx-theme-secondary">Alle pakker →</a>
            </div>
            <div class="nx-ember-games">
                <a href="{{ route('store.hosting') }}?game=minecraft" class="nx-ember-game">
                    <span class="nx-ember-game-mark">MC</span>
                    <h3>Minecraft</h3>
                    <p>Vanilla, Paper og modpacks. Spillerliste og chat direkte i panelet.</p>
                    <span class="nx-ember-game-foot">@if($nxMinecraft !== null)fra <b>{{ $nxPrice($nxMinecraft) }} kr</b>/md.@else Se pakker @endif <i>→</i></span>
                </a>
                <a href="{{ route('store.hosting') }}?game=fivem" class="nx-ember-game">
                    <span class="nx-ember-game-mark">FM</span>
                    <h3>FiveM</h3>
                    <p>RP-servere med txAdmin, resources og FXServer-opstart klar fra start.</p>
                    <span class="nx-ember-game-foot">@if($nxFivem !== null)fra <b>{{ $nxPrice($nxFivem) }} kr</b>/md.@else Se pakker @endif <i>→</i></span>
                </a>
                <a href="{{ route('store.vps') }}" class="nx-ember-game">
                    <span class="nx-ember-game-mark">VM</span>
                    <h3>VPS</h3>
                    <p>Egen virtuel server med root-adgang, valgfrit styresystem og fast IP.</p>
                    <span class="nx-ember-game-foot">Se VPS-pakker <i>→</i></span>
                </a>
            </div>
        </div>
    </section>

    <section class="nx-theme-section nx-ember-alt">
        <div class="container">
            <div class="nx-ember-heading">
                <div><span class="nx-ember-kicker">02 · POPULÆRE PAKKER</span><h2>Serverpakker uden gætværk.</h2></div>
                <p>Ressourcer og månedspris står direkte på hver pakke.</p>
            </div>
            @include('store.frontend.parts.game-cards', ['limit' => 3, 'variant' => 'ember'])
        </div>
    </section>

    <section class="nx-theme-section">
        <div class="container">
            <div class="nx-ember-heading">
                <div><span class="nx-ember-kicker">03 · PLATFORMEN</span><h2>Alt du bruger. Intet du ikke gør.</h2></div>
                <a href="{{ route('store.features') }}" class="nx-theme-secondary">Se hele platformen →</a>
            </div>
            <div class="nx-ember-bento">
                <div class="nx-ember-tile nx-ember-tile--wide">
                    <span class="nx-ember-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m4 17 6-6-6-6M12 19h8"/></svg></span>
                    <h3>Live konsol og power</h3>
                    <p>Følg output i realtid, send kommandoer og start, genstart eller stop serveren med ét klik.</p>
                    <div class="nx-ember-mini-console"><span>[OK] Server started on port 30120</span><span>[JOIN] Mads_K connected</span></div>
                </div>
                <div class="nx-ember-tile">
                    <span class="nx-ember-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg></span>
                    <h3>Filer og SFTP</h3>
                    <p>Redigér filer i browseren eller forbind med SFTP.</p>
                </div>
                <div class="nx-ember-tile">
                    <span class="nx-ember-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg></span>
                    <h3>Databaser</h3>
                    <p>Opret MySQL-databaser og administrér dem fra panelet.</p>
                </div>
                <div class="nx-ember-tile">
                    <span class="nx-ember-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v10h14V9M10 13h4"/></svg></span>
                    <h3>Backups</h3>
                    <p>Tag backups manuelt eller automatisk, og gendan med ét klik.</p>
                </div>
                <div class="nx-ember-tile">
                    <span class="nx-ember-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                    <h3>Planlægning</h3>
                    <p>Automatiske genstarter, kommandoer og backups på faste tider.</p>
                </div>
            </div>
        </div>
    </section>

    <section class="nx-theme-section nx-ember-alt">
        <div class="container">
            <div class="nx-ember-heading">
                <div><span class="nx-ember-kicker">04 · SÅDAN VIRKER DET</span><h2>Tre trin til din server.</h2></div>
            </div>
            <ol class="nx-ember-how">
                <li><b>1</b><h3>Vælg pakke</h3><p>Find det spil og de ressourcer, der passer til din server.</p></li>
                <li><b>2</b><h3>Betal sikkert</h3><p>Betal med kort eller Wallet-kredit. Ingen binding.</p></li>
                <li><b>3</b><h3>Spil</h3><p>Serveren oprettes automatisk og er klar i panelet med det samme.</p></li>
            </ol>
        </div>
    </section>

    <section class="nx-theme-section">
        <div class="container nx-ember-faq-wrap">
            <div><span class="nx-ember-kicker">05 · FAQ</span><h2>Det vigtigste, kort fortalt.</h2><p>Find flere svar i <a href="{{ route('knowledgebase.index') }}">vidensbasen</a> eller <a href="{{ route('store.support') }}">kontakt support</a>.</p></div>
            <div class="nx-ember-faq">
                <details><summary>Hvordan administrerer jeg min server?</summary><p>Alt foregår i Nodexa-panelet: konsol, filer, databaser, backups, planlægning og brugere.</p></details>
                <details><summary>Kan jeg bruge SFTP?</summary><p>Ja. Du finder dine SFTP-oplysninger under Indstillinger på din server.</p></details>
                <details><summary>Hvornår bliver serveren oprettet?</summary><p>Automatisk, så snart betalingen er gennemført. Normalt på under et minut.</p></details>
                <details><summary>Kan jeg opgradere senere?</summary><p>Ja. Du kan tilføje ressourcer eller skifte pakke fra kundeområdet.</p></details>
            </div>
        </div>
    </section>
</main>
@endsection
