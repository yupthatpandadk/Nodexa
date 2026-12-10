@extends('layouts.admin')

@section('title', 'Roles & Permissions')

@section('content-header')
@endsection

@section('content')
@php
    $canEdit = (bool) auth()->user()->root_admin;
    $allPerms = collect($permissions)->flatten()->count();
    $icons = [
        'Mail' => 'envelope', 'Storefront' => 'shopping-cart', 'Support' => 'life-ring', 'Error' => 'exclamation-triangle',
        'Databases' => 'database', 'Locations' => 'globe', 'Nodes' => 'sitemap', 'Servers' => 'server', 'Users' => 'users',
        'Mounts' => 'magic', 'Nests' => 'th-large', 'Roles' => 'shield', 'Website' => 'hourglass-half', 'Knowledgebase' => 'book',
        'Operations' => 'heartbeat', 'Wallet' => 'credit-card', 'CFX' => 'key', 'Flax' => 'cloud', 'Addon' => 'puzzle-piece',
    ];
    $iconFor = function ($group) use ($icons) { foreach ($icons as $k => $i) { if (str_starts_with($group, $k)) return $i; } return 'circle-o'; };
    $extraLabel = fn ($p) => match (true) {
        str_ends_with($p, '.bypass_countdown') => 'Forbi countdown',
        str_ends_with($p, '.bypass_maintenance') => 'Forbi maintenance',
        default => $p,
    };
    $swatches = ['#f97316', '#ef4444', '#eab308', '#22c55e', '#14b8a6', '#3b82f6', '#8b5cf6', '#ec4899', '#a1a1aa'];
    $editors = $roles->map(fn ($r) => ['id' => 'role-' . $r->id, 'role' => $r])->all();
    if ($canEdit) { $editors[] = ['id' => 'new', 'role' => null]; }
@endphp
<link rel="stylesheet" href="{{ asset('css/nodexa-admin-settings.css') }}?v=accent2">
<link rel="stylesheet" href="{{ asset('css/nodexa-roles.css') }}?v=1a">

<div class="nx-st nx-ro">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Roles & Permissions</span></div>
            <h1>Roles & Permissions</h1>
            <p>Bestem hvad dit team kan se og ændre i admin. Roller tildeles på hver brugers side.</p>
        </div>
        @if($canEdit)<a href="#new" class="nx-st-btn nx-st-btn--primary" data-open="new"><i class="fa fa-plus"></i> Ny rolle</a>@endif
    </div>

    @unless($canEdit)
        <div class="nx-st-alert nx-st-alert--info"><i class="fa fa-lock"></i><p><strong>Kun læsning.</strong> Det er kun ejeren (Root Admin), der kan ændre roller og rettigheder.</p></div>
    @endunless

    <div class="nx-ro-layout">
        <aside class="nx-ro-list" aria-label="Roller">
            <div class="nx-ro-owner">
                <span class="nx-ro-dot" style="--c:#f97316"><i class="fa fa-star"></i></span>
                <span><strong>Root Admin</strong><small>Fuld adgang til alt · kan ikke ændres</small></span>
            </div>
            @forelse($roles as $role)
                @php $count = count(array_intersect($role->permissions ?? [], collect($permissions)->flatten()->all())); @endphp
                <a href="#role-{{ $role->id }}" class="nx-ro-item" data-open="role-{{ $role->id }}" style="--c:{{ $role->color }}">
                    <span class="nx-ro-dot"></span>
                    <span class="nx-ro-item-main">
                        <strong>{{ $role->name }}</strong>
                        <small>{{ $role->users_count }} {{ $role->users_count === 1 ? 'bruger' : 'brugere' }} · {{ $count }}/{{ $allPerms }} rettigheder</small>
                        <span class="nx-ro-meter"><i style="width:{{ $allPerms ? round($count / $allPerms * 100) : 0 }}%"></i></span>
                    </span>
                    <i class="fa fa-angle-right nx-ro-item-chev"></i>
                </a>
            @empty
                <div class="nx-st-empty"><i class="fa fa-shield"></i>Ingen roller endnu.</div>
            @endforelse
        </aside>

        <div class="nx-ro-editors">
            @foreach($editors as $editor)
                @php
                    $role = $editor['role'];
                    $isNew = $role === null;
                    $has = fn ($p) => !$isNew && $role->hasPermission($p);
                    $color = $isNew ? '#3b82f6' : $role->color;
                @endphp
                <form method="POST" action="{{ $isNew ? route('admin.roles.store') : route('admin.roles.update', ['role' => $role->id]) }}"
                      class="nx-ro-editor" id="editor-{{ $editor['id'] }}" data-editor="{{ $editor['id'] }}" data-nx-dirty hidden>
                    @csrf
                    @unless($isNew) @method('PATCH') @endunless
                    <section class="nx-st-card">
                        <div class="nx-st-card-head nx-ro-head" style="--c:{{ $color }}">
                            <span class="nx-ro-avatar" data-avatar>{{ $isNew ? '+' : mb_strtoupper(mb_substr($role->name, 0, 1)) }}</span>
                            <div>
                                <h2 data-title>{{ $isNew ? 'Ny rolle' : $role->name }}</h2>
                                <p>{{ $isNew ? 'Giv rollen et navn og vælg hvad den må.' : ($role->description ?: 'Ingen beskrivelse') }}</p>
                            </div>
                            <span class="nx-st-badge nx-st-badge--accent" data-count></span>
                        </div>
                        <div class="nx-st-card-body">
                            <div class="nx-st-grid">
                                <div class="nx-st-field">
                                    <label for="name-{{ $editor['id'] }}">Navn</label>
                                    <input id="name-{{ $editor['id'] }}" type="text" name="name" maxlength="100" required value="{{ $isNew ? '' : $role->name }}" placeholder="Fx Support" @disabled(!$canEdit) data-name>
                                </div>
                                <div class="nx-st-field">
                                    <label for="desc-{{ $editor['id'] }}">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                                    <input id="desc-{{ $editor['id'] }}" type="text" name="description" maxlength="255" value="{{ $isNew ? '' : $role->description }}" placeholder="Hvad bruges rollen til?" @disabled(!$canEdit)>
                                </div>
                                <div class="nx-st-field nx-st-span">
                                    <span class="nx-st-label">Farve</span>
                                    <div class="nx-ro-colors">
                                        @foreach($swatches as $sw)
                                            <button type="button" class="nx-ro-swatch" style="--c:{{ $sw }}" data-swatch="{{ $sw }}" aria-label="Farve {{ $sw }}" @disabled(!$canEdit)></button>
                                        @endforeach
                                        <label class="nx-ro-custom" title="Egen farve"><input type="color" name="color" value="{{ $color }}" @disabled(!$canEdit) data-color><i class="fa fa-eyedropper"></i></label>
                                    </div>
                                </div>
                            </div>

                            <hr class="nx-st-sep">

                            <div class="nx-ro-tools">
                                <p class="nx-st-subhead" style="margin:0">Rettigheder</p>
                                <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" placeholder="Søg område" data-filter data-nx-ignore autocomplete="off" aria-label="Søg område"></div>
                                @if($canEdit)
                                    <div class="nx-st-actions">
                                        <button type="button" class="nx-st-btn nx-st-btn--sm" data-preset="view"><i class="fa fa-eye"></i> Kun læse</button>
                                        <button type="button" class="nx-st-btn nx-st-btn--sm" data-preset="all"><i class="fa fa-check-square-o"></i> Fuld adgang</button>
                                        <button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" data-preset="none"><i class="fa fa-times"></i> Ryd</button>
                                    </div>
                                @endif
                            </div>

                            <div class="nx-ro-matrix" role="table" aria-label="Rettigheder">
                                <div class="nx-ro-row nx-ro-row--head" role="row">
                                    <span role="columnheader">Område</span><span role="columnheader">Se</span><span role="columnheader">Administrer</span><span role="columnheader">Ekstra</span>
                                </div>
                                @foreach($permissions as $group => $items)
                                    @php
                                        $view = collect($items)->first(fn ($p) => str_ends_with($p, '.view'));
                                        $manage = collect($items)->first(fn ($p) => str_ends_with($p, '.manage'));
                                        $extras = collect($items)->reject(fn ($p) => $p === $view || $p === $manage);
                                    @endphp
                                    <div class="nx-ro-row" role="row" data-area="{{ mb_strtolower($group) }}">
                                        <span class="nx-ro-area" role="cell"><i class="fa fa-{{ $iconFor($group) }}"></i>{{ $group }}</span>
                                        <span role="cell" data-label="Se">
                                            @if($view)
                                                <label class="nx-ro-check"><input type="checkbox" name="permissions[]" value="{{ $view }}" data-kind="view" @checked($has($view)) @disabled(!$canEdit)><span aria-hidden="true"></span><em class="sr-only">{{ $group }}: se</em></label>
                                            @else<span class="nx-ro-na">–</span>@endif
                                        </span>
                                        <span role="cell" data-label="Administrer">
                                            @if($manage)
                                                <label class="nx-ro-check"><input type="checkbox" name="permissions[]" value="{{ $manage }}" data-kind="manage" @checked($has($manage)) @disabled(!$canEdit)><span aria-hidden="true"></span><em class="sr-only">{{ $group }}: administrer</em></label>
                                            @else<span class="nx-ro-na" title="Kun visning findes">–</span>@endif
                                        </span>
                                        <span role="cell" class="nx-ro-extras">
                                            @foreach($extras as $extra)
                                                <label class="nx-st-chip"><input type="checkbox" name="permissions[]" value="{{ $extra }}" data-kind="extra" @checked($has($extra)) @disabled(!$canEdit)><span><i class="fa fa-unlock"></i> {{ $extraLabel($extra) }}</span></label>
                                            @endforeach
                                        </span>
                                    </div>
                                @endforeach
                                <div class="nx-st-empty" data-none hidden><i class="fa fa-search"></i>Intet område matcher.</div>
                            </div>
                            <p class="nx-st-note"><i class="fa fa-info-circle"></i> <strong>Administrer</strong> giver også <strong>Se</strong>. Indstillinger, API og Update Center er altid kun for ejeren.</p>
                        </div>
                    </section>

                    @unless($isNew)
                        <section class="nx-st-card" style="margin-top:18px">
                            <div class="nx-st-card-head">
                                <span class="nx-st-card-icon"><i class="fa fa-users"></i></span>
                                <div><h2>Medlemmer</h2><p>Tildel eller fjern rollen på brugerens side.</p></div>
                                <span class="nx-st-badge">{{ $role->users_count }}</span>
                            </div>
                            <div class="nx-st-card-body">
                                @if($role->users->isEmpty())
                                    <div class="nx-st-empty"><i class="fa fa-user-plus"></i>Ingen har denne rolle endnu. Åbn en bruger under <a href="{{ route('admin.users') }}" style="color:var(--st-accent)">Users</a> for at tildele den.</div>
                                @else
                                    <div class="nx-ro-members">
                                        @foreach($role->users as $member)
                                            <a href="{{ route('admin.users.view', $member->id) }}" class="nx-st-row">
                                                <span class="nx-st-row-avatar">@if(\Pterodactyl\Services\Nodexa\UserAvatar::hasUpload($member))<img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url($member) }}" alt="" loading="lazy">@else{{ mb_substr($member->username, 0, 1) }}@endif</span>
                                                <span class="nx-st-row-main"><strong>{{ $member->username }}</strong><small>{{ $member->email }}</small></span>
                                                <i class="fa fa-angle-right" style="color:var(--st-dim)"></i>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </section>
                    @endunless

                    @if($canEdit)
                        <div class="nx-st-savebar">
                            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">{{ $isNew ? 'Rollen oprettes, når du gemmer.' : 'Alle ændringer er gemt.' }}</span></p>
                            <div class="nx-st-actions">
                                @unless($isNew)
                                    <button type="submit" form="delete-role-{{ $role->id }}" class="nx-st-btn nx-st-btn--ghost nx-st-btn--danger"><i class="fa fa-trash-o"></i> Slet</button>
                                @endunless
                                <button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> {{ $isNew ? 'Opret rolle' : 'Gem rolle' }}</button>
                            </div>
                        </div>
                    @endif
                </form>
                @if(!$isNew && $canEdit)
                    <form id="delete-role-{{ $role->id }}" method="POST" action="{{ route('admin.roles.delete', ['role' => $role->id]) }}"
                          onsubmit="return confirm({{ json_encode('Slet rollen ' . $role->name . '?' . ($role->users_count ? ' ' . $role->users_count . ' bruger(e) mister rettighederne.' : '')) }});">
                        @csrf @method('DELETE')
                    </form>
                @endif
            @endforeach

            @if($roles->isEmpty() && !$canEdit)
                <div class="nx-st-empty"><i class="fa fa-shield"></i>Der er ingen roller.</div>
            @endif
        </div>
    </div>
</div>

<script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
<script>
(function () {
    var editors = document.querySelectorAll('.nx-ro-editor');
    var items = document.querySelectorAll('[data-open]');
    var total = {{ (int) $allPerms }};

    function open(id, scroll) {
        var target = document.getElementById('editor-' + id) || editors[0];
        if (!target) return;
        id = target.getAttribute('data-editor');
        editors.forEach(function (e) { e.hidden = e !== target; });
        document.querySelectorAll('.nx-ro-item').forEach(function (i) { i.classList.toggle('is-active', i.getAttribute('data-open') === id); });
        if (history.replaceState) history.replaceState(null, '', '#' + id);
        if (scroll && window.innerWidth < 1000) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (id === 'new') { var n = target.querySelector('[data-name]'); if (n) setTimeout(function () { n.focus(); }, 50); }
    }
    items.forEach(function (i) { i.addEventListener('click', function (e) { e.preventDefault(); open(i.getAttribute('data-open'), true); }); });

    editors.forEach(function (form) {
        var head = form.querySelector('.nx-ro-head');
        var color = form.querySelector('[data-color]');
        var name = form.querySelector('[data-name]');
        var count = form.querySelector('[data-count]');
        var boxes = form.querySelectorAll('input[name="permissions[]"]');

        function refresh() {
            var n = 0; boxes.forEach(function (b) { if (b.checked) n++; });
            count.textContent = n + '/' + total + ' rettigheder';
            head.style.setProperty('--c', color.value);
            form.querySelectorAll('[data-swatch]').forEach(function (s) { s.classList.toggle('is-active', s.getAttribute('data-swatch').toLowerCase() === color.value.toLowerCase()); });
            if (name && name.value.trim()) {
                form.querySelector('[data-title]').textContent = name.value.trim();
                form.querySelector('[data-avatar]').textContent = name.value.trim().charAt(0).toUpperCase();
            }
            form.querySelectorAll('.nx-ro-row[data-area]').forEach(function (row) {
                var m = row.querySelector('[data-kind=manage]'), v = row.querySelector('[data-kind=view]');
                if (m && v && {{ $canEdit ? 'true' : 'false' }}) v.disabled = m.checked;
                row.classList.toggle('is-on', !!row.querySelector('input:checked'));
            });
        }
        // Manage implies view: tick view and keep it locked while manage is on.
        form.addEventListener('change', function (e) {
            if (e.target.matches('[data-kind=manage]') && e.target.checked) {
                var v = e.target.closest('.nx-ro-row').querySelector('[data-kind=view]'); if (v) v.checked = true;
            }
            refresh();
        });
        form.addEventListener('input', refresh);
        // Disabled checkboxes are not submitted; re-enable before sending so view stays saved.
        form.addEventListener('submit', function () { if ({{ $canEdit ? 'true' : 'false' }}) boxes.forEach(function (b) { b.disabled = false; }); });

        form.querySelectorAll('[data-swatch]').forEach(function (s) {
            s.addEventListener('click', function () { color.value = s.getAttribute('data-swatch'); form.dispatchEvent(new Event('nx:dirty')); refresh(); });
        });
        form.querySelectorAll('[data-preset]').forEach(function (b) {
            b.addEventListener('click', function () {
                var p = b.getAttribute('data-preset');
                boxes.forEach(function (box) { box.checked = p === 'all' || (p === 'view' && box.getAttribute('data-kind') === 'view'); });
                form.dispatchEvent(new Event('nx:dirty')); refresh();
            });
        });
        var filter = form.querySelector('[data-filter]');
        filter.addEventListener('input', function () {
            var t = filter.value.trim().toLowerCase(), shown = 0;
            form.querySelectorAll('.nx-ro-row[data-area]').forEach(function (row) { var on = !t || row.getAttribute('data-area').indexOf(t) !== -1; row.hidden = !on; if (on) shown++; });
            form.querySelector('[data-none]').hidden = shown > 0;
        });
        refresh();
    });

    open((location.hash || '').slice(1) || (editors[0] ? editors[0].getAttribute('data-editor') : ''), false);
})();
</script>
@endsection
