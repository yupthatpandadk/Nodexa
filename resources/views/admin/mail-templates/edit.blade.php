@extends('layouts.admin')

@section('title', 'Mailskabelon: ' . $template['label'])

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<style>
    .nx-mt-vars { display:flex; flex-wrap:wrap; gap:6px; }
    .nx-mt-vars button { font:12px/1 ui-monospace,Menlo,monospace; padding:6px 8px; border-radius:6px; border:1px solid rgba(255,255,255,.12); background:#16161a; color:#fdba74; cursor:pointer; }
    .nx-mt-vars button:hover { border-color:#f97316; }
    .nx-mt-preview { width:100%; height:720px; border:0; border-radius:10px; background:#fff; }
    .nx-mt-form textarea { min-height:90px; font-family:inherit; }
    .nx-mt-form textarea[name=body] { min-height:320px; }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.mail.templates') }}">Mailskabeloner</a><i class="fa fa-angle-right"></i><span>{{ $template['label'] }}</span></div>
            <h1>{{ $template['label'] }}</h1>
            <p>{{ $template['description'] }}</p>
        </div>
        <form method="POST" action="{{ route('admin.mail.templates.reset', $key) }}" onsubmit="return window.confirm('Gå tilbage til standardteksten?')">
            @csrf
            @method('DELETE')
            <button class="nx-st-btn" type="submit"><i class="fa fa-undo"></i> Brug standardtekst</button>
        </form>
    </div>

    <div class="nx-st-cols">
        <form method="POST" action="{{ route('admin.mail.templates.update', $key) }}" class="nx-st-card nx-mt-form">
            @csrf
            @method('PATCH')
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-pencil"></i></span><div><h2>Tekst</h2><p>Klik på en pladsholder for at indsætte den, hvor markøren står.</p></div></div>
            <div class="nx-st-card-body" style="display:grid;gap:14px">
                @if(empty($template['locked']))
                <label class="nx-st-switch">
                    <span><strong>Send denne mail</strong><small>Slå fra, hvis kunderne ikke skal have den.</small></span>
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" @checked($enabled)>
                    <span class="nx-st-toggle" aria-hidden="true"></span>
                </label>
                @endif
                <div class="nx-mt-vars" aria-label="Pladsholdere">
                    @foreach($template['vars'] as $var => $label)
                        <button type="button" data-var="{{ '{' . $var . '}' }}" title="{{ $label }}">{{ '{' . $var . '}' }}</button>
                    @endforeach
                </div>
                @foreach($fields as $field => $label)
                    <div class="nx-st-field">
                        <label for="mt-{{ $field }}">{{ $label }}</label>
                        @if(in_array($field, ['subject', 'heading', 'button'], true))
                            <input id="mt-{{ $field }}" name="{{ $field }}" maxlength="1000" value="{{ old($field, $stored[$field] ?? $template['defaults'][$field]) }}" placeholder="{{ $template['defaults'][$field] ?: 'Automatisk tekst' }}">
                        @else
                            <textarea id="mt-{{ $field }}" name="{{ $field }}" maxlength="{{ $field === 'body' ? 5000 : 1000 }}" placeholder="{{ $template['defaults'][$field] ?: 'Tom = den automatiske tekst' }}">{{ old($field, $stored[$field] ?? $template['defaults'][$field]) }}</textarea>
                        @endif
                        @error($field)<p class="nx-st-hint" style="color:#f87171">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                @if(!empty($template['required']))
                    <p class="nx-st-hint">{{ '{' . implode('}, {', $template['required']) . '}' }} kommer altid med i mailen. Fjerner du det, sættes det ind til sidst.</p>
                @endif
            </div>
            <div class="nx-st-card-foot"><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> Gem skabelon</button></div>
        </form>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-eye"></i></span><div><h2>Forhåndsvisning</h2><p>Med eksempeldata. Gem for at opdatere.</p></div></div>
            <div class="nx-st-card-body">
                <iframe class="nx-mt-preview" title="Forhåndsvisning af mailen" sandbox srcdoc="{{ $preview }}"></iframe>
            </div>
        </section>
    </div>
</div>
<script>
(function () {
    var last = null;
    document.querySelectorAll('.nx-mt-form input[name]:not([type=checkbox]):not([type=hidden]), .nx-mt-form textarea').forEach(function (el) {
        el.addEventListener('focus', function () { last = el; });
    });
    document.querySelectorAll('[data-var]').forEach(function (b) {
        b.addEventListener('click', function () {
            var el = last || document.querySelector('.nx-mt-form textarea, .nx-mt-form input[name=subject]');
            var v = b.getAttribute('data-var'), s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? el.value.length;
            el.value = el.value.slice(0, s) + v + el.value.slice(e);
            el.focus(); el.setSelectionRange(s + v.length, s + v.length);
        });
    });
})();
</script>
@endsection
