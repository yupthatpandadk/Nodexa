@extends('layouts.admin')
@section('title', 'Proxmox VM-skabeloner')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $stateLabels = [
        'reserved' => ['Afventer', 'mute'], 'clone_requesting' => ['Sender kloning', 'warn'], 'cloning' => ['Kloner…', 'warn'],
        'ready' => ['Klar, afventer start', 'warn'], 'start_requesting' => ['Sender opstart', 'warn'], 'starting' => ['Starter…', 'warn'],
        'running' => ['Startet', 'good'], 'failed' => ['Fejlet', 'bad'], 'unknown' => ['Kontrollér Proxmox', 'bad'],
    ];
@endphp
<style>
.nx-vt-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
.nx-vt-card { display: flex; flex-direction: column; gap: 10px; padding: 18px; border: 1px solid var(--st-line); border-radius: 16px; background: var(--st-card); min-width: 0; }
.nx-vt-card.is-on { border-color: color-mix(in srgb, var(--st-accent) 35%, var(--st-line)); }
.nx-vt-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.nx-vt-icon { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 12px; background: rgba(251,191,36,.12); color: #fbbf24; font-size: 22px; }
.nx-vt-icon.is-windows { background: rgba(96,165,250,.12); color: #60a5fa; }
.nx-vt-card h3 { margin: 4px 0 0; font-size: 16px; font-weight: 700; color: var(--st-text); }
.nx-vt-card > p { margin: 0; color: var(--st-muted); font-size: 12.5px; line-height: 1.55; }
.nx-vt-src { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border: 1px solid var(--st-line); border-radius: 10px; background: var(--st-field); color: var(--st-muted); font-size: 11.5px; }
.nx-vt-src span { overflow-wrap: anywhere; }
.nx-vt-src form { margin: 0; flex-shrink: 0; }
.nx-vt-launch { display: grid; gap: 8px; margin-top: auto; padding-top: 12px; border-top: 1px solid var(--st-line); }
.nx-vt-off { margin-top: auto; padding: 12px; border: 1.5px dashed var(--st-line2, var(--st-line)); border-radius: 12px; color: var(--st-dim); font-size: 12px; }
.nx-vt-steps { margin: 0; padding-left: 18px; display: grid; gap: 8px; color: var(--st-muted); font-size: 12.5px; line-height: 1.55; }
.nx-vt-job { display: grid; grid-template-columns: minmax(0, 1.3fr) 80px minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.2fr) 120px; gap: 12px; align-items: center; padding: 11px 14px; border-top: 1px solid var(--st-line); background: var(--st-field); }
.nx-vt-job:first-child { border-top: 0; }
.nx-vt-job > * { min-width: 0; }
.nx-vt-job--head { background: var(--st-card); color: var(--st-dim); font-size: 10.5px; font-weight: 750; letter-spacing: .07em; text-transform: uppercase; }
.nx-vt-job strong { display: block; color: var(--st-text); }
.nx-vt-job small { display: block; color: var(--st-muted); font-size: 11.5px; }
.nx-vt-job .is-err { color: var(--st-bad); overflow-wrap: anywhere; }
@media (max-width: 900px) { .nx-vt-job { grid-template-columns: minmax(0, 1fr) auto; } .nx-vt-job--head { display: none; } .nx-vt-job > :nth-child(2), .nx-vt-job > :nth-child(3), .nx-vt-job > :nth-child(4), .nx-vt-job > :nth-child(6) { display: none; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.proxmox') }}">Proxmox VE</a><i class="fa fa-angle-right"></i><span>VM-skabeloner</span></div>
            <h1>VM-skabeloner</h1>
            <p>Vælg et styresystem, giv VM'en et navn, og Nodexa laver en fuld klon og starter den, når Proxmox er færdig.</p>
        </div>
        <a href="{{ route('admin.proxmox') }}" class="nx-st-btn"><i class="fa fa-plug"></i> Proxmox-forbindelser</a>
    </div>

    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif
    @if($errors->any())
        <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
    @endif

    @if(!$ready)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-database"></i><p><strong>Databaseopdatering mangler.</strong> Kør Nodexas normale opdatering, så tabellerne til VM-skabeloner oprettes.</p></div>
    @else
        <div class="nx-db-kpis">
            <div class="nx-db-kpi"><i class="fa fa-clone"></i><span><small>Aktive skabeloner</small><strong>{{ $mapped->count() }}</strong></span></div>
            <div class="nx-db-kpi"><i class="fa fa-th-large"></i><span><small>Styresystemer</small><strong>{{ count($presets) }}</strong></span></div>
            <div class="nx-db-kpi"><i class="fa fa-desktop"></i><span><small>VM'er oprettet</small><strong>{{ $deployments->count() }}</strong></span></div>
        </div>

        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-th-large"></i></span>
                    <div><h2>Katalog</h2><p>Styresystemer med en forbundet skabelon kan oprettes med det samme.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-vt-grid">
                        @foreach($presets as $key => $preset)
                            @php $links = $mapped->where('preset_key', $key); $win = $preset['icon'] === 'windows'; @endphp
                            <article @class(['nx-vt-card', 'is-on' => $links->isNotEmpty()])>
                                <div class="nx-vt-top">
                                    <span @class(['nx-vt-icon', 'is-windows' => $win])><i class="fa {{ $win ? 'fa-windows' : 'fa-linux' }}" aria-hidden="true"></i></span>
                                    <span class="nx-mg-pill">{{ $preset['group'] }}</span>
                                </div>
                                <h3>{{ $preset['name'] }}</h3>
                                <p>{{ $preset['description'] }}</p>
                                @forelse($links as $link)
                                    <div class="nx-vt-src">
                                        <span class="nx-st-mono"><i class="fa fa-server"></i> {{ $link->connection_name }} / {{ $link->node }} / #{{ $link->source_vmid }}</span>
                                        <form method="POST" action="{{ route('admin.proxmox.templates.delete', $link->id) }}" onsubmit="return confirm('Fjern skabelonen fra Nodexa? VM\'er, der allerede er oprettet, påvirkes ikke.');">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="nx-st-btn nx-st-btn--icon nx-st-btn--ghost nx-st-btn--danger" title="Fjern skabelon" aria-label="Fjern skabelon"><i class="fa fa-times"></i></button>
                                        </form>
                                    </div>
                                    <form method="POST" action="{{ route('admin.proxmox.templates.deploy', $link->id) }}" class="nx-vt-launch" onsubmit="return confirm('Opret en ny VM fra skabelonen og start den, når kloningen er færdig?');">
                                        @csrf
                                        <input type="hidden" name="request_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                                        <input type="hidden" name="auto_start" value="1">
                                        <div class="nx-st-field">
                                            <label for="pve-name-{{ $link->id }}">Navn på den nye VM</label>
                                            <input id="pve-name-{{ $link->id }}" type="text" name="name" required minlength="2" maxlength="63" pattern="[a-z0-9][a-z0-9-]*[a-z0-9]" placeholder="fx {{ $key }}-01" autocomplete="off" spellcheck="false">
                                        </div>
                                        <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-play-circle"></i> Opret og start VM</button>
                                    </form>
                                @empty
                                    <div class="nx-vt-off"><i class="fa fa-link"></i> Forbind en Proxmox-skabelon for at slå dette styresystem til.</div>
                                @endforelse
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            <div class="nx-st-stack">
                <form method="POST" action="{{ route('admin.proxmox.templates.store') }}" class="nx-st-card">
                    @csrf
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-link"></i></span>
                        <div><h2>Forbind skabelon</h2><p>Brug en eksisterende QEMU-template i Proxmox.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        @if($connections->isEmpty())
                            <div class="nx-st-alert nx-st-alert--warn" style="margin:0 0 14px"><i class="fa fa-plug"></i><p>Du skal først <a href="{{ route('admin.proxmox') }}">forbinde Proxmox</a>.</p></div>
                        @endif
                        <div class="nx-st-field">
                            <label for="pve-tpl-connection">Proxmox-forbindelse</label>
                            <select name="connection_id" id="pve-tpl-connection" required>
                                <option value="">Vælg forbindelse</option>
                                @foreach($connections as $connection)
                                    <option value="{{ $connection->id }}" @selected((int) old('connection_id') === $connection->id)>{{ $connection->name }}{{ $connection->status !== 'connected' ? ' (ikke testet)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nx-st-field" style="margin-top:14px">
                            <label for="pve-tpl-preset">Styresystem</label>
                            <select name="preset_key" id="pve-tpl-preset" required>
                                @foreach($presets as $key => $preset)
                                    <option value="{{ $key }}" @selected(old('preset_key') === $key)>{{ $preset['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nx-st-grid" style="margin-top:14px">
                            <div class="nx-st-field">
                                <label for="pve-tpl-node">Node</label>
                                <input type="text" id="pve-tpl-node" name="node" value="{{ old('node') }}" placeholder="pve" maxlength="80" spellcheck="false" required>
                            </div>
                            <div class="nx-st-field">
                                <label for="pve-tpl-vmid">Template-id</label>
                                <input type="number" min="100" max="999999999" id="pve-tpl-vmid" name="source_vmid" value="{{ old('source_vmid') }}" placeholder="9000" required>
                            </div>
                        </div>
                        <p class="nx-st-hint">Node-navnet skal stå præcis som i Proxmox. Nodexa tjekker, at id'et faktisk er en template.</p>
                    </div>
                    <div class="nx-st-card-foot"><span></span><button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled($connections->isEmpty())><i class="fa fa-check"></i> Slå skabelon til</button></div>
                </form>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-question-circle"></i></span>
                        <div><h2>Sådan virker det</h2></div>
                    </div>
                    <div class="nx-st-card-body">
                        <ol class="nx-vt-steps">
                            <li>Forbind Proxmox med et API-token, der må klone og starte VM'er.</li>
                            <li>Lav en ren Windows- eller Linux-template i Proxmox, gerne med cloud-init og QEMU Guest Agent.</li>
                            <li>Vælg styresystem, node og template-id i formularen.</li>
                            <li>Skriv et navn i kataloget, og klik <strong>Opret og start VM</strong>.</li>
                        </ol>
                        <p class="nx-st-hint" style="margin-top:12px">Kloningen kører i baggrunden og kan tage et stykke tid. VM'en arver CPU, RAM, netværk og disk fra skabelonen. Windows kræver en gyldig licens og sysprep.</p>
                    </div>
                </section>
            </div>
        </div>

        <section class="nx-st-card" style="margin-top:18px">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-tasks"></i></span>
                <div><h2>VM-oprettelser</h2><p>Status for VM'er startet fra Nodexa.</p></div>
                <form method="POST" action="{{ route('admin.proxmox.deployments.refresh') }}" style="margin:0">@csrf<button type="submit" class="nx-st-btn nx-st-btn--sm"><i class="fa fa-refresh"></i> Opdatér status</button></form>
            </div>
            <div class="nx-st-card-body">
                @if($deployments->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-desktop"></i>Du har ikke oprettet en VM fra Nodexa endnu.</div>
                @else
                    <div class="nx-sv-rows" style="border:1px solid var(--st-line);border-radius:14px;overflow:hidden">
                        <div class="nx-vt-job nx-vt-job--head"><span>VM</span><span>Id</span><span>Styresystem</span><span>Proxmox</span><span>Status</span><span>Oprettet</span></div>
                        @foreach($deployments as $job)
                            @php [$sLabel, $sTone] = $stateLabels[$job->status] ?? [$job->status, 'mute']; @endphp
                            <div class="nx-vt-job">
                                <span><strong>{{ $job->name }}</strong><small>{{ $job->node }}</small></span>
                                <span class="nx-st-mono">{{ $job->vmid }}</span>
                                <span>{{ $presets[$job->preset_key]['name'] ?? $job->preset_key }}</span>
                                <span>{{ $job->connection_name ?: 'Frakoblet' }}</span>
                                <span><span class="nx-mg-pill nx-mg-pill--{{ $sTone }}">{{ $sLabel }}</span>@if($job->last_error)<small class="is-err">{{ $job->last_error }}</small>@endif</span>
                                <span><small>{{ \Carbon\Carbon::parse($job->created_at)->format('d.m.Y H:i') }}</small></span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
