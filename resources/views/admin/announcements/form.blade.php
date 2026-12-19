@extends('layouts.admin')

@section('title', $announcement ? 'Redigér meddelelse' : 'Ny meddelelse')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $a = $announcement;
    $publishedAt = old('published_at', $a?->published_at ? \Carbon\Carbon::parse($a->published_at)->format('Y-m-d\TH:i') : '');
@endphp
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.announcements') }}">Meddelelser</a><i class="fa fa-angle-right"></i><span>{{ $a ? 'Redigér' : 'Ny' }}</span></div>
            <h1>{{ $a ? $a->title : 'Ny meddelelse' }}</h1>
            <p>{{ $a ? 'Senest gemt ' . \Carbon\Carbon::parse($a->updated_at)->locale('da')->diffForHumans() . '.' : 'Kunderne ser den under Support → Meddelelser og på forsiden, hvis den er fastgjort.' }}</p>
        </div>
        <div class="nx-st-actions">
            @if($a && $a->published)<a class="nx-st-btn" href="{{ route('store.client.announcements.show', $a->id) }}" target="_blank" rel="noopener"><i class="fa fa-external-link"></i> Se meddelelse</a>@endif
            <a class="nx-st-btn" href="{{ route('admin.announcements') }}"><i class="fa fa-arrow-left"></i> Meddelelser</a>
        </div>
    </div>

    <form method="POST" action="{{ $a ? route('admin.announcements.update', $a->id) : route('admin.announcements.store') }}">
        @csrf
        @if($a) @method('PATCH') @endif
        <div class="nx-st-cols">
            <section class="nx-st-card">
                <div class="nx-st-card-body" style="display:grid;gap:14px">
                    <div class="nx-st-field">
                        <label for="an-title">Titel</label>
                        <input id="an-title" name="title" required maxlength="160" value="{{ old('title', $a?->title) }}" placeholder="Fx Planlagt vedligehold natten til lørdag">
                    </div>
                    <div class="nx-st-field">
                        <label for="an-excerpt">Kort resumé <span class="nx-st-opt">vises i listen</span></label>
                        <textarea id="an-excerpt" name="excerpt" rows="2" maxlength="300" style="min-height:64px">{{ old('excerpt', $a?->excerpt) }}</textarea>
                    </div>
                    <div class="nx-st-field">
                        <label for="an-body">Indhold</label>
                        <textarea id="an-body" name="body" rows="16" required maxlength="50000" style="min-height:320px;font-family:ui-monospace,Menlo,monospace">{{ old('body', $a?->body) }}</textarea>
                        <p class="nx-st-hint">Samme formatering som vidensbasen: <code>## Overskrift</code>, <code>**fed**</code>, <code>- punkt</code>, <code>[tekst](https://…)</code> og <code>:::info</code>-bokse (luk med <code>:::</code>).</p>
                    </div>
                </div>
            </section>
            <div style="display:grid;gap:16px;align-content:start">
                <section class="nx-st-card">
                    <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-sliders"></i></span><div><h2>Udgivelse</h2></div></div>
                    <div class="nx-st-card-body" style="display:grid;gap:12px">
                        <label class="nx-st-switch"><span><strong>Udgivet</strong><small>Synlig for kunder.</small></span><input type="hidden" name="published" value="0"><input type="checkbox" name="published" value="1" @checked(old('published', $a ? $a->published : true))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        <label class="nx-st-switch"><span><strong>Fastgjort</strong><small>Vises øverst og på kundens forside.</small></span><input type="hidden" name="pinned" value="0"><input type="checkbox" name="pinned" value="1" @checked(old('pinned', $a?->pinned))><span class="nx-st-toggle" aria-hidden="true"></span></label>
                        <div class="nx-st-field">
                            <label for="an-date">Udgivelsestidspunkt <span class="nx-st-opt">valgfrit</span></label>
                            <input id="an-date" type="datetime-local" name="published_at" value="{{ $publishedAt }}">
                            <p class="nx-st-hint">Vælg et tidspunkt i fremtiden for at planlægge den. Tomt = nu.</p>
                        </div>
                    </div>
                    <div class="nx-st-card-foot"><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> {{ $a ? 'Gem' : 'Opret' }}</button></div>
                </section>
            </div>
        </div>
    </form>

    @if($a)
        <form method="POST" action="{{ route('admin.announcements.delete', $a->id) }}" onsubmit="return confirm('Slet meddelelsen?')" style="margin-top:16px">
            @csrf @method('DELETE')
            <button class="nx-st-btn nx-st-btn--danger" type="submit"><i class="fa fa-trash"></i> Slet meddelelse</button>
        </form>
    @endif
</div>
@endsection
