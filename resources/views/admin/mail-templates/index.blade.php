@extends('layouts.admin')

@section('title', 'Mailskabeloner')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.mail') }}">Mail</a><i class="fa fa-angle-right"></i><span>Mailskabeloner</span></div>
            <h1>Mailskabeloner</h1>
            <p>Skriv dine egne tekster til de mails, kunderne får automatisk. Felter du lader stå tomme, bruger standardteksten.</p>
        </div>
        <a class="nx-st-btn" href="{{ route('admin.mail') }}"><i class="fa fa-envelope"></i> Mail Center</a>
    </div>
    @foreach($groups as $group => $templates)
    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-envelope-o"></i></span><div><h2>{{ $group }}</h2></div></div>
        <div class="nx-st-card-body">
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <tbody>
                @foreach($templates as $key => $t)
                    <tr>
                        <td><a href="{{ route('admin.mail.templates.edit', $key) }}"><strong>{{ $t['label'] }}</strong></a><br><small>{{ $t['description'] }}</small></td>
                        <td style="white-space:nowrap">
                            @if(!$t['enabled'])<span class="nx-mg-pill nx-mg-pill--bad">Slået fra</span>
                            @elseif($t['customised'])<span class="nx-mg-pill nx-mg-pill--good">Egen tekst</span>
                            @else<span class="nx-mg-pill">Standard</span>@endif
                        </td>
                        <td style="text-align:right"><a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.mail.templates.edit', $key) }}"><i class="fa fa-pencil"></i> Redigér</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    </section>
    @endforeach
</div>
@endsection
