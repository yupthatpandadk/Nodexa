@extends('layouts.admin')
@include('partials/admin.settings.nav', ['activeTab' => 'basic'])

@section('title')
    Settings
@endsection

@section('content-header')
    <h1>Panel Settings<small>Configure Pterodactyl to your liking.</small></h1>
    <ol class="breadcrumb">
        <li><a href="{{ route('admin.index') }}">Admin</a></li>
        <li class="active">Settings</li>
    </ol>
@endsection

@section('content')
    @yield('settings::nav')
    <div class="row">
        <div class="col-xs-12">
            <div class="box">
                <div class="box-header with-border">
                    <h3 class="box-title">Panel Settings</h3>
                </div>
                <form action="{{ route('admin.settings') }}" method="POST">
                    <div class="box-body">
                        <div class="row">
                            <div class="form-group col-md-4">
                                <label class="control-label">Company Name</label>
                                <div>
                                    <input type="text" class="form-control" name="app:name" value="{{ old('app:name', config('app.name')) }}" />
                                    <p class="text-muted"><small>This is the name that is used throughout the panel and in emails sent to clients.</small></p>
                                </div>
                            </div>
                            <div class="form-group col-md-4">
                                <label class="control-label">Require 2-Factor Authentication</label>
                                <div>
                                    <div class="btn-group" data-toggle="buttons">
                                        @php
                                            $level = old('pterodactyl:auth:2fa_required', config('pterodactyl.auth.2fa_required'));
                                        @endphp
                                        <label class="btn btn-primary @if ($level == 0) active @endif">
                                            <input type="radio" name="pterodactyl:auth:2fa_required" autocomplete="off" value="0" @if ($level == 0) checked @endif> Not Required
                                        </label>
                                        <label class="btn btn-primary @if ($level == 1) active @endif">
                                            <input type="radio" name="pterodactyl:auth:2fa_required" autocomplete="off" value="1" @if ($level == 1) checked @endif> Admin Only
                                        </label>
                                        <label class="btn btn-primary @if ($level == 2) active @endif">
                                            <input type="radio" name="pterodactyl:auth:2fa_required" autocomplete="off" value="2" @if ($level == 2) checked @endif> All Users
                                        </label>
                                    </div>
                                    <p class="text-muted"><small>If enabled, any account falling into the selected grouping will be required to have 2-Factor authentication enabled to use the Panel.</small></p>
                                </div>
                            </div>
                            <div class="form-group col-md-4">
                                <label class="control-label">Default Language</label>
                                <div>
                                    <select name="app:locale" class="form-control">
                                        @foreach($languages as $key => $value)
                                            <option value="{{ $key }}" @if(config('app.locale') === $key) selected @endif>{{ $value }}</option>
                                        @endforeach
                                    </select>
                                    <p class="text-muted"><small>The default language to use when rendering UI components.</small></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="box-footer">
                        {!! csrf_field() !!}
                        <button type="submit" name="_method" value="PATCH" class="btn btn-sm btn-primary pull-right">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @php
        $customLogo = app(\Pterodactyl\Services\Nodexa\LogoService::class)->url();
    @endphp
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title"><i class="fa fa-picture-o"></i> Logo</h3>
        </div>
        <div class="box-body">
            @if($errors->has('logo'))
                <div class="alert alert-danger">{{ $errors->first('logo') }}</div>
            @endif
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:18px">
                <div style="display:flex;align-items:center;justify-content:center;width:110px;height:76px;border:1px solid var(--nx-border,rgba(128,128,128,.35));border-radius:12px;padding:8px">
                    @if($customLogo)
                        <img src="{{ $customLogo }}" alt="Nuværende logo" style="max-width:100%;max-height:100%;object-fit:contain">
                    @else
                        <span class="nodexa-brand-mark">N</span>
                    @endif
                </div>
                <div>
                    <strong>{{ $customLogo ? 'Brugerdefineret logo' : 'Standard-logo' }}</strong>
                    <p class="text-muted" style="margin:5px 0">Vises i adminpanelet, serverpanelet, login og på hjemmesiden. Favicon ændres ikke.</p>
                </div>
            </div>
            @if(auth()->user()->root_admin || auth()->user()->hasPermission('settings.manage'))
                <form method="POST" action="{{ route('admin.settings.logo.update') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="form-group">
                        <label for="nodexa-logo-file">Upload nyt logo</label>
                        <input id="nodexa-logo-file" class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp" required>
                        <p class="help-block">PNG, JPG eller WebP. Maks. 2 MB og 2048 × 2048 pixels. Transparent PNG anbefales.</p>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fa fa-upload"></i> Gem logo</button>
                </form>
                @if($customLogo)
                    <form method="POST" action="{{ route('admin.settings.logo.reset') }}" style="margin-top:12px">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-default"><i class="fa fa-undo"></i> Gendan standard-logo</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
    @php
        $customFavicon = app(\Pterodactyl\Services\Nodexa\FaviconService::class)->url();
    @endphp
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title"><i class="fa fa-picture-o"></i> Favicon</h3>
        </div>
        <div class="box-body">
            @if($errors->has('favicon'))
                <div class="alert alert-danger">{{ $errors->first('favicon') }}</div>
            @endif
            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:18px">
                <img src="{{ $customFavicon ?: asset('favicons/favicon-32x32.png') }}" alt="Nuværende favicon" width="64" height="64" style="object-fit:contain;border:1px solid var(--nx-border,rgba(128,128,128,.35));border-radius:12px;padding:8px">
                <div>
                    <strong>{{ $customFavicon ? 'Brugerdefineret favicon' : 'Standard-favicon' }}</strong>
                    <p class="text-muted" style="margin:5px 0">Vises i browserfaner på adminpanelet, kontrolpanelet og hjemmesiden.</p>
                </div>
            </div>
            @if(auth()->user()->root_admin || auth()->user()->hasPermission('settings.manage'))
                <form method="POST" action="{{ route('admin.settings.favicon.update') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="form-group">
                        <label for="nodexa-favicon-file">Upload nyt favicon</label>
                        <input id="nodexa-favicon-file" class="form-control" type="file" name="favicon" accept="image/png,image/jpeg,image/webp" required>
                        <p class="help-block">PNG, JPG eller WebP. Maks. 512 KB og 512 × 512 pixels. Et kvadratisk PNG på 64 × 64 anbefales.</p>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fa fa-upload"></i> Gem favicon</button>
                </form>
                @if($customFavicon)
                    <form method="POST" action="{{ route('admin.settings.favicon.reset') }}" style="margin-top:12px">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-default"><i class="fa fa-undo"></i> Gendan standard-favicon</button>
                    </form>
                @endif
            @endif
        </div>
    </div>
@endsection
