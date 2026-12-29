@extends('layouts.admin')
@section('title', 'Nodexa Workspace')
@section('content-header')
    <h1>Nodexa Workspace</h1>
@endsection
@section('content')
    <link rel="stylesheet" href="{{ asset('css/nodexa-platform.css') }}">
    <div class="nx-platform-section">
        <p><a class="btn btn-default" href="{{ route('store.client.platform', [], false) }}">Kundeområde</a> <a class="btn btn-default" href="{{ route('store.home', [], false) }}">Webshop</a></p>
        @include('partials.platform-modules')
    </div>
    @if($checks)
        <section class="nx-platform-section">
            <h2>Installationskontrol</h2>
            <p>Lokale kontroller. De bekræfter ikke liveforbindelser, betalinger eller gendannelse.</p>
            <ul class="nx-platform-checks">
                @foreach($checks as $check)
                    <li>
                        <div><strong>{{ $check['name'] }}</strong><span>{{ $check['detail'] }}</span></div>
                        <span class="nx-platform-status" data-status="{{ $check['status'] }}">{{ ['ok' => 'OK', 'action' => 'Handling', 'optional' => 'Valgfrit', 'unknown' => 'Ukendt'][$check['status']] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
