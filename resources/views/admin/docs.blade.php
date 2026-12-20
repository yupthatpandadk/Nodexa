@extends('layouts.admin')

@section('title', 'Dokumentation: ' . $current['title'])

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<style>
    .nx-docs { display:grid; grid-template-columns: 250px minmax(0,1fr); gap:18px; align-items:start; }
    .nx-docs-nav { position:sticky; top:70px; display:grid; gap:2px; }
    .nx-docs-nav a { display:flex; gap:10px; align-items:center; padding:9px 12px; border-radius:8px; color:#a1a1aa; font-size:13px; }
    .nx-docs-nav a:hover { background:rgba(255,255,255,.04); color:#fafafa; }
    .nx-docs-nav a.is-active { background:rgba(249,115,22,.12); color:#fdba74; font-weight:600; }
    .nx-docs-nav a i { width:16px; text-align:center; opacity:.8; }
    .nx-docs-body { font-size:14.5px; line-height:1.7; color:#d4d4d8; max-width:820px; }
    .nx-docs-body h2 { font-size:19px; color:#fafafa; margin:28px 0 10px; }
    .nx-docs-body h3 { font-size:16px; color:#fafafa; margin:22px 0 8px; }
    .nx-docs-body p, .nx-docs-body ul, .nx-docs-body ol { margin:0 0 12px; }
    .nx-docs-body ul, .nx-docs-body ol { padding-left:22px; }
    .nx-docs-body li { margin:4px 0; }
    .nx-docs-body strong { color:#fafafa; }
    .nx-docs-body a { color:#fb923c; text-decoration:underline; text-underline-offset:2px; }
    .nx-docs-body code { background:rgba(255,255,255,.07); border-radius:5px; padding:1px 6px; font-size:13px; color:#fde68a; overflow-wrap:anywhere; }
    .nx-docs-body pre { background:#0b0b0e; border:1px solid rgba(255,255,255,.08); border-radius:8px; padding:12px; overflow:auto; }
    .nx-docs-body .kbCallout { margin:14px 0; padding:12px 16px; border:1px solid rgba(255,255,255,.08); border-left:4px solid #60a5fa; border-radius:8px; background:rgba(255,255,255,.03); }
    .nx-docs-body .kbCallout strong { display:block; margin-bottom:4px; }
    .nx-docs-body .kbCallout p:last-child { margin:0; }
    .nx-docs-body .kbCallout--warning { border-left-color:#f5b453; }
    .nx-docs-body .kbCallout--success { border-left-color:#34d399; }
    .nx-docs-body .kbCallout--danger { border-left-color:#ef6b7b; }
    .nx-docs-pager { display:flex; justify-content:space-between; gap:12px; margin-top:28px; padding-top:16px; border-top:1px solid rgba(255,255,255,.08); }
    .nx-docs-pager a { display:grid; gap:2px; color:#fafafa; font-weight:600; text-decoration:none; }
    .nx-docs-pager a small { color:#a1a1aa; font-weight:400; }
    .nx-docs-pager a:last-child { text-align:right; margin-left:auto; }
    @media (max-width: 900px) { .nx-docs { grid-template-columns: 1fr; } .nx-docs-nav { position:static; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.docs') }}">Dokumentation</a><i class="fa fa-angle-right"></i><span>{{ $current['title'] }}</span></div>
            <h1>{{ $current['title'] }}</h1>
            <p>Admin-dokumentation for Nodexa {{ trim((string) @file_get_contents(base_path('NODEXA_VERSION'))) }}. Kundernes dokumentation ligger i <a href="{{ route('knowledgebase.index') }}" target="_blank" rel="noopener">Vidensbasen</a>.</p>
        </div>
    </div>
    <div class="nx-docs">
        <nav class="nx-st-card nx-docs-nav" aria-label="Dokumentation" style="padding:8px">
            @foreach($pages as $p)
                <a href="{{ route('admin.docs', $p['slug']) }}" @class(['is-active' => $p['slug'] === $current['slug']]) @if($p['slug'] === $current['slug']) aria-current="page" @endif><i class="fa {{ $p['icon'] }}" aria-hidden="true"></i>{{ $p['title'] }}</a>
            @endforeach
        </nav>
        <article class="nx-st-card">
            <div class="nx-st-card-body nx-docs-body">
                {!! $html !!}
                @if($current['slug'] === '13-support')
                    <form method="POST" action="{{ route('admin.docs.install-customer') }}" style="margin-top:16px">
                        @csrf
                        <button class="nx-st-btn nx-st-btn--sm" type="submit"><i class="fa fa-refresh"></i> Læg manglende kundeartikler i Vidensbasen</button>
                    </form>
                @endif
                <div class="nx-docs-pager">
                    @if($previous)<a href="{{ route('admin.docs', $previous['slug']) }}"><small>← Forrige</small>{{ $previous['title'] }}</a>@endif
                    @if($next)<a href="{{ route('admin.docs', $next['slug']) }}"><small>Næste →</small>{{ $next['title'] }}</a>@endif
                </div>
            </div>
        </article>
    </div>
</div>
@endsection
