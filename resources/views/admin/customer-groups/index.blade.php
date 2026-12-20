@extends('layouts.admin')

@section('title', 'Kundegrupper')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $fields = function ($g = null) {
        return [
            'name' => old('name', $g->name ?? ''),
            'description' => old('description', $g->description ?? ''),
            'discount' => old('discount_percent', isset($g) ? rtrim(rtrim(number_format((float) $g->discount_percent, 2, '.', ''), '0'), '.') : '0'),
            'color' => old('color', $g->color ?? '#f97316'),
            'review' => (bool) ($g->require_review ?? false),
            'skip' => (bool) ($g->skip_fraud_check ?? false),
        ];
    };
@endphp
<style>
    .nx-cg-form { display:grid; gap:12px; grid-template-columns: minmax(0,2fr) minmax(0,3fr) 110px 70px; align-items:end; }
    .nx-cg-form .nx-cg-checks { grid-column: 1 / -1; display:flex; flex-wrap:wrap; gap:18px; align-items:center; }
    .nx-cg-form .nx-cg-checks label { display:flex; gap:8px; align-items:center; font-weight:500; cursor:pointer; }
    .nx-cg-form .nx-cg-actions { margin-left:auto; display:flex; gap:8px; }
    .nx-cg-form input[type=color] { height:40px; padding:2px; width:100%; background:transparent; border:1px solid rgba(255,255,255,.12); border-radius:8px; }
    .nx-cg-dot { display:inline-block; width:10px; height:10px; border-radius:50%; margin-right:6px; }
    .nx-cg-item + .nx-cg-item { border-top:1px solid rgba(255,255,255,.08); padding-top:16px; margin-top:16px; }
    @media (max-width: 900px) { .nx-cg-form { grid-template-columns: 1fr 1fr; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Kundegrupper</span></div>
            <h1>Kundegrupper</h1>
            <p>Giv fx partnere eller faste kunder en fast rabat på nye ordrer. Vælg gruppe på kundens side under Brugere.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.fraud') }}"><i class="fa fa-shield"></i> Svindelkontrol</a>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-users"></i></span><div><h2>Grupper</h2><p>Rabatten trækkes fra listeprisen ved bestilling og gælder også fornyelserne af de ordrer.</p></div></div>
        <div class="nx-st-card-body">
            @forelse($groups as $g)
                @php $f = $fields($g); @endphp
                <div class="nx-cg-item">
                    <p style="margin:0 0 10px"><span class="nx-cg-dot" style="background:{{ $g->color }}"></span><strong>{{ $g->name }}</strong> · {{ $g->members }} {{ (int) $g->members === 1 ? 'kunde' : 'kunder' }}</p>
                    <form method="POST" action="{{ route('admin.customer-groups.update', $g->id) }}" class="nx-cg-form">
                        @csrf
                        @method('PATCH')
                        <div class="nx-st-field"><label>Navn</label><input name="name" required maxlength="80" value="{{ $g->name }}"></div>
                        <div class="nx-st-field"><label>Beskrivelse</label><input name="description" maxlength="255" value="{{ $g->description }}"></div>
                        <div class="nx-st-field"><label>Rabat %</label><input name="discount_percent" type="number" min="0" max="100" step="0.01" value="{{ $f['discount'] }}"></div>
                        <div class="nx-st-field"><label>Farve</label><input name="color" type="color" value="{{ $g->color }}"></div>
                        <div class="nx-cg-checks">
                            <label><input type="checkbox" name="require_review" value="1" @checked($f['review'])> Ordrer skal godkendes manuelt</label>
                            <label><input type="checkbox" name="skip_fraud_check" value="1" @checked($f['skip'])> Spring svindelkontrol over (betroede kunder)</label>
                            <span class="nx-cg-actions">
                                <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary" type="submit"><i class="fa fa-check"></i> Gem</button>
                                <button class="nx-st-btn nx-st-btn--sm" type="submit" form="nx-cg-del-{{ $g->id }}"><i class="fa fa-trash-o"></i> Slet</button>
                            </span>
                        </div>
                    </form>
                    <form id="nx-cg-del-{{ $g->id }}" method="POST" action="{{ route('admin.customer-groups.delete', $g->id) }}" onsubmit="return window.confirm('Slet gruppen? Kunderne beholder de priser, de allerede har.')">@csrf @method('DELETE')</form>
                </div>
            @empty
                <div class="nx-st-empty"><i class="fa fa-users"></i>Ingen kundegrupper endnu.</div>
            @endforelse
        </div>
    </section>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-plus"></i></span><div><h2>Ny gruppe</h2></div></div>
        <div class="nx-st-card-body">
            @php $f = $fields(); @endphp
            <form method="POST" action="{{ route('admin.customer-groups.store') }}" class="nx-cg-form">
                @csrf
                <div class="nx-st-field"><label for="cg-name">Navn</label><input id="cg-name" name="name" required maxlength="80" value="{{ $f['name'] }}" placeholder="Fx Partner"></div>
                <div class="nx-st-field"><label for="cg-desc">Beskrivelse</label><input id="cg-desc" name="description" maxlength="255" value="{{ $f['description'] }}" placeholder="Valgfri, kun til dig"></div>
                <div class="nx-st-field"><label for="cg-disc">Rabat %</label><input id="cg-disc" name="discount_percent" type="number" min="0" max="100" step="0.01" value="{{ $f['discount'] }}"></div>
                <div class="nx-st-field"><label for="cg-color">Farve</label><input id="cg-color" name="color" type="color" value="{{ $f['color'] }}"></div>
                <div class="nx-cg-checks">
                    <label><input type="checkbox" name="require_review" value="1"> Ordrer skal godkendes manuelt</label>
                    <label><input type="checkbox" name="skip_fraud_check" value="1"> Spring svindelkontrol over</label>
                    <span class="nx-cg-actions"><button class="nx-st-btn nx-st-btn--primary" type="submit"><i class="fa fa-plus"></i> Opret gruppe</button></span>
                </div>
                @if($errors->any())<p class="nx-st-hint" style="color:#f87171;grid-column:1/-1">{{ $errors->first() }}</p>@endif
            </form>
        </div>
    </section>
</div>
@endsection
