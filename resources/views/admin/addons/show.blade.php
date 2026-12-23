@extends('layouts.admin')

@section('title', $meta['title'])

@section('content-header')
@endsection

@section('content')
@php
    $selectedEggs = collect(explode(',', (string) $addon->egg_ids))->filter()->map(fn ($id) => (int) $id)->all();
    $groups = $eggs->groupBy(fn ($egg) => optional($egg->nest)->name ?: 'Andre');
@endphp
@include('partials.admin.manage-assets')

<div class="nx-st nx-db nx-mg" style="--ad-c:{{ $meta['color'] }};--ad-bg:{{ $meta['background'] }}">
    <div class="nx-st-head">
        <div class="nx-lo-title">
            <span class="nx-ad-icon"><i class="fa {{ $meta['icon'] }}"></i></span>
            <div>
                <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.addons') }}">Addon Manager</a><i class="fa fa-angle-right"></i><span>{{ $meta['title'] }}</span></div>
                <h1>{{ $meta['title'] }}</h1>
                <p>{{ $meta['provider'] }} · {{ $meta['category'] }}</p>
            </div>
        </div>
        <a href="{{ route('admin.addons') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle addons</a>
    </div>

    <form method="POST" action="{{ route('admin.addons.update', $addon->id) }}" data-nx-dirty>
        @csrf
        @method('PATCH')
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-cube"></i></span>
                    <div><h2>Tilladte eggs</h2><p>{{ $meta['tab'] }}-fanen vises kun på servere med et valgt egg.</p></div>
                    <span class="nx-st-badge nx-st-badge--accent" id="nx-ad-count"></span>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-toolbar">
                        <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-ad-search" placeholder="Søg egg" autocomplete="off" data-nx-ignore></div>
                        <label class="nx-st-chip"><input type="checkbox" id="nx-ad-only" data-nx-ignore><span><i class="fa fa-check"></i> Kun valgte</span></label>
                    </div>
                    @foreach($groups as $nest => $list)
                        <div class="nx-ad-group" data-group>
                            <div class="nx-ad-group-head">
                                <p class="nx-st-subhead" style="margin:0">{{ $nest }}</p>
                                <button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" data-all>Vælg alle</button>
                            </div>
                            <div class="nx-ad-eggs">
                                @foreach($list as $egg)
                                    <label class="nx-ad-egg" data-search="{{ mb_strtolower($egg->name . ' ' . $nest . ' ' . $egg->id) }}">
                                        <input type="checkbox" name="egg_ids[]" value="{{ $egg->id }}" @checked(in_array($egg->id, $selectedEggs, true))>
                                        <span class="nx-ad-egg-box"><i class="fa fa-check"></i></span>
                                        <span><strong>{{ $egg->name }}</strong><small>Egg #{{ $egg->id }}</small></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <div class="nx-st-empty" id="nx-ad-none" hidden><i class="fa fa-search"></i>Ingen eggs matcher.</div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-power-off"></i></span><div><h2>Status</h2></div></div>
                    <div class="nx-st-card-body">
                        <label class="nx-st-switch"><span><strong>Addon aktivt</strong><small>Vis {{ $meta['tab'] }} på de valgte servere.</small></span><input type="checkbox" name="enabled" value="1" @checked($addon->enabled)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-info-circle"></i></span><div><h2>Om addonet</h2></div></div>
                    <div class="nx-st-card-body">
                        <dl class="nx-nv-facts" style="grid-template-columns:1fr">
                            <div><dt>Spil</dt><dd>{{ \Pterodactyl\Services\Nodexa\Addons\AddonRegistry::gameLabel($addon->name) }}</dd></div>
                            <div><dt>Kilde</dt><dd>{{ $meta['provider'] }}</dd></div>
                            <div><dt>Understøtter</dt><dd>{{ $meta['compatible_versions'] }}</dd></div>
                        </dl>
                        @if(($meta['provider'] ?? '') === 'Nodexa / Wings' || str_starts_with((string) ($meta['download_url'] ?? ''), 'internal://'))
                            <div class="nx-st-alert nx-st-alert--info" style="margin:12px 0 0"><i class="fa fa-bolt"></i><p><strong>Intet plugin kræves.</strong> Bruger Wings og konsollen. Serverejeren skal have <code>control.console</code>.</p></div>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button></div>
        </div>
    </form>

    @if($subdomains !== null && Auth::user()->root_admin)
        <form method="POST" action="{{ route('admin.addons.subdomains', $addon->id) }}" class="nx-st-card" style="margin-top:16px">
            @csrf
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cloud"></i></span><div><h2>Cloudflare</h2><p>Lav et API-token hos Cloudflare med rettigheden Zone → DNS → Edit for dine domæner. Tokenet gemmes krypteret.</p></div></div>
            <div class="nx-st-card-body" style="display:grid;gap:12px;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
                <div><label for="sd-token">API-token</label><input id="sd-token" name="token" type="password" autocomplete="new-password" placeholder="{{ $subdomains['token'] !== '' ? 'Gemt · lad stå tom for at beholde' : '' }}"></div>
                <div><label for="sd-max">Subdomæner pr. server</label><input id="sd-max" name="max" type="number" min="1" max="10" value="{{ $subdomains['max'] }}"></div>
                <div style="grid-column:1/-1"><label for="sd-domains">Domæner kunderne kan vælge</label><input id="sd-domains" name="domains" value="{{ collect($subdomains['domains'])->pluck('domain')->implode(', ') }}" placeholder="nordicnode.org, play.nordicnode.org">
                    <small>@if($subdomains['token'] === '')Forslag ud fra panelets domæne. Ret listen, og gem med dit token.@else @foreach($subdomains['domains'] as $d){{ $d['domain'] }}: {{ $d['zone'] !== '' ? 'fundet hos Cloudflare' : 'ikke fundet' }}@if(!$loop->last) · @endif @endforeach @endif Kunderne kan også bruge deres eget domæne.</small></div>
                <div style="grid-column:1/-1"><label for="sd-blocked">Blokerede navne</label><input id="sd-blocked" name="blocked" value="{{ implode(', ', $subdomains['blocked']) }}" placeholder="fx shop, nordic*"><small>Ud over de faste (www, panel, mail, api, status …). En stjerne betyder "starter med".</small></div>
                <div style="grid-column:1/-1"><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem og test</button></div>
            </div>
        </form>
    @endif

    @if($scripts !== null)
        <div class="nx-st-card" style="margin-top:16px">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-shopping-bag"></i></span><div><h2>Dine scripts</h2><p>Upload et FiveM-script som zip (med fxmanifest.lua). Kunder med adgang installerer det under fanen Scripts på deres server. Upload en ny zip med et højere versionsnummer for at give dem en opdatering.</p></div></div>
            <div class="nx-st-card-body" style="display:grid;gap:14px">
                @forelse($scripts as $s)
                    <details style="border:1px solid rgba(148,163,184,.18);border-radius:10px;padding:12px">
                        <summary style="cursor:pointer;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                            <strong>{{ $s['name'] }}</strong><code>{{ $s['slug'] }}</code><span>v{{ $s['version'] }}</span>
                            <span class="label {{ $s['enabled'] ? 'label-success' : 'label-default' }}">{{ $s['enabled'] ? 'Synlig' : 'Skjult' }}</span>
                            @if($s['free'])<span class="label label-info">Gratis</span>@endif
                            <small style="opacity:.7">{{ count($s['grants']) }} kunder · {{ $s['installs'] }} installationer · {{ number_format(($s['size'] ?? 0) / 1048576, 1, ',', '.') }} MB</small>
                        </summary>
                        <form method="POST" action="{{ route('admin.addons.scripts.save', $addon->id) }}" enctype="multipart/form-data" style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));margin-top:12px">
                            @csrf
                            <input type="hidden" name="id" value="{{ $s['id'] }}">
                            <div><label>Navn</label><input name="name" value="{{ $s['name'] }}" required></div>
                            <div><label>Mappenavn</label><input name="slug" value="{{ $s['slug'] }}"></div>
                            <div><label>Version</label><input name="version" value="{{ $s['version'] }}"></div>
                            <div><label>Købslink (https)</label><input name="buy_url" value="{{ $s['buy_url'] }}" placeholder="https://"></div>
                            <div style="grid-column:1/-1"><label>Beskrivelse</label><textarea name="description" rows="3">{{ $s['description'] }}</textarea></div>
                            <div><label>Ny zip (valgfri)</label><input type="file" name="file" accept=".zip"></div>
                            <div style="display:flex;gap:14px;align-items:end"><label><input type="checkbox" name="free" value="1" @checked($s['free'])> Gratis for alle</label><label><input type="checkbox" name="enabled" value="1" @checked($s['enabled'])> Synlig</label></div>
                            <div style="grid-column:1/-1"><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem</button></div>
                        </form>
                        <div style="margin-top:12px">
                            <label>Kunder med adgang</label>
                            @foreach($s['grants'] as $g)
                                <form method="POST" action="{{ route('admin.addons.scripts.revoke', [$addon->id, $s['id'], $g->user_id]) }}" style="display:flex;gap:8px;align-items:center;margin:4px 0">
                                    @csrf @method('DELETE')
                                    <span>{{ $g->email }}</span>@if($g->note)<small style="opacity:.7">{{ $g->note }}</small>@endif
                                    <button class="nx-st-btn" style="padding:2px 8px" title="Fjern adgang"><i class="fa fa-times"></i></button>
                                </form>
                            @endforeach
                            <form method="POST" action="{{ route('admin.addons.scripts.grant', [$addon->id, $s['id']]) }}" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px">
                                @csrf
                                <input name="email" placeholder="Kundens e-mail eller brugernavn" required style="flex:1;min-width:200px">
                                <input name="note" placeholder="Note, fx ordrenummer" style="flex:1;min-width:160px">
                                <button class="nx-st-btn"><i class="fa fa-plus"></i> Giv adgang</button>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('admin.addons.scripts.delete', [$addon->id, $s['id']]) }}" onsubmit="return confirm('Slet {{ e($s['name']) }}?')" style="margin-top:12px">
                            @csrf @method('DELETE')
                            <button class="nx-st-btn" style="color:#f87171"><i class="fa fa-trash"></i> Slet script</button>
                        </form>
                    </details>
                @empty
                    <p style="opacity:.75;margin:0">Ingen scripts endnu.</p>
                @endforelse
                <form method="POST" action="{{ route('admin.addons.scripts.save', $addon->id) }}" enctype="multipart/form-data" style="display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));border-top:1px solid rgba(148,163,184,.18);padding-top:14px">
                    @csrf
                    <div style="grid-column:1/-1"><strong>Nyt script</strong></div>
                    <div><label>Navn</label><input name="name" required placeholder="fx Advanced Garage"></div>
                    <div><label>Mappenavn</label><input name="slug" placeholder="fx nn_garage"></div>
                    <div><label>Version</label><input name="version" value="1.0.0"></div>
                    <div><label>Købslink (https)</label><input name="buy_url" placeholder="https://"></div>
                    <div style="grid-column:1/-1"><label>Beskrivelse</label><textarea name="description" rows="3"></textarea></div>
                    <div><label>Zip-fil</label><input type="file" name="file" accept=".zip" required></div>
                    <div style="display:flex;gap:14px;align-items:end"><label><input type="checkbox" name="free" value="1"> Gratis for alle</label><label><input type="checkbox" name="enabled" value="1" checked> Synlig</label></div>
                    <div style="grid-column:1/-1"><button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-upload"></i> Upload</button></div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    (function () {
        var boxes = document.querySelectorAll('input[name="egg_ids[]"]'), count = document.getElementById('nx-ad-count');
        var search = document.getElementById('nx-ad-search'), only = document.getElementById('nx-ad-only');
        function apply() {
            var n = 0; boxes.forEach(function (b) { if (b.checked) n++; });
            count.textContent = n + ' valgt';
            var t = search.value.trim().toLowerCase(), shown = 0;
            document.querySelectorAll('[data-group]').forEach(function (g) {
                var any = 0;
                g.querySelectorAll('.nx-ad-egg').forEach(function (e) {
                    var on = (!t || e.getAttribute('data-search').indexOf(t) !== -1) && (!only.checked || e.querySelector('input').checked);
                    e.hidden = !on; if (on) any++;
                });
                g.hidden = !any; shown += any;
            });
            document.getElementById('nx-ad-none').hidden = shown > 0;
        }
        search.addEventListener('input', apply); only.addEventListener('change', apply);
        boxes.forEach(function (b) { b.addEventListener('change', apply); });
        document.querySelectorAll('[data-all]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var list = btn.closest('[data-group]').querySelectorAll('.nx-ad-egg:not([hidden]) input');
                var all = Array.prototype.every.call(list, function (i) { return i.checked; });
                list.forEach(function (i) { i.checked = !all; });
                btn.closest('form').dispatchEvent(new Event('nx:dirty')); apply();
            });
        });
        apply();
    })();
    </script>
@endsection
