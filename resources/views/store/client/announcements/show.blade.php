@extends('store.client.layout')

@section('client_title', $announcement->title)
@section('client_section', 'support')
@section('client_crumbs')
    <a href="{{ route('store.client.announcements') }}">Meddelelser</a>
    <span>{{ \Illuminate\Support\Str::limit($announcement->title, 50) }}</span>
@endsection

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'megaphone']) Seneste meddelelser</h2>
        @if($recent->isEmpty())
            <p class="nw-note">Ingen andre meddelelser.</p>
        @else
            <ul class="nw-actions">
                @foreach($recent as $r)
                    <li><a href="{{ route('store.client.announcements.show', $r->id) }}"><span>{{ \Illuminate\Support\Str::limit($r->title, 42) }}<small class="nw-sub">{{ \Illuminate\Support\Carbon::parse($r->published_at)->locale('da')->isoFormat('D. MMM YYYY') }}</small></span></a></li>
                @endforeach
            </ul>
        @endif
        <a class="nw-card-link" href="{{ route('store.client.announcements') }}">Alle meddelelser @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
    </section>
@endsection

@section('client_content')
    <article class="nw-card nw-article">
        <div class="nw-news-meta">
            <time datetime="{{ \Illuminate\Support\Carbon::parse($announcement->published_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($announcement->published_at)->locale('da')->isoFormat('dddd D. MMMM YYYY [kl.] HH:mm') }}</time>
            @if($announcement->pinned)<span class="nd-badge nd-badge-warn">Fastgjort</span>@endif
        </div>
        <h1>{{ $announcement->title }}</h1>
        @if($announcement->excerpt)<p class="nw-article-lead">{{ $announcement->excerpt }}</p>@endif
        <div class="nw-prose">{!! $html !!}</div>
    </article>
@endsection
