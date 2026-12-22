<!DOCTYPE html>
<html>
    <head>
        <title>{{ config('app.name', 'Nodexa') }}</title>
        @section('meta')
            <meta charset="utf-8">
            <meta http-equiv="X-UA-Compatible" content="IE=edge">
            <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
            <meta name="csrf-token" content="{{ csrf_token() }}">
            <meta name="robots" content="noindex">
            <meta name="theme-color" content="#080c18">
            @include('partials.nodexa-favicon')
            @php
                $nodexaLogoUrl = app(\Pterodactyl\Services\Nodexa\LogoService::class)->url();
            @endphp
            @if($nodexaLogoUrl)
                <meta name="nodexa-logo" content="{{ $nodexaLogoUrl }}">
            @endif
        @show
        @section('user-data')
            @if(!is_null(Auth::user()))
                <script>window.PterodactylUser = {!! json_encode(Auth::user()->toVueObject()) !!};</script>
            @endif
            @if(!empty($siteConfiguration))
                <script>window.SiteConfiguration = {!! json_encode($siteConfiguration) !!};</script>
            @endif
        @show
        @yield('assets')
        @include('partials.nodexa-theme')
        @include('layouts.scripts')
    </head>
    <body class="{{ $css['body'] ?? 'bg-neutral-50' }}">
        @section('content')
            @yield('above-container')
            @yield('container')
            @yield('below-container')
        @show
        @section('scripts'){!! $asset->js('main.js') !!}@show
        @include('partials.csrf-refresh')
    @include('partials.nodexa-ai-popup')
</body>
</html>
