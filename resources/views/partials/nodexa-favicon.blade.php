@php
    $nodexaFaviconUrl = app(\Pterodactyl\Services\Nodexa\FaviconService::class)->url();
@endphp
@if($nodexaFaviconUrl)
    <link rel="icon" href="{{ $nodexaFaviconUrl }}">
    <link rel="shortcut icon" href="{{ $nodexaFaviconUrl }}">
    <link rel="apple-touch-icon" href="{{ $nodexaFaviconUrl }}">
@else
    <link rel="apple-touch-icon" sizes="180x180" href="/favicons/apple-touch-icon.png">
    <link rel="icon" type="image/png" href="/favicons/favicon-32x32.png" sizes="32x32">
    <link rel="shortcut icon" href="/favicons/favicon.ico">
@endif
