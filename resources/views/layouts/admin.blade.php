<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <title>Nodexa — @yield('title')</title>
        <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
        <meta name="_token" content="{{ csrf_token() }}">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @include('partials.nodexa-favicon')
        @if(!app(\Pterodactyl\Services\Nodexa\FaviconService::class)->url())
            <link rel="icon" type="image/png" href="/favicons/favicon-16x16.png" sizes="16x16">
            <link rel="manifest" href="/favicons/manifest.json">
            <link rel="mask-icon" href="/favicons/safari-pinned-tab.svg" color="#bc6e3c">
            <meta name="msapplication-config" content="/favicons/browserconfig.xml">
        @endif
        <meta name="theme-color" content="#0b1020">

        @include('layouts.scripts')

        @section('scripts')
            {!! Theme::css('vendor/select2/select2.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/bootstrap/bootstrap.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/adminlte/admin.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/adminlte/colors/skin-blue.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/sweetalert/sweetalert.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/animate/animate.min.css?t={cache-version}') !!}
            {!! Theme::css('css/pterodactyl.css?t={cache-version}') !!}
            {!! Theme::css('css/nodexa-admin.css?t={cache-version}') !!}
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/ionicons/2.0.1/css/ionicons.min.css">

            <!--[if lt IE 9]>
            <script src="https://oss.maxcdn.com/html5shiv/3.7.3/html5shiv.min.js"></script>
            <script src="https://oss.maxcdn.com/respond/1.4.2/respond.min.js"></script>
            <![endif]-->
        @show
        @include('partials.nodexa-theme')
    </head>
    <body class="hold-transition skin-blue fixed sidebar-mini nodexa-admin">
        <div class="wrapper">
            <header class="main-header">
                <a href="{{ route('index') }}" class="logo">
                    @php
                        $nodexaLogoUrl = app(\Pterodactyl\Services\Nodexa\LogoService::class)->url();
                    @endphp
                    <span class="nodexa-brand">
                        @if($nodexaLogoUrl)
                            <img src="{{ $nodexaLogoUrl }}" alt="" style="width:34px;height:34px;object-fit:contain;flex-shrink:0">
                        @else
                            <span class="nodexa-brand-mark">N</span>
                        @endif
                        <strong>Nodexa</strong>
                    </span>
                </a>
                <nav class="navbar navbar-static-top">
                    <a href="#" class="sidebar-toggle" data-toggle="push-menu" role="button">
                        <span class="sr-only">Toggle navigation</span>
                        <span class="icon-bar"></span>
                        <span class="icon-bar"></span>
                        <span class="icon-bar"></span>
                    </a>
                    <div class="navbar-custom-menu">
                        <ul class="nav navbar-nav">
                            <li class="user-menu">
                                <a href="{{ route('account') }}">
                                    <img src="{{ \Pterodactyl\Services\Nodexa\UserAvatar::url(Auth::user(), 160) }}" class="user-image" alt="User Image">
                                    <span class="hidden-xs">{{ Auth::user()->name_first }} {{ Auth::user()->name_last }}</span>
                                </a>
                            </li>
                            <li>
                                <li><a href="{{ route('index') }}" data-toggle="tooltip" data-placement="bottom" title="Exit Admin Control"><i class="fa fa-server"></i></a></li>
                            </li>
                            <li>
                                <li><a href="{{ route('auth.logout') }}" id="logoutButton" data-toggle="tooltip" data-placement="bottom" title="Logout"><i class="fa fa-sign-out"></i></a></li>
                            </li>
                        </ul>
                    </div>
                </nav>
            </header>
            <aside class="main-sidebar">
                <section class="sidebar">
                    <div class="nodexa-sidebar-label">CONTROL CENTER</div>
                    <ul class="sidebar-menu">
                        <li class="header">BASIC ADMINISTRATION</li>
                        <li class="{{ Route::currentRouteName() !== 'admin.index' ?: 'active' }}">
                            <a href="{{ route('admin.index') }}">
                                <i class="fa fa-home"></i> <span>Overview</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.docs') ?: 'active' }}">
                            <a href="{{ route('admin.docs') }}">
                                <i class="fa fa-book"></i> <span>Dokumentation</span>
                            </a>
                        </li>
                        @if(Auth::user()->root_admin)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.settings') ?: 'active' }}">
                            <a href="{{ route('admin.settings')}}">
                                <i class="fa fa-wrench"></i> <span>Settings</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user()->root_admin)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.api') ?: 'active' }}">
                            <a href="{{ route('admin.api.index')}}">
                                <i class="fa fa-gamepad"></i> <span>Application API</span>
                            </a>
                        </li>
                        @endif
                        @if(! Auth::user()->root_admin && Auth::user()->hasPermission('mail.view'))
                        {{-- Owners reach Mail via Settings -> Mail; delegated mail admins get a direct link. --}}
                        <li class="{{ Route::currentRouteName() !== 'admin.settings.mail' ?: 'active' }}">
                            <a href="{{ route('admin.settings.mail') }}">
                                <i class="fa fa-envelope"></i> <span>Mail</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('errors.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.errors') ?: 'active' }}">
                            <a href="{{ route('admin.errors') }}">
                                <i class="fa fa-exclamation-triangle"></i> <span>Error Center</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user()->root_admin)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.updates') ?: 'active' }}">
                            <a href="{{ route('admin.updates') }}">
                                <i class="fa fa-cloud-download"></i> <span>Update Center</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('site_access.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.site-access') ?: 'active' }}">
                            <a href="{{ route('admin.site-access') }}">
                                <i class="fa fa-hourglass-half"></i> <span>Countdown & Maintenance</span>
                            </a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('roles.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.roles') ?: 'active' }}">
                            <a href="{{ route('admin.roles') }}">
                                <i class="fa fa-shield"></i> <span>Roles & Permissions</span>
                            </a>
                        </li>
                        @endif
                        <li class="header">MANAGEMENT</li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.databases') ?: 'active' }}">
                            <a href="{{ route('admin.databases') }}">
                                <i class="fa fa-database"></i> <span>Databases</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.locations') ?: 'active' }}">
                            <a href="{{ route('admin.locations') }}">
                                <i class="fa fa-globe"></i> <span>Locations</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.nodes') ?: 'active' }}">
                            <a href="{{ route('admin.nodes') }}">
                                <i class="fa fa-sitemap"></i> <span>Nodes</span>
                            </a>
                        </li>
                        <li><a href="{{ route('store.client.ai') }}"><i class="fa fa-comments"></i> <span>Nodexa AI</span></a></li>
                        @if(Auth::user()->root_admin)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.ai') ?: 'active' }}"><a href="{{ route('admin.ai') }}"><i class="fa fa-cog"></i> <span>AI Control Center</span></a></li>
                        @endif
                        @if(Auth::user()->root_admin)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.discord') ?: 'active' }}">
                            <a href="{{ route('admin.discord') }}">
                                <i class="fa fa-comments"></i> <span>Discord Bot</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.proxmox') ?: 'active' }}">
                            <a href="{{ route('admin.proxmox') }}">
                                <i class="fa fa-cubes"></i> <span>Proxmox VE</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.backups') ?: 'active' }}">
                            <a href="{{ route('admin.backups') }}"><i class="fa fa-database"></i> <span>Panel-backups</span></a>
                        </li>
                        @endif
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.servers') ?: 'active' }}">
                            <a href="{{ route('admin.servers') }}">
                                <i class="fa fa-server"></i> <span>Servers</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.users') ?: 'active' }}">
                            <a href="{{ route('admin.users') }}">
                                <i class="fa fa-users"></i> <span>Users</span>
                            </a>
                        </li>
                        <li class="header">SERVICE MANAGEMENT</li>
                        @if(Auth::user()->hasPermission('tickets.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.tickets') ?: 'active' }}">
                            <a href="{{ route('admin.tickets') }}"><i class="fa fa-life-ring"></i> <span>Support Tickets</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('knowledgebase.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.knowledgebase') ?: 'active' }}">
                            <a href="{{ route('admin.knowledgebase') }}"><i class="fa fa-book"></i> <span>Knowledgebase</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('announcements.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.announcements') ?: 'active' }}">
                            <a href="{{ route('admin.announcements') }}"><i class="fa fa-bullhorn"></i> <span>Meddelelser</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('store.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.quotes') ?: 'active' }}">
                            <a href="{{ route('admin.quotes') }}"><i class="fa fa-file-text-o"></i> <span>Tilbud</span></a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.invoice-settings') ?: 'active' }}">
                            <a href="{{ route('admin.invoice-settings') }}"><i class="fa fa-percent"></i> <span>Fakturaindstillinger</span></a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.customer-groups') ?: 'active' }}">
                            <a href="{{ route('admin.customer-groups') }}"><i class="fa fa-users"></i> <span>Kundegrupper</span></a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.fraud') ?: 'active' }}">
                            <a href="{{ route('admin.fraud') }}"><i class="fa fa-shield"></i> <span>Svindelkontrol</span>@php try { $nxReview = \Illuminate\Support\Facades\DB::table('nodexa_cart_checkouts')->where('status', 'review')->count(); } catch (\Throwable) { $nxReview = 0; } @endphp @if($nxReview)<span class="label label-warning pull-right">{{ $nxReview }}</span>@endif</a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.domains') ?: 'active' }}">
                            <a href="{{ route('admin.domains') }}"><i class="fa fa-globe"></i> <span>Domæner</span>@php try { $nxDomainTodo = \Illuminate\Support\Facades\DB::table('nodexa_domains')->whereNotNull('action_required')->where('status', '!=', 'cancelled')->count(); } catch (\Throwable) { $nxDomainTodo = 0; } @endphp @if($nxDomainTodo)<span class="label label-warning pull-right">{{ $nxDomainTodo }}</span>@endif</a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.currencies') ?: 'active' }}">
                            <a href="{{ route('admin.currencies') }}"><i class="fa fa-money"></i> <span>Valutaer</span></a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.accounting') ?: 'active' }}">
                            <a href="{{ route('admin.accounting') }}"><i class="fa fa-line-chart"></i> <span>Regnskab</span></a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.credit-notes') ?: 'active' }}">
                            <a href="{{ route('admin.credit-notes') }}"><i class="fa fa-undo"></i> <span>Kreditnotaer</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('operations.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.operations') ?: 'active' }}">
                            <a href="{{ route('admin.operations') }}"><i class="fa fa-heartbeat"></i> <span>Operations Center</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('wallet.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.wallet') ?: 'active' }}">
                            <a href="{{ route('admin.wallet') }}"><i class="fa fa-credit-card"></i> <span>Wallet &amp; Kredit</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('cfx_eup.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.cfx-eup') ?: 'active' }}">
                            <a href="{{ route('admin.cfx-eup') }}"><i class="fa fa-key"></i> <span>CFX EUP Keys</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('flax_reseller.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.flax') ?: 'active' }}">
                            <a href="{{ route('admin.flax-reseller') }}"><i class="fa fa-cloud"></i> <span>Flax VPS Reseller</span></a>
                        </li>
                        @endif
                        @if(Auth::user()->hasPermission('store.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.store') ?: 'active' }}">
                            <a href="{{ route('admin.store') }}">
                                <i class="fa fa-shopping-cart"></i> <span>Storefront & Billing</span>
                            </a>
                        </li>
                        @endif
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.mounts') ?: 'active' }}">
                            <a href="{{ route('admin.mounts') }}">
                                <i class="fa fa-magic"></i> <span>Mounts</span>
                            </a>
                        </li>
                        @if(Auth::user()->hasPermission('addons.view'))
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.addons') ?: 'active' }}">
                            <a href="{{ route('admin.addons') }}">
                                <i class="fa fa-puzzle-piece"></i> <span>Addon Manager</span>
                            </a>
                        </li>
                        @endif
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.nests') ?: 'active' }}">
                            <a href="{{ route('admin.nests') }}">
                                <i class="fa fa-th-large"></i> <span>Nests</span>
                            </a>
                        </li>
                    </ul>
                </section>
            </aside>
            <div class="content-wrapper">
                @php
                    $nodexaInstalled = trim((string) @file_get_contents(base_path('NODEXA_VERSION'))) ?: 'dev';
                    $nodexaLatest = null;
                    try {
                        $nodexaLatest = app(\Pterodactyl\Http\Controllers\Admin\UpdateController::class)->latestForBanner();
                    } catch (\Throwable $e) {
                        // The optional update notice must never prevent admin rendering.
                        $nodexaLatest = null;
                    }
                @endphp
                @if(!empty($nodexaLatest) && !empty($nodexaInstalled) && version_compare($nodexaLatest, $nodexaInstalled, '>'))
                    <div class="nodexa-update-banner">
                        <div>
                            <span class="nodexa-update-icon"><i class="fa fa-cloud-download"></i></span>
                            <strong>Nodexa {{ $nodexaLatest }} er klar</strong>
                            <span>Du kører {{ $nodexaInstalled }}. En ny opdatering kan installeres nu.</span>
                        </div>
                        <a href="{{ route('admin.updates') }}">Åbn Update Center <i class="fa fa-arrow-right"></i></a>
                    </div>
                @endif
                <section class="content-header">
                    @yield('content-header')
                </section>
                <section class="content">
                    <div class="row">
                        <div class="col-xs-12">
                            @if (count($errors) > 0)
                                <div class="alert alert-danger">
                                    There was an error validating the data provided.<br><br>
                                    <ul>
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @foreach (Alert::getMessages() as $type => $messages)
                                @foreach ($messages as $message)
                                    <div class="alert alert-{{ $type }} alert-dismissable" role="alert">
                                        {{ $message }}
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    @yield('content')
                </section>
            </div>
            <footer class="main-footer">
                <div class="pull-right small text-gray" style="margin-right:10px;margin-top:-7px;">
                    <strong><i class="fa fa-fw {{ $appIsGit ? 'fa-git-square' : 'fa-code-fork' }}"></i></strong> {{ $appVersion }}<br />
                    <strong><i class="fa fa-fw fa-clock-o"></i></strong> {{ round(microtime(true) - LARAVEL_START, 3) }}s
                </div>
                <strong>Nodexa</strong> &copy; {{ date('Y') }} <span class="text-muted">Game infrastructure control panel.</span>
            </footer>
        </div>
        @section('footer-scripts')
            <script src="/js/keyboard.polyfill.js" type="application/javascript"></script>
            <script>keyboardeventKeyPolyfill.polyfill();</script>

            {!! Theme::js('vendor/jquery/jquery.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/sweetalert/sweetalert.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/bootstrap/bootstrap.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/slimscroll/jquery.slimscroll.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/adminlte/app.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/bootstrap-notify/bootstrap-notify.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/select2/select2.full.min.js?t={cache-version}') !!}
            {!! Theme::js('js/admin/functions.js?t={cache-version}') !!}
            <script src="/js/autocomplete.js" type="application/javascript"></script>

            @if(Auth::user()->root_admin)
                <script>
                    $('#logoutButton').on('click', function (event) {
                        event.preventDefault();

                        var that = this;
                        swal({
                            title: 'Do you want to log out?',
                            type: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#d9534f',
                            cancelButtonColor: '#d33',
                            confirmButtonText: 'Log out'
                        }, function () {
                             $.ajax({
                                type: 'POST',
                                url: '{{ route('auth.logout') }}',
                                data: {
                                    _token: '{{ csrf_token() }}'
                                },complete: function () {
                                    window.location.href = '{{route('auth.login')}}';
                                }
                        });
                    });
                });
                </script>
            @endif

            <script>
                $(function () {
                    $('[data-toggle="tooltip"]').tooltip();
                })
            </script>
        @show
        @include('partials.csrf-refresh')
    @include('partials.nodexa-ai-popup')
</body>
</html>
