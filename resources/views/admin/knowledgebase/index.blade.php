@extends('layouts.admin')

@section('title', 'Vidensbase')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.support-assets')
@php
    $published = $articles->where('published', true)->count();
    $views = $articles->sum('views');
@endphp
<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Vidensbase</span></div>
            <h1>Vidensbase</h1>
            <p>Guides og svar, kunderne selv kan søge i.</p>
        </div>
        <div class="nx-st-actions">
            <a class="nx-st-btn" href="{{ route('knowledgebase.index') }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Se offentlig</a>
            <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.knowledgebase.articles.create') }}"><i class="fa fa-plus"></i> Ny artikel</a>
        </div>
    </div>

    <div class="nx-sp-kpis">
        <div class="nx-db-kpi"><i class="fa fa-file-text-o"></i><span><small>Artikler</small><strong>{{ $articles->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-check-circle"></i><span><small>Publiceret</small><strong>{{ $published }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-folder-o"></i><span><small>Kategorier</small><strong>{{ $categories->count() }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-eye"></i><span><small>Visninger</small><strong>{{ number_format($views, 0, ',', '.') }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-file-text-o"></i></span><div><h2>Artikler</h2><p>Tryk på en artikel for at redigere den.</p></div></div>
            <div class="nx-st-card-body">
                @if($articles->isEmpty())
                    <div class="nx-db-empty">
                        <span><i class="fa fa-book"></i></span>
                        <h2>Ingen artikler endnu</h2>
                        <p>{{ $categories->isEmpty() ? 'Opret først en kategori, og skriv så din første guide.' : 'Skriv din første guide til kunderne.' }}</p>
                        @if($categories->isEmpty())
                            <a class="nx-st-btn nx-st-btn--primary" href="#ny-kategori" onclick="var d=document.getElementById('ny-kategori');d.open=true;d.scrollIntoView({behavior:'smooth'});d.querySelector('input[name=name]').focus();return false;"><i class="fa fa-folder-o"></i> Opret kategori</a>
                        @else
                            <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.knowledgebase.articles.create') }}"><i class="fa fa-plus"></i> Ny artikel</a>
                        @endif
                    </div>
                @else
                    <div class="nx-st-toolbar">
                        <div class="nx-st-input-icon"><i class="fa fa-search"></i><input type="search" id="nx-kb-search" placeholder="Søg i titler" autocomplete="off"></div>
                        <div class="nx-st-seg" role="radiogroup" aria-label="Status">
                            <label><input type="radio" name="nx-kb-state" value="" checked><span>Alle</span></label>
                            <label><input type="radio" name="nx-kb-state" value="1"><span>Publiceret</span></label>
                            <label><input type="radio" name="nx-kb-state" value="0"><span>Kladder</span></label>
                        </div>
                    </div>
                    @if($categories->count() > 1)
                        <div class="nx-kb-filter" role="group" aria-label="Kategori">
                            <button type="button" data-cat="" aria-pressed="true">Alle</button>
                            @foreach($categories as $category)<button type="button" data-cat="{{ $category->id }}" aria-pressed="false">{{ $category->icon }} {{ $category->name }}</button>@endforeach
                        </div>
                    @endif
                    <div class="nx-op-mini" id="nx-kb-list" style="gap:8px">
                        @foreach($articles as $article)
                            <a class="nx-kb-article" href="{{ route('admin.knowledgebase.articles.edit', $article) }}" data-cat="{{ $article->category_id }}" data-pub="{{ $article->published ? 1 : 0 }}" data-search="{{ mb_strtolower($article->title) }}">
                                <span class="nx-kb-icon">{{ $article->category?->icon ?: '📄' }}</span>
                                <span><strong>{{ $article->title }}</strong><small>{{ $article->category?->name ?? 'Ingen kategori' }} · opdateret {{ $article->updated_at->locale('da')->diffForHumans() }} · {{ number_format($article->views, 0, ',', '.') }} visninger</small></span>
                                @if($article->featured)<span class="nx-mg-pill nx-mg-pill--warn"><i class="fa fa-star"></i> Udvalgt</span>@endif
                                <span class="nx-mg-pill nx-mg-pill--{{ $article->published ? 'good' : 'mute' }}">{{ $article->published ? 'Publiceret' : 'Kladde' }}</span>
                            </a>
                        @endforeach
                    </div>
                    <div class="nx-st-empty" id="nx-kb-none" hidden style="margin-top:10px"><i class="fa fa-search"></i>Ingen artikler matcher.</div>
                @endif
            </div>
        </section>

        <div class="nx-st-stack">
            <details class="nx-st-card nx-sp-dept" id="ny-kategori" @if($categories->isEmpty()) open @endif>
                <summary><span class="nx-st-card-icon"><i class="fa fa-plus"></i></span><span><strong>Ny kategori</strong><small>Fx "Kom godt i gang"</small></span><i class="fa fa-angle-down nx-sp-chev"></i></summary>
                <form method="POST" action="{{ route('admin.knowledgebase.categories.store') }}">
                    @csrf
                    <div class="nx-st-card-body" style="display:grid;gap:12px">
                        <div class="nx-st-grid nx-kb-namerow">
                            <div class="nx-st-field"><label>Ikon</label><input type="text" name="icon" maxlength="40" value="📚" style="text-align:center;font-size:18px"></div>
                            <div class="nx-st-field"><label>Navn</label><input type="text" name="name" required maxlength="120" placeholder="Kom godt i gang"></div>
                        </div>
                        <div class="nx-st-field"><label>Beskrivelse <span class="nx-st-opt">valgfri</span></label><textarea name="description" rows="2" maxlength="500" style="min-height:70px"></textarea></div>
                        <div class="nx-st-field"><label>Sortering</label><input type="number" name="sort_order" min="0" max="9999" value="0"></div>
                        <label class="nx-st-switch"><span><strong>Publiceret</strong></span><input type="hidden" name="published" value="0"><input type="checkbox" name="published" value="1" checked><span class="nx-st-toggle" aria-hidden="true"></span></label>
                    </div>
                    <div class="nx-st-card-foot"><span></span><button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-plus"></i> Opret kategori</button></div>
                </form>
            </details>

            @foreach($categories as $category)
                <details class="nx-st-card nx-sp-dept">
                    <summary>
                        <span class="nx-kb-icon">{{ $category->icon }}</span>
                        <span><strong>{{ $category->name }}</strong><small>{{ $category->articles_count }} {{ $category->articles_count === 1 ? 'artikel' : 'artikler' }}{{ $category->published ? '' : ' · skjult' }}</small></span>
                        <i class="fa fa-angle-down nx-sp-chev"></i>
                    </summary>
                    <form method="POST" action="{{ route('admin.knowledgebase.categories.update', $category) }}">
                        @csrf
                        @method('PATCH')
                        <div class="nx-st-card-body" style="display:grid;gap:12px">
                            <div class="nx-st-grid nx-kb-namerow">
                                <div class="nx-st-field"><label>Ikon</label><input type="text" name="icon" value="{{ $category->icon }}" maxlength="40" style="text-align:center;font-size:18px"></div>
                                <div class="nx-st-field"><label>Navn</label><input type="text" name="name" required value="{{ $category->name }}" maxlength="120"></div>
                            </div>
                            <div class="nx-st-field"><label>Beskrivelse</label><textarea name="description" rows="2" style="min-height:70px">{{ $category->description }}</textarea></div>
                            <div class="nx-st-field"><label>Sortering</label><input type="number" name="sort_order" value="{{ $category->sort_order }}"></div>
                            <label class="nx-st-switch"><span><strong>Publiceret</strong></span><input type="hidden" name="published" value="0"><input type="checkbox" name="published" value="1" @checked($category->published)><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        </div>
                        <div class="nx-st-card-foot">
                            <button type="submit" form="delete-kb-category-{{ $category->id }}" class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost nx-st-btn--danger"><i class="fa fa-trash-o"></i> Slet</button>
                            <button class="nx-st-btn nx-st-btn--primary nx-st-btn--sm"><i class="fa fa-check"></i> Gem</button>
                        </div>
                    </form>
                    <form id="delete-kb-category-{{ $category->id }}" method="POST" action="{{ route('admin.knowledgebase.categories.delete', $category) }}" onsubmit="return confirm({{ json_encode('Slet kategorien ' . $category->name . ($category->articles_count ? ' og dens ' . $category->articles_count . ' artikler' : '') . '?') }})">@csrf @method('DELETE')</form>
                </details>
            @endforeach
        </div>
    </div>
</div>
@endsection
@section('footer-scripts')
    @parent
    <script>
    (function () {
        if (location.hash === '#ny-kategori') { var d = document.getElementById('ny-kategori'); if (d) { d.open = true; setTimeout(function () { d.scrollIntoView({ behavior: 'smooth' }); var i = d.querySelector('input[name=name]'); if (i) i.focus(); }, 50); } }
    })();
    (function () {
        var list = document.getElementById('nx-kb-list'); if (!list) return;
        var search = document.getElementById('nx-kb-search'), cat = '';
        function apply() {
            var t = search.value.trim().toLowerCase(), pub = (document.querySelector('input[name="nx-kb-state"]:checked') || {}).value || '', n = 0;
            list.querySelectorAll('.nx-kb-article').forEach(function (a) {
                var on = (!t || a.getAttribute('data-search').indexOf(t) !== -1) && (!cat || a.getAttribute('data-cat') === cat) && (pub === '' || a.getAttribute('data-pub') === pub);
                a.hidden = !on; if (on) n++;
            });
            document.getElementById('nx-kb-none').hidden = n > 0;
        }
        search.addEventListener('input', apply);
        document.querySelectorAll('input[name="nx-kb-state"]').forEach(function (r) { r.addEventListener('change', apply); });
        document.querySelectorAll('.nx-kb-filter button').forEach(function (b) {
            b.addEventListener('click', function () {
                cat = b.getAttribute('data-cat');
                document.querySelectorAll('.nx-kb-filter button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                apply();
            });
        });
    })();
    </script>
@endsection
