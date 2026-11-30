@extends('layouts.admin')

@section('title', $article->exists ? 'Redigér artikel' : 'Ny artikel')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.support-assets')
<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.knowledgebase') }}">Vidensbase</a><i class="fa fa-angle-right"></i><span>{{ $article->exists ? 'Redigér' : 'Ny artikel' }}</span></div>
            <h1>{{ $article->exists ? $article->title : 'Ny artikel' }}</h1>
            <p>{{ $article->exists ? 'Opdateret ' . $article->updated_at->locale('da')->diffForHumans() . ' · ' . number_format($article->views, 0, ',', '.') . ' visninger' : 'Skriv en guide med overskrifter, trin, kode og billeder.' }}</p>
        </div>
        <div class="nx-st-actions">
            @if($article->exists && $article->published)<a class="nx-st-btn" href="{{ route('knowledgebase.article', $article) }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Se artikel</a>@endif
            <a class="nx-st-btn" href="{{ route('admin.knowledgebase') }}"><i class="fa fa-arrow-left"></i> Vidensbase</a>
        </div>
    </div>

    @if($categories->isEmpty())
        <div class="nx-st-alert nx-st-alert--warn">
            <i class="fa fa-folder-open-o"></i>
            <p><strong>Opret først en kategori.</strong> En artikel skal ligge i en kategori, før den kan gemmes. <a href="{{ route('admin.knowledgebase') }}#ny-kategori">Opret kategori</a></p>
        </div>
    @endif
    <form method="POST" action="{{ $article->exists ? route('admin.knowledgebase.articles.update', $article) : route('admin.knowledgebase.articles.store') }}" data-nx-dirty>
        @csrf
        @if($article->exists) @method('PATCH') @endif
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <div class="nx-st-field">
                        <label for="kb-title">Titel</label>
                        <input id="kb-title" class="nx-kb-title" name="title" required maxlength="180" value="{{ old('title', $article->title) }}" placeholder="Fx Slå commandblocks til på din Minecraft-server">
                    </div>
                    <div class="nx-st-field">
                        <label for="kb-summary">Kort beskrivelse <span class="nx-st-opt">vises i søgning og øverst</span></label>
                        <textarea id="kb-summary" name="summary" rows="2" maxlength="500" style="min-height:70px" placeholder="En kort introduktion til artiklen.">{{ old('summary', $article->summary) }}</textarea>
                    </div>
                    <div class="nx-st-field">
                        <label for="kb-content">Indhold</label>
                        <div class="nx-kb-toolbar" id="kb-toolbar" role="toolbar" aria-label="Formatering">
                            <button type="button" data-kb="h2" title="Stor overskrift"><strong>H2</strong></button>
                            <button type="button" data-kb="h3" title="Mindre overskrift"><strong>H3</strong></button>
                            <button type="button" data-kb="h4" title="Lille overskrift"><strong>H4</strong></button>
                            <span class="sep"></span>
                            <button type="button" data-kb="bold" title="Fed" aria-label="Fed"><strong>B</strong></button>
                            <button type="button" data-kb="italic" title="Kursiv" aria-label="Kursiv"><em>I</em></button>
                            <button type="button" data-kb="inline-code" title="Kode" aria-label="Kode"><i class="fa fa-code"></i></button>
                            <span class="sep"></span>
                            <button type="button" data-kb="ul" title="Punktliste" aria-label="Punktliste"><i class="fa fa-list-ul"></i></button>
                            <button type="button" data-kb="ol" title="Nummereret liste" aria-label="Nummereret liste"><i class="fa fa-list-ol"></i></button>
                            <button type="button" data-kb="quote" title="Citat" aria-label="Citat"><i class="fa fa-quote-left"></i></button>
                            <span class="sep"></span>
                            <button type="button" data-kb="link" title="Link" aria-label="Link"><i class="fa fa-link"></i></button>
                            <button type="button" data-kb="code-block" title="Kodeblok" aria-label="Kodeblok"><i class="fa fa-terminal"></i></button>
                            <button type="button" data-kb="info" class="is-info" title="Infoboks"><i class="fa fa-info-circle"></i> Info</button>
                            <button type="button" data-kb="warning" class="is-warn" title="Advarsel"><i class="fa fa-exclamation-triangle"></i> Bemærk</button>
                            <button type="button" data-kb="divider" title="Skillelinje" aria-label="Skillelinje">—</button>
                            <span class="sep"></span>
                            <button type="button" class="is-img" id="kb-image-button"><i class="fa fa-image"></i> Billede</button>
                            <input type="file" id="kb-image-input" accept="image/png,image/jpeg,image/webp,image/gif" hidden>
                        </div>
                        <textarea class="nx-kb-area" id="kb-content" name="content" rows="26" required maxlength="200000" placeholder="Skriv artiklen her…">{{ old('content', $article->content) }}</textarea>
                        <details style="margin-top:12px">
                            <summary style="cursor:pointer;color:var(--st-muted);font-weight:600"><i class="fa fa-magic"></i> Hjælp til formatering</summary>
                            <div class="nx-kb-cheat">
                                <div><code>## Overskrift</code> sektion</div>
                                <div><code>1. Trin</code> nummereret guide</div>
                                <div><code>**Fed tekst**</code> fremhævning</div>
                                <div><code>[Tekst](https://…)</code> link</div>
                                <div><code>![Billede](…)</code> screenshot</div>
                                <div><code>:::info Titel</code> infoboks</div>
                                <div><code>:::warning Titel</code> advarsel</div>
                                <div><code>---</code> skillelinje</div>
                            </div>
<div class="nx-kb-example">## Slå commandblocks til

1. Gå til Server Properties.
2. Find indstillingen `enable-command-block`.
3. Sæt værdien til `true`.
4. Genstart serveren.

:::info Tip
Ændringen kræver en genstart af serveren.
:::</div>
                        </details>
                    </div>
                </div>
            </section>

            <div class="nx-st-stack">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-sliders"></i></span><div><h2>Udgivelse</h2></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px">
                        <div class="nx-st-field">
                            <label for="kb-cat">Kategori</label>
                            <select id="kb-cat" name="category_id" required @disabled($categories->isEmpty())>
                                <option value="">{{ $categories->isEmpty() ? 'Ingen kategorier endnu' : 'Vælg kategori' }}</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) old('category_id', $article->category_id) === (string) $category->id)>{{ $category->icon }} {{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <label class="nx-st-switch"><span><strong>Publiceret</strong><small>Synlig for besøgende.</small></span><input type="hidden" name="published" value="0"><input type="checkbox" name="published" value="1" @checked(old('published', $article->exists ? $article->published : true))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        <label class="nx-st-switch"><span><strong>Udvalgt</strong><small>Vises øverst på vidensbasen.</small></span><input type="hidden" name="featured" value="0"><input type="checkbox" name="featured" value="1" @checked(old('featured', $article->featured))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        <div class="nx-st-field"><label for="kb-sort">Sortering</label><input id="kb-sort" type="number" name="sort_order" min="0" max="9999" value="{{ old('sort_order', $article->sort_order ?? 0) }}"></div>
                        @if($article->exists)<p class="nx-st-hint" style="margin:0">Slug: <code>{{ $article->slug }}</code></p>@endif
                    </div>
                </section>
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-image"></i></span><div><h2>Screenshots</h2></div></div>
                    <div class="nx-st-card-body">
                        <p class="nx-st-hint" style="margin:0">Tryk <strong>Billede</strong> i værktøjslinjen. PNG, JPG, WEBP og GIF op til 10 MB uploades og indsættes, hvor markøren står. Ret <code>"Billedtekst"</code> for at vise en tekst under billedet.</p>
                    </div>
                </section>
                @if($article->exists)
                    <section class="nx-st-card nx-nv-danger">
                        <div class="nx-st-card-body">
                            <button type="submit" form="delete-kb-article" class="nx-st-btn nx-st-btn--danger" style="width:100%" onclick="return confirm('Slet denne artikel permanent?')"><i class="fa fa-trash-o"></i> Slet artikel</button>
                        </div>
                    </section>
                @endif
            </div>
        </div>

        <div class="nx-st-savebar">
            <p><span class="nx-st-dot"></span><span data-nx-dirty-text="Du har ændringer, der ikke er gemt">{{ $article->exists ? 'Alle ændringer er gemt.' : 'Ikke oprettet endnu.' }}</span></p>
            <div class="nx-st-actions"><button class="nx-st-btn nx-st-btn--primary" @disabled($categories->isEmpty()) @if($categories->isEmpty()) title="Opret først en kategori" @endif><i class="fa fa-check"></i> {{ $article->exists ? 'Gem artikel' : 'Opret artikel' }}</button></div>
        </div>
    </form>

    @if($article->exists)
        <form id="delete-kb-article" method="POST" action="{{ route('admin.knowledgebase.articles.delete', $article) }}">@csrf @method('DELETE')</form>
    @endif
</div>

<script src="{{ asset('js/nodexa-admin-settings.js') }}?v=4" defer></script>
<script>
(function(){
    var editor=document.getElementById('kb-content');
    var toolbar=document.getElementById('kb-toolbar');
    var imageButton=document.getElementById('kb-image-button');
    var imageInput=document.getElementById('kb-image-input');
    if(!editor||!toolbar)return;

    function setText(text,start,end){
        var before=editor.value.slice(0,start);
        var after=editor.value.slice(end);
        editor.value=before+text+after;
        editor.focus();
        editor.setSelectionRange(start+text.length,start+text.length);
        editor.dispatchEvent(new Event('input',{bubbles:true}));
    }

    function selected(){
        return {
            start:editor.selectionStart,
            end:editor.selectionEnd,
            text:editor.value.slice(editor.selectionStart,editor.selectionEnd)
        };
    }

    function wrap(before,after,fallback){
        var s=selected();
        var value=s.text||fallback;
        var text=before+value+after;
        setText(text,s.start,s.end);
        editor.setSelectionRange(s.start+before.length,s.start+before.length+value.length);
    }

    function prefixLines(prefix,numbered){
        var s=selected();
        var value=s.text||'Nyt punkt';
        var lines=value.split(/\n/);
        var text=lines.map(function(line,index){
            return numbered?(index+1)+'. '+line:prefix+line;
        }).join('\n');
        setText(text,s.start,s.end);
    }

    function block(text){
        var s=selected();
        var before=editor.value.slice(0,s.start);
        var needsBefore=before.length&&!before.endsWith('\n')?'\n':'';
        setText(needsBefore+text,s.start,s.end);
    }

    toolbar.addEventListener('click',function(event){
        var button=event.target.closest('[data-kb]');
        if(!button)return;
        var action=button.getAttribute('data-kb');
        var tick=String.fromCharCode(96);

        if(action==='h2')prefixLines('## ',false);
        if(action==='h3')prefixLines('### ',false);
        if(action==='h4')prefixLines('#### ',false);
        if(action==='bold')wrap('**','**','fed tekst');
        if(action==='italic')wrap('*','*','kursiv tekst');
        if(action==='inline-code')wrap(tick,tick,'kommando');
        if(action==='ul')prefixLines('- ',false);
        if(action==='ol')prefixLines('',true);
        if(action==='quote')prefixLines('> ',false);
        if(action==='divider')block('\n---\n');
        if(action==='code-block'){
            var s=selected();
            block(tick+tick+tick+'\n'+(s.text||'kommando eller kode')+'\n'+tick+tick+tick+'\n');
        }
        if(action==='info'){
            var si=selected();
            block(':::info Tip\n'+(si.text||'Skriv nyttig information her.')+'\n:::\n');
        }
        if(action==='warning'){
            var sw=selected();
            block(':::warning Bemærk\n'+(sw.text||'Skriv vigtig information her.')+'\n:::\n');
        }
        if(action==='link'){
            var sl=selected();
            var link=window.prompt('Indsæt URL','https://');
            if(link)wrap('[',']('+link+')',sl.text||'Linktekst');
        }
    });

    imageButton.addEventListener('click',function(){
        imageInput.click();
    });

    imageInput.addEventListener('change',function(){
        if(!imageInput.files||!imageInput.files[0])return;

        var file=imageInput.files[0];
        var data=new FormData();
        data.append('image',file);

        imageButton.classList.add('kb-editor-uploading');
        imageButton.innerHTML='<i class="fa fa-spinner fa-spin"></i> Uploader...';

        fetch('{{ route('admin.knowledgebase.upload-image') }}',{
            method:'POST',
            headers:{
                'X-CSRF-TOKEN':'{{ csrf_token() }}',
                'Accept':'application/json'
            },
            body:data,
            credentials:'same-origin'
        })
        .then(function(response){
            if(!response.ok){
                return response.json().catch(function(){return {};}).then(function(body){
                    throw new Error(body.message||'Billedet kunne ikke uploades.');
                });
            }
            return response.json();
        })
        .then(function(result){
            var s=selected();
            var markdown='\n'+result.markdown+'\n';
            setText(markdown,s.start,s.end);
        })
        .catch(function(error){
            window.alert(error.message||'Billedet kunne ikke uploades.');
        })
        .finally(function(){
            imageInput.value='';
            imageButton.classList.remove('kb-editor-uploading');
            imageButton.innerHTML='<i class="fa fa-image"></i> Billede';
        });
    });
})();
</script>
@endsection
