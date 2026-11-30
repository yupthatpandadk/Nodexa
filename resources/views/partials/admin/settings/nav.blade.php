@include('partials/admin.settings.notice')

@section('settings::nav')
    @yield('settings::notice')
    <div class="row">
        <div class="col-xs-12">
            <div class="nav-tabs-custom nav-tabs-floating">
                <ul class="nav nav-tabs">
                    <li @if($activeTab === 'basic')class="active"@endif><a href="{{ route('admin.settings') }}">General</a></li>
                    <li @if($activeTab === 'mail')class="active"@endif><a href="{{ route('admin.settings.mail') }}">Mail</a></li>
                    <li @if($activeTab === 'advanced')class="active"@endif><a href="{{ route('admin.settings.advanced') }}">Advanced</a></li>
                    <li @if($activeTab === 'themes')class="active"@endif><a href="{{ route('admin.settings.themes') }}"><i class="fa fa-paint-brush"></i> Temaer</a></li>
                    <li @if($activeTab === 'navigation')class="active"@endif><a href="{{ route('admin.settings.navigation') }}"><i class="fa fa-bars"></i> Navigation</a></li>
                </ul>
            </div>
        </div>
    </div>
@endsection
