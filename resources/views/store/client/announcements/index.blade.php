@extends('store.client.layout')

@section('client_title', 'Meddelelser')
@section('client_section', 'support')
@section('client_crumbs')<span>Meddelelser</span>@endsection

@section('client_sidebar')
    <section class="nw-card">
        <h2 class="nw-card-title">@include('store.client.dashboard.icon', ['icon' => 'support']) Support</h2>
        <ul class="nw-actions">
            <li><a href="{{ route('store.client.tickets') }}">@include('store.client.dashboard.icon', ['icon' => 'chat']) Mine tickets</a></li>
            <li><a href="{{ route('knowledgebase.index') }}">@include('store.client.dashboard.icon', ['icon' => 'list']) Vidensbase</a></li>
            @if(Route::has('store.status'))<li><a href="{{ route('store.status') }}">@include('store.client.dashboard.icon', ['icon' => 'activity']) Driftsstatus</a></li>@endif
        </ul>
    </section>
@endsection

@section('client_content')
    <div class="nw-head">
        <div>
            <h1>Meddelelser</h1>
            <p>Nyheder om vedligehold, nye produkter og ændringer.</p>
        </div>
    </div>

    @if($announcements->isEmpty())
        <section class="nw-card"><p class="nd-empty">Der er ingen meddelelser endnu.</p></section>
    @else
        <div class="nw-news">
            @foreach($announcements as $a)
                <article class="nw-card nw-news-item">
                    <div class="nw-news-meta">
                        <time datetime="{{ \Illuminate\Support\Carbon::parse($a->published_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($a->published_at)->locale('da')->isoFormat('D. MMMM YYYY') }}</time>
                        @if($a->pinned)<span class="nd-badge nd-badge-warn">Fastgjort</span>@endif
                        @if(\Illuminate\Support\Carbon::parse($a->published_at)->gt(now()->subDays(14)))<span class="nd-badge nd-badge-good">Ny</span>@endif
                    </div>
                    <h2><a href="{{ route('store.client.announcements.show', $a->id) }}">{{ $a->title }}</a></h2>
                    <p>{{ $a->excerpt ?: \Illuminate\Support\Str::limit(trim(preg_replace('/[#*`>\[\]_]|:::\w*|\(https?:[^)]*\)/', '', $a->body)), 220) }}</p>
                    <a class="nw-card-link" href="{{ route('store.client.announcements.show', $a->id) }}">Læs mere @include('store.client.dashboard.icon', ['icon' => 'arrow'])</a>
                </article>
            @endforeach
        </div>
        @if($announcements->hasPages())<div class="nw-pages">{{ $announcements->links() }}</div>@endif
    @endif
@endsection
