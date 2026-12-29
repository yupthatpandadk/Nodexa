@extends('store.client.layout')
@section('client_title', 'Nodexa Workspace')
@section('client_section', 'account')
@section('client_wide', '1')
@section('client_crumbs')
    <span>Workspace</span>
@endsection
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/nodexa-platform.css') }}">
@endpush
@section('client_content')
    <h1>Nodexa Workspace</h1>
    <p>Åbn dine hostingservices, fakturering og support med samme konto.</p>
    @if($isStaff)
        <p><a class="btn primary" href="{{ route('admin.platform', [], false) }}">Åbn administration →</a></p>
    @endif
    @include('partials.platform-modules')
@endsection
