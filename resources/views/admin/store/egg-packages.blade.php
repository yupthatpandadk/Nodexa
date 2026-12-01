@extends('layouts.admin')
@section('title', 'Egg-pakker')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<link rel="stylesheet" href="{{ asset('css/nodexa-minecraft-packages.css') }}?v=2a">
<link rel="stylesheet" href="{{ asset('css/nodexa-server-view.css') }}?v=1">
<style>
.nx-ep-tiers { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 10px; }
.nx-ep-tier { display: grid; gap: 10px; padding: 14px; border: 1px solid var(--st-line); border-radius: 14px; background: var(--st-field); transition: border-color .15s, opacity .15s; }
.nx-ep-tier:has(input[type=checkbox]:checked) { border-color: color-mix(in srgb, var(--st-accent) 45%, var(--st-line)); }
.nx-ep-tier:has(input[type=checkbox]:not(:checked)) { opacity: .6; }
.nx-ep-tier-top { display: flex; align-items: center; gap: 10px; margin: 0; cursor: pointer; font-weight: 400; }
.nx-ep-tier-top input { accent-color: var(--st-accent); width: 16px; height: 16px; margin: 0; }
.nx-ep-tier-top strong { display: block; color: var(--st-text); font-size: 14px; }
.nx-ep-tier-top small { display: block; color: var(--st-accent); font-size: 11px; font-weight: 700; }
.nx-ep-specs { display: flex; flex-wrap: wrap; gap: 4px 12px; color: var(--st-muted); font-size: 12px; }
.nx-ep-specs b { color: var(--st-text); }
.nx-ep-meta { color: var(--st-dim); font-size: 11.5px; }
.nx-ep-check { display: grid; grid-template-columns: minmax(0, 1fr) 150px; gap: 10px; align-items: center; padding: 10px 12px; border-top: 1px solid var(--st-line); background: var(--st-field); }
.nx-ep-check:first-child { border-top: 0; }
.nx-ep-check label { display: flex; align-items: center; gap: 10px; margin: 0; color: var(--st-text); font-weight: 600; cursor: pointer; }
.nx-ep-check input[type=checkbox] { accent-color: var(--st-accent); width: 16px; height: 16px; margin: 0; }
.nx-ep-prod { grid-template-columns: minmax(0, 1.4fr) 70px 110px 90px auto; }
.nx-ep-edit { grid-column: 1 / -1; padding: 14px; margin: 4px -2px 2px; border: 1px solid var(--st-line); border-radius: 12px; background: var(--st-card); }
.nx-ep-prof { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.nx-ep-prof th { text-align: left; color: var(--st-dim); font-size: 10.5px; font-weight: 750; letter-spacing: .06em; text-transform: uppercase; padding: 8px 10px; border-bottom: 1px solid var(--st-line); }
.nx-ep-prof td { padding: 8px 10px; border-bottom: 1px solid var(--st-line); color: var(--st-muted); }
.nx-ep-prof td:first-child { color: var(--st-text); font-weight: 600; }
.nx-ep-prof tr:last-child td { border-bottom: 0; }
@media (max-width: 900px) { .nx-ep-prod { grid-template-columns: minmax(0, 1fr) auto; } .nx-ep-prod > :nth-child(2), .nx-ep-prod > :nth-child(4) { display: none; } }
</style>
<div class="nx-st nx-db nx-mg nx-sv">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.store') }}">Storefront</a><i class="fa fa-angle-right"></i><span>Egg-pakker</span></div>
            <h1>Egg-pakker</h1>
            <p>Lav færdige serverpakker ud fra dine eggs. Nye pakker er skjulte, indtil du godkender dem.</p>
        </div>
        <a href="{{ route('admin.store') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Storefront</a>
    </div>

    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif
    @if($errors->any())
        <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
    @endif

    @include('admin.store.minecraft-packages')

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <form method="POST" action="{{ route('admin.store.egg-packages.generate') }}" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-cube"></i></span>
                    <div><h2>Pakker fra et egg</h2><p>Starter, Plus, Pro og Ultimate til et valgfrit egg.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-grid">
                        <div class="nx-st-field">
                            <label for="package-egg">Egg</label>
                            <select id="package-egg" name="egg_id" required>
                                <option value="">Vælg egg…</option>
                                @foreach($eggs as $egg)
                                    <option value="{{ $egg->id }}" @selected((string) old('egg_id') === (string) $egg->id)>{{ $egg->name }} ({{ $egg->nest ? $egg->nest->name : 'Ukendt nest' }}) #{{ $egg->id }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="nx-st-field">
                            <label for="package-category">Spiltype</label>
                            <select id="package-category" name="category" required>
                                <option value="auto" @selected(old('category', 'auto') === 'auto')>Automatisk ud fra egg</option>
                                @foreach($categories as $key => $label)
                                    <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="nx-sv-rows" style="margin-top:14px">
                        @foreach($tiers as $tier => $label)
                            <div class="nx-ep-check">
                                <label><input type="checkbox" name="tiers[]" value="{{ $tier }}" @checked(in_array($tier, old('tiers', array_keys($tiers))))> {{ $label }}</label>
                                <div class="nx-sv-unit"><input type="number" name="prices[{{ $tier }}]" value="{{ old('prices.' . $tier) }}" placeholder="Forslag" step="0.01" min="0.01" max="99999" aria-label="Pris for {{ $label }}"><span>kr/md</span></div>
                            </div>
                        @endforeach
                    </div>
                    <p class="nx-st-hint">Lad prisen stå tom for at bruge den foreslåede pris fra profilerne.</p>
                </div>
                <div class="nx-st-card-foot"><span></span><button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled($eggs->isEmpty())><i class="fa fa-plus-circle"></i> Opret skjulte pakker</button></div>
            </form>

            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-table"></i></span>
                    <div><h2>Vejledende profiler</h2><p>Tjek økonomi og nodekapacitet, før du offentliggør.</p></div>
                </div>
                <div class="nx-st-card-body" style="overflow-x:auto">
                    <table class="nx-ep-prof">
                        <thead><tr><th>Spiltype</th><th>Niveau</th><th>RAM</th><th>CPU</th><th>Kr/md</th></tr></thead>
                        <tbody>
                        @foreach($profiles as $category => $plans)
                            @foreach($plans as $tier => $plan)
                                <tr><td>{{ $categories[$category] }}</td><td>{{ $tiers[$tier] }}</td><td>{{ number_format($plan['memory'] / 1024, 1, ',', '.') }} GB</td><td>{{ $plan['cpu'] }}%</td><td>{{ number_format($plan['price'], 2, ',', '.') }}</td></tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-list"></i></span>
                <div><h2>Produkter</h2><p>{{ $products->count() }} i alt · {{ $products->where('enabled', true)->count() }} aktive.</p></div>
            </div>
            <div class="nx-st-card-body">
                @if($products->isEmpty())
                    <div class="nx-st-empty"><i class="fa fa-list"></i>Ingen produkter endnu.</div>
                @else
                    <div class="nx-sv-rows">
                        <div class="nx-sv-row nx-ep-prod nx-sv-row--head"><span>Produkt</span><span>Egg</span><span>Pris</span><span>Status</span><span></span></div>
                        @foreach($products as $product)
                            <div class="nx-sv-row nx-ep-prod">
                                <span><strong>{{ $product->name }}</strong><small>{{ $product->game }}</small></span>
                                <span class="nx-st-mono">#{{ $product->egg_id }}</span>
                                <span><strong>{{ number_format((float) $product->price_monthly, 2, ',', '.') }} kr</strong></span>
                                <span>@if($product->enabled)<span class="nx-mg-pill nx-mg-pill--good">Aktiv</span>@else<span class="nx-mg-pill nx-mg-pill--mute">Skjult</span>@endif</span>
                                <span class="nx-sv-row-act"><button type="button" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost" data-ep-toggle="ep-{{ $product->id }}" aria-expanded="false"><i class="fa fa-pencil"></i> Redigér</button></span>
                                <form id="ep-{{ $product->id }}" method="POST" action="{{ route('admin.store.products.details', $product) }}" class="nx-ep-edit" hidden>
                                    @csrf
                                    @method('PATCH')
                                    <div class="nx-st-grid">
                                        <div class="nx-st-field"><label for="ep-n-{{ $product->id }}">Navn</label><input id="ep-n-{{ $product->id }}" type="text" name="name" required maxlength="100" value="{{ $product->name }}"></div>
                                        <div class="nx-st-field"><label for="ep-g-{{ $product->id }}">Kategori</label><input id="ep-g-{{ $product->id }}" type="text" name="game" required maxlength="80" value="{{ $product->game }}"></div>
                                        <div class="nx-st-field nx-st-span"><label for="ep-d-{{ $product->id }}">Beskrivelse</label><textarea id="ep-d-{{ $product->id }}" name="description" maxlength="2000" rows="2">{{ $product->description }}</textarea></div>
                                        <div class="nx-st-field"><label for="ep-p-{{ $product->id }}">Pris <span class="nx-st-opt">kr/md</span></label><input id="ep-p-{{ $product->id }}" type="number" step=".01" min="0" max="99999" name="price_monthly" value="{{ $product->price_monthly }}" required></div>
                                        @foreach(['memory' => ['RAM', 'MB', 128], 'cpu' => ['CPU', '%', 10], 'disk' => ['Disk', 'MB', 256], 'databases' => ['Databaser', '', 0], 'backups' => ['Backups', '', 0], 'allocations' => ['Porte', '', 1]] as $field => [$label, $unit, $min])
                                            <div class="nx-st-field"><label for="ep-{{ $field }}-{{ $product->id }}">{{ $label }} @if($unit)<span class="nx-st-opt">{{ $unit }}</span>@endif</label><input id="ep-{{ $field }}-{{ $product->id }}" type="number" name="{{ $field }}" min="{{ $min }}" value="{{ $product->$field }}" required></div>
                                        @endforeach
                                    </div>
                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:12px">
                                        <span class="nx-st-hint" style="margin:0">Ændringer gælder nye bestillinger.</span>
                                        <button type="submit" class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem pakke</button>
                                    </div>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    document.querySelectorAll('[data-ep-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = document.getElementById(b.getAttribute('data-ep-toggle'));
            f.hidden = !f.hidden;
            b.setAttribute('aria-expanded', String(!f.hidden));
        });
    });
    </script>
@endsection
