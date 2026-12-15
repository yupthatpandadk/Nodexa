@extends('store.layout')

@section('title', 'Notifikationer · Client Area')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/nodexa-client-dashboard.css') }}?v=4d">
@endpush

@section('content')
@php
    $unread = $notifications->whereNull('read_at')->count();
    $icons = ['ticket' => 'support', 'invoice' => 'invoice', 'billing' => 'invoice', 'order' => 'invoice', 'server' => 'server', 'backup' => 'server', 'security' => 'shield', 'account' => 'profile'];
    $linkFor = function ($notification) {
        $url = (string) ($notification->url ?? '');

        return str_starts_with($url, '/') && !str_starts_with($url, '//') ? $url : null;
    };
@endphp
<div class="container nd-dashboard">
    <div class="nd-shell">
        @include('store.client.dashboard.sidebar', ['active' => 'store.client.notifications'])
        <main id="client-main" class="nd-main" tabindex="-1">
            <div class="nd-sv-head">
                <div>
                    <h1 class="nd-sv-title">Notifikationer</h1>
                    <p>{{ $unread ? ($unread === 1 ? '1 ulæst notifikation' : $unread . ' ulæste notifikationer') : 'Du har læst alle dine notifikationer.' }}</p>
                </div>
                @if($unread)
                    <form method="POST" action="{{ route('store.client.hub.notifications.read-all') }}">
                        @csrf
                        <button class="nd-button" type="submit">@include('store.client.dashboard.icon', ['icon' => 'check']) Markér alle som læst</button>
                    </form>
                @endif
            </div>

            @if(!empty($hubUnavailable))
                <p class="nd-feedback" role="status">Services Hub kunne ikke åbnes lige nu, så vi viser dine notifikationer her. Fejlen er sendt til os.</p>
            @endif

            <section class="nd-panel" aria-label="Notifikationer">
                @if($notifications->isNotEmpty())
                    <ul class="nd-rows nd-nt-list">
                        @foreach($notifications as $notification)
                            @php($link = $linkFor($notification))
                            <li @class(['nd-nt', 'is-unread' => !$notification->read_at])>
                                <span class="nd-row-icon">@include('store.client.dashboard.icon', ['icon' => $icons[$notification->type] ?? 'activity'])</span>
                                <span class="nd-row-copy">
                                    <strong>{{ \Pterodactyl\Services\Nodexa\CustomerBranding::label($notification->title) }}</strong>
                                    <small>{{ \Pterodactyl\Services\Nodexa\CustomerBranding::label($notification->message) }}</small>
                                    <small class="nd-nt-time">{{ \Illuminate\Support\Carbon::parse($notification->created_at)->locale('da')->diffForHumans() }}</small>
                                </span>
                                <span class="nd-nt-actions">
                                    @if($link)<a class="nd-ghost" href="{{ $link }}">Åbn</a>@endif
                                    @if(!$notification->read_at)
                                        <form method="POST" action="{{ route('store.client.hub.notifications.read', $notification->id) }}">
                                            @csrf
                                            <button class="nd-ghost" type="submit" aria-label="Markér som læst">@include('store.client.dashboard.icon', ['icon' => 'check'])</button>
                                        </form>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="nd-empty">Ingen notifikationer endnu. Her ser du svar fra support, fakturaer og ændringer på dine servere.</p>
                @endif
            </section>
        </main>
    </div>
</div>
@endsection
