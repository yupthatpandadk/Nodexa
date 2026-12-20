@extends('layouts.admin')

@section('title')
    {{ $user->username }}
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-node-view.css') }}?v=1a">
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
@php
    $isRoot = (bool) auth()->user()->root_admin;
    $servers = $user->servers;
    $admin = (string) (int) old('root_admin', $user->root_admin);
@endphp
<div class="nx-st nx-db nx-mg nx-nv nx-sv">
    <div class="nx-nv-head">
        <div class="nx-nv-id">
            <span class="nx-nv-status {{ $user->root_admin ? 'is-info' : '' }}" style="overflow:hidden;padding:0">
                <img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url($user, 120) }}" alt="" style="width:100%;height:100%;object-fit:cover">
            </span>
            <div style="min-width:0">
                <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.users') }}">Brugere</a><i class="fa fa-angle-right"></i><span>{{ $user->username }}</span></div>
                <h1>{{ trim($user->name_first . ' ' . $user->name_last) ?: $user->username }}</h1>
                <div class="nx-nv-meta">
                    <span><i class="fa fa-at"></i> {{ $user->username }}</span>
                    <span><i class="fa fa-envelope-o"></i> {{ $user->email }}</span>
                    @if($user->root_admin)<span class="nx-mg-pill nx-mg-pill--warn"><i class="fa fa-star"></i> Root Admin</span>@endif
                    @foreach($user->roles as $role)<span class="nx-mg-pill"><i class="fa fa-circle" style="color:{{ $role->color }}"></i> {{ $role->name }}</span>@endforeach
                    <span><i class="fa fa-shield"></i> 2FA {{ $user->use_totp ? 'slået til' : 'slået fra' }}</span>
                    @if($user->created_at)<span><i class="fa fa-calendar-o"></i> Oprettet {{ $user->created_at->format('d.m.Y') }}</span>@endif
                </div>
            </div>
        </div>
        <a href="{{ route('admin.users') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle brugere</a>
    </div>

    <form action="{{ route('admin.users.view', $user->id) }}" method="POST" data-nx-dirty>
        @csrf
        @method('PATCH')
        <div class="nx-st-cols nx-st-cols--even">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-id-card-o"></i></span>
                    <div><h2>Identitet</h2><p>Navn, login og sprog.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-grid">
                        <div class="nx-st-field">
                            <label for="uv-first">Fornavn</label>
                            <input id="uv-first" type="text" name="name_first" value="{{ old('name_first', $user->name_first) }}" autocomplete="off">
                        </div>
                        <div class="nx-st-field">
                            <label for="uv-last">Efternavn</label>
                            <input id="uv-last" type="text" name="name_last" value="{{ old('name_last', $user->name_last) }}" autocomplete="off">
                        </div>
                        <div class="nx-st-field nx-st-span">
                            <label for="uv-email">E-mail</label>
                            <div class="nx-st-input-icon"><i class="fa fa-envelope-o"></i><input id="uv-email" type="email" name="email" value="{{ old('email', $user->email) }}" autocomplete="off"></div>
                        </div>
                        <div class="nx-st-field">
                            <label for="uv-username">Brugernavn</label>
                            <div class="nx-st-input-icon"><i class="fa fa-at"></i><input id="uv-username" type="text" name="username" value="{{ old('username', $user->username) }}" autocomplete="off" spellcheck="false"></div>
                        </div>
                        <div class="nx-st-field">
                            <label for="uv-lang">Sprog</label>
                            <select id="uv-lang" name="language">
                                @foreach($languages as $key => $value)
                                    <option value="{{ $key }}" @selected(old('language', $user->language) === $key)>{{ $value }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-star"></i></span>
                        <div><h2>Adgang</h2><p>Fuld admin eller almindelig kunde.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-seg nx-st-seg--block" role="radiogroup" aria-label="Administrator">
                            <label><input type="radio" name="root_admin" value="0" @checked($admin === '0') @disabled(! $isRoot)><span><i class="fa fa-user"></i> Kunde</span></label>
                            <label><input type="radio" name="root_admin" value="1" @checked($admin === '1') @disabled(! $isRoot)><span><i class="fa fa-star"></i> Root Admin</span></label>
                        </div>
                        <p class="nx-st-hint">{{ $isRoot ? 'Root Admin har fuld adgang til alt. Brug hellere en rolle til medarbejdere.' : 'Kun en Root Admin kan ændre dette.' }}</p>
                    </div>
                </section>

                <section class="nx-st-card">
                    <div class="nx-st-card-head">
                        <span class="nx-st-card-icon"><i class="fa fa-key"></i></span>
                        <div><h2>Ny adgangskode</h2><p>Lad feltet være tomt for at beholde den nuværende.</p></div>
                    </div>
                    <div class="nx-st-card-body">
                        <div class="nx-st-field">
                            <label for="uv-pass">Adgangskode <span class="nx-st-opt">valgfri</span></label>
                            <div class="nx-st-secret">
                                <input id="uv-pass" type="password" name="password" autocomplete="new-password" minlength="8">
                                <button type="button" class="nx-st-btn nx-st-btn--icon" data-nx-reveal="uv-pass" aria-label="Vis eller skjul adgangskoden" aria-pressed="false"><i class="fa fa-eye"></i></button>
                                <button type="button" class="nx-st-btn nx-st-btn--icon" id="uv-gen" aria-label="Generér adgangskode" title="Generér"><i class="fa fa-magic"></i></button>
                            </div>
                            <p class="nx-st-hint">Brugeren får ingen besked, når du ændrer adgangskoden. Giv den selv videre.</p>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">Alle ændringer er gemt.</span></p>
            <div class="nx-st-actions"><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem bruger</button></div>
        </div>
    </form>

    <div class="nx-st-cols nx-st-cols--even" style="margin-top:18px">
        <form action="{{ route('admin.roles.assign', $user) }}" method="POST" class="nx-st-card">
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-shield"></i></span>
                <div><h2>Roller</h2><p>Giver admin-adgang til udvalgte dele af panelet.</p></div>
                <a href="{{ route('admin.roles') }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost"><i class="fa fa-cog"></i> Roller</a>
            </div>
            <div class="nx-st-card-body" style="display:grid;gap:8px">
                @forelse($roles as $role)
                    <label class="nx-st-switch">
                        <span><strong><i class="fa fa-circle" style="color:{{ $role->color }};font-size:10px;margin-right:6px"></i>{{ $role->name }}</strong>@if($role->description)<small>{{ $role->description }}</small>@endif</span>
                        <input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($user->roles->contains($role->id)) @disabled(! $isRoot)>
                        <span class="nx-st-toggle" aria-hidden="true"></span>
                    </label>
                @empty
                    <div class="nx-st-empty"><i class="fa fa-shield"></i>Der er ingen roller endnu. <a href="{{ route('admin.roles') }}">Opret en rolle</a>.</div>
                @endforelse
                <p class="nx-st-hint">Root Admin har altid fuld adgang, uanset roller.</p>
            </div>
            @if($isRoot && $roles->count())
                <div class="nx-st-card-foot"><span></span><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Gem roller</button></div>
            @endif
        </form>

        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-gamepad"></i></span>
                <div><h2>Servere</h2><p>{{ $servers->count() }} {{ $servers->count() === 1 ? 'server' : 'servere' }} ejet af brugeren.</p></div>
                <a href="{{ route('admin.servers.new') }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost"><i class="fa fa-plus"></i> Ny server</a>
            </div>
            <div class="nx-st-card-body" style="display:grid;gap:8px">
                @forelse($servers->take(8) as $s)
                    <a href="{{ route('admin.servers.view', $s->id) }}" class="nx-sv-person">
                        <span class="nx-sv-ico"><i class="fa fa-gamepad"></i></span>
                        <span><strong>{{ $s->name }}</strong><small>{{ $s->uuidShort }}{{ $s->isSuspended() ? ' · suspenderet' : '' }}</small></span>
                        <i class="fa fa-angle-right"></i>
                    </a>
                @empty
                    <div class="nx-st-empty"><i class="fa fa-gamepad"></i>Brugeren ejer ingen servere.</div>
                @endforelse
                @if($servers->count() > 8)
                    <a href="{{ route('admin.servers', ['filter[owner_id]' => $user->id]) }}" class="more" style="color:var(--st-accent);font-weight:600">Se alle {{ $servers->count() }} servere <i class="fa fa-arrow-right"></i></a>
                @endif
            </div>
        </section>

        @php
            $cgGroups = \Illuminate\Support\Facades\Schema::hasTable('nodexa_customer_groups') ? \Illuminate\Support\Facades\DB::table('nodexa_customer_groups')->orderBy('name')->get(['id', 'name', 'discount_percent']) : collect();
            $cgCurrent = \Pterodactyl\Services\Nodexa\CustomerGroups::forUser($user->id);
        @endphp
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-users"></i></span>
                <div><h2>Kundegruppe</h2><p>{{ $cgCurrent ? $cgCurrent->name . ' · ' . rtrim(rtrim(number_format((float) $cgCurrent->discount_percent, 2, ',', ''), '0'), ',') . ' % rabat' : 'Ingen gruppe' }}</p></div>
                <a href="{{ route('admin.customer-groups') }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost">Grupper</a>
            </div>
            <div class="nx-st-card-body">
                @if($cgGroups->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-users"></i>Opret en kundegruppe først.</div>
                @else
                <form method="POST" action="{{ route('admin.customer-groups.assign', $user->id) }}" style="display:flex;gap:8px;flex-wrap:wrap">
                    @csrf
                    <select name="group_id" aria-label="Kundegruppe" style="flex:1;min-width:160px">
                        <option value="">Ingen gruppe</option>
                        @foreach($cgGroups as $g)<option value="{{ $g->id }}" @selected($cgCurrent && (int) $cgCurrent->id === (int) $g->id)>{{ $g->name }} ({{ rtrim(rtrim(number_format((float) $g->discount_percent, 2, ',', ''), '0'), ',') }} %)</option>@endforeach
                    </select>
                    <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary" type="submit">Gem</button>
                </form>
                @endif
            </div>
        </section>

        @php
            $mailLog = \Illuminate\Support\Facades\Schema::hasTable('nodexa_email_logs')
                ? \Illuminate\Support\Facades\DB::table('nodexa_email_logs')->where('user_id', $user->id)->orderByDesc('sent_at')->orderByDesc('id')->limit(6)->get(['id', 'subject', 'category', 'sent_at'])
                : collect();
            $mailCategories = \Pterodactyl\Http\Controllers\ClientExtrasController::EMAIL_CATEGORIES;
        @endphp
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-envelope-o"></i></span>
                <div><h2>E-mails</h2><p>Mails sendt til brugeren.</p></div>
                <a href="{{ route('admin.users.emails', $user->id) }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost">Se alle</a>
            </div>
            <div class="nx-st-card-body" style="display:grid;gap:8px">
                @forelse($mailLog as $m)
                    <a href="{{ route('admin.users.emails.show', [$user->id, $m->id]) }}" class="nx-sv-person">
                        <span class="nx-sv-ico"><i class="fa fa-envelope-o"></i></span>
                        <span><strong>{{ \Illuminate\Support\Str::limit($m->subject ?: '(uden emne)', 60) }}</strong><small>{{ $mailCategories[$m->category] ?? 'Generelt' }} · {{ \Carbon\Carbon::parse($m->sent_at)->format('d.m.Y H:i') }}</small></span>
                        <i class="fa fa-angle-right"></i>
                    </a>
                @empty
                    <div class="nx-st-empty"><i class="fa fa-envelope-o"></i>Der er ikke sendt nogen mails til brugeren endnu.</div>
                @endforelse
            </div>
        </section>
    </div>

    <section class="nx-st-card nx-nv-danger" style="margin-top:18px">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-trash-o"></i></span>
            <div><h2>Slet bruger</h2><p>{{ $servers->count() ? 'Slet eller flyt brugerens servere først.' : 'Kontoen fjernes permanent.' }}</p></div>
            <form action="{{ route('admin.users.view', $user->id) }}" method="POST" onsubmit="return confirm('Slet {{ addslashes($user->username) }} permanent?');" style="margin:0">
                @csrf
                @method('DELETE')
                <button id="delete" type="submit" class="nx-st-btn nx-st-btn--danger" @disabled($servers->count() > 0)><i class="fa fa-trash-o"></i> Slet bruger</button>
            </form>
        </div>
    </section>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
    <script>
    document.getElementById('uv-gen').addEventListener('click', function () {
        var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%', out = '', bytes = new Uint32Array(16);
        crypto.getRandomValues(bytes);
        bytes.forEach(function (b) { out += chars[b % chars.length]; });
        var pass = document.getElementById('uv-pass');
        pass.value = out; pass.type = 'text';
        pass.dispatchEvent(new Event('input', { bubbles: true }));
        pass.select();
    });
    </script>
@endsection
