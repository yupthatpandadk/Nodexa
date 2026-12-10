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
<style>
.nx-ad-limit{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}
.nx-ad-limit label{display:grid;gap:6px;margin:0;font-weight:600;font-size:12px;color:var(--st-muted,#a1a1aa)}
.nx-ad-limit input{width:100%;height:42px;padding:0 12px;border-radius:10px;border:1px solid var(--st-border,#27272a);background:var(--st-bg,#09090b);color:var(--st-text,#fafafa);font:inherit;font-size:15px}
.nx-ad-limit input:focus{outline:none;border-color:var(--st-accent,#6366f1)}
.nx-ad-limit[aria-disabled=true]{opacity:.45;pointer-events:none}
.nx-ad-limit-hint{margin:10px 0 0;font-size:12.5px;color:var(--st-muted,#a1a1aa)}
.nx-ad-limit-error{margin:8px 0 0;font-size:12.5px;color:#f87171;font-weight:600}
@media(max-width:560px){.nx-ad-limit{grid-template-columns:1fr}}
</style>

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
                @if($installLimit)
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-tachometer"></i></span><div><h2>Installationsgrænse</h2><p>Hvor mange {{ $addon->name === 'minecraft-mod-manager' ? 'mods' : 'plugins' }} der må installeres pr. server.</p></div></div>
                    <div class="nx-st-card-body">
                        <label class="nx-st-switch"><span><strong>Ubegrænset</strong><small>Ingen grænse for hvor hurtigt der kan installeres.</small></span><input type="checkbox" name="install_unlimited" value="1" id="nx-ad-unlimited" @checked(old('install_unlimited', $installLimit['limit'] === 0))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        <div class="nx-ad-limit" id="nx-ad-limit-fields">
                            <label><span>Antal installationer</span><input type="number" name="install_limit" min="1" max="10000" inputmode="numeric" value="{{ old('install_limit', $installLimit['limit'] ?: \Pterodactyl\Services\Nodexa\AddonInstallLimit::DEFAULT_LIMIT) }}"></label>
                            <label><span>Pr. antal minutter</span><input type="number" name="install_period_minutes" min="1" max="1440" inputmode="numeric" value="{{ old('install_period_minutes', $installLimit['period']) }}"></label>
                        </div>
                        <p class="nx-ad-limit-hint" id="nx-ad-limit-hint"></p>
                        @error('install_limit')<p class="nx-ad-limit-error">{{ $message }}</p>@enderror
                        @error('install_period_minutes')<p class="nx-ad-limit-error">{{ $message }}</p>@enderror
                    </div>
                </section>
                @endif
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-info-circle"></i></span><div><h2>Om addonet</h2></div></div>
                    <div class="nx-st-card-body">
                        <dl class="nx-nv-facts" style="grid-template-columns:1fr">
                            <div><dt>Spil</dt><dd>Minecraft</dd></div>
                            <div><dt>Kilde</dt><dd>{{ $meta['provider'] }}</dd></div>
                            <div><dt>Understøtter</dt><dd>{{ $meta['compatible_versions'] }}</dd></div>
                        </dl>
                        @if(in_array($addon->name, ['minecraft-player-list', 'minecraft-server-chat'], true))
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

        var unlimited = document.getElementById('nx-ad-unlimited');
        if (unlimited) {
            var fields = document.getElementById('nx-ad-limit-fields'), hint = document.getElementById('nx-ad-limit-hint');
            var limit = fields.querySelector('[name=install_limit]'), period = fields.querySelector('[name=install_period_minutes]');
            var describe = function () {
                fields.setAttribute('aria-disabled', unlimited.checked ? 'true' : 'false');
                limit.disabled = unlimited.checked;
                var n = parseInt(limit.value, 10), m = parseInt(period.value, 10);
                hint.textContent = unlimited.checked
                    ? 'Der er ingen grænse. Uploads under Filer tæller aldrig med.'
                    : (n > 0 && m > 0 ? 'Hver server kan installere ' + n + ' pr. ' + (m === 1 ? 'minut' : m + ' minutter') + '. Derefter skal man vente.' : '');
            };
            [unlimited, limit, period].forEach(function (el) { el.addEventListener('input', describe); el.addEventListener('change', describe); });
            describe();
        }
    })();
    </script>
@endsection
