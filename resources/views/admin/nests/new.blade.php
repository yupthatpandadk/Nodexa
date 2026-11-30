@extends('layouts.admin')

@section('title')
    Ny nest
@endsection

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<div class="nx-st nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.nests') }}">Nests</a><i class="fa fa-angle-right"></i><span>Ny</span></div>
            <h1>Ny nest</h1>
            <p>En kategori til eggs, fx "Survival-spil". Bagefter kan du importere eller oprette eggs i den.</p>
        </div>
        <a href="{{ route('admin.nests') }}" class="nx-st-btn"><i class="fa fa-arrow-left"></i> Alle nests</a>
    </div>
    <form action="{{ route('admin.nests.new') }}" method="POST" class="nx-st-card" style="max-width:720px">
        @csrf
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-th-large"></i></span><div><h2>Detaljer</h2></div></div>
        <div class="nx-st-card-body" style="display:grid;gap:14px">
            <div class="nx-st-field">
                <label for="nest-name">Navn</label>
                <input type="text" id="nest-name" name="name" value="{{ old('name') }}" required maxlength="191" placeholder="fx Survival-spil">
                <p class="nx-st-hint">Et beskrivende navn, der dækker alle eggs i nesten.</p>
            </div>
            <div class="nx-st-field">
                <label for="nest-desc">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                <textarea id="nest-desc" name="description" rows="4" style="min-height:110px">{{ old('description') }}</textarea>
            </div>
        </div>
        <div class="nx-st-card-foot"><span></span><button type="submit" class="nx-st-btn nx-st-btn--primary"><i class="fa fa-check"></i> Opret nest</button></div>
    </form>
</div>
@endsection
