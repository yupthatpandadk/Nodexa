@extends('layouts.admin')
@section('title', 'Discord Giveaways')
@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    use Pterodactyl\Services\Nodexa\Discord\DiscordGiveaways;
    $running = $giveaways->where('status', 'running')->count();
@endphp

<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.discord') }}">Discord Bot</a><i class="fa fa-angle-right"></i><span>Giveaways</span></div>
            <h1>Giveaways</h1>
            <p>Start en giveaway i Discord. Medlemmer trykker på Deltag, og vinderne trækkes automatisk, når tiden er gået.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="nx-st-alert nx-st-alert--good"><i class="fa fa-check-circle"></i><p><strong>{{ session('success') }}</strong></p></div>
    @endif
    @if($errors->any())
        <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-circle"></i><p>{{ $errors->first() }}</p></div>
    @endif
    @if(!$ready)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-database"></i><p><strong>Databaseopdatering mangler.</strong> Kør Nodexas opdatering eller <code>php artisan migrate --force</code>.</p></div>
    @elseif(!$botReady)
        <div class="nx-st-alert nx-st-alert--warn"><i class="fa fa-plug"></i><p>Sæt botten op under <a href="{{ route('admin.discord') }}">Discord Bot</a> først.</p></div>
    @endif

    <div class="nx-db-kpis">
        <div class="nx-db-kpi"><i class="fa fa-gift"></i><span><small>Kører nu</small><strong>{{ $running }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-users"></i><span><small>Deltagelser i alt</small><strong>{{ $giveaways->sum('entries') }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-trophy"></i><span><small>Vindere i alt</small><strong>{{ $winners->flatten()->count() }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <div class="nx-st-stack">
            <section class="nx-st-card">
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-list"></i></span>
                    <div><h2>Giveaways</h2><p>De seneste 50.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-mg-scroll">
                        <table class="nx-mg-table">
                            <thead><tr><th>Præmie</th><th>Status</th><th>Deltagere</th><th>Vindere</th><th></th></tr></thead>
                            <tbody>
                            @forelse($giveaways as $g)
                                @php $won = $winners->get($g->id, collect()); @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $g->prize }}</strong>
                                        @if($g->credit_cents > 0)<br><small>+ {{ DiscordGiveaways::money((int) $g->credit_cents) }} i Wallet</small>@endif
                                        <br><small>{{ DiscordGiveaways::REQUIREMENTS[$g->requirement] ?? '' }} · {{ $g->winners }} vinder(e)</small>
                                    </td>
                                    <td>
                                        @if($g->status === 'running')
                                            <span class="nx-mg-pill nx-mg-pill--good">Kører</span><br><small>Slutter {{ \Carbon\Carbon::parse($g->ends_at)->format('d.m.Y H:i') }}</small>
                                        @elseif($g->status === 'ended')
                                            <span class="nx-mg-pill nx-mg-pill--mute">Afsluttet</span><br><small>{{ \Carbon\Carbon::parse($g->ended_at)->format('d.m.Y H:i') }}</small>
                                        @else
                                            <span class="nx-mg-pill nx-mg-pill--warn">Aflyst</span>
                                        @endif
                                    </td>
                                    <td>{{ $g->entries }}</td>
                                    <td>
                                        @forelse($won as $w)
                                            <div><strong>{{ $w->username ?: $w->discord_id }}</strong>@if($w->email)<br><small>{{ $w->email }}</small>@endif @if($w->credited_at)<small> · udbetalt</small>@endif</div>
                                        @empty
                                            –
                                        @endforelse
                                    </td>
                                    <td style="white-space:nowrap">
                                        @if($g->status === 'running')
                                            <form method="POST" action="{{ route('admin.discord.giveaways.end', $g->id) }}" style="display:inline" onsubmit="return confirm('Afslut nu og træk vindere?')">@csrf<button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-flag-checkered"></i> Afslut nu</button></form>
                                            <form method="POST" action="{{ route('admin.discord.giveaways.cancel', $g->id) }}" style="display:inline" onsubmit="return confirm('Aflys giveawayen uden vindere?')">@csrf<button class="nx-st-btn nx-st-btn--sm nx-st-btn--ghost"><i class="fa fa-times"></i> Aflys</button></form>
                                        @elseif($g->status === 'ended')
                                            <form method="POST" action="{{ route('admin.discord.giveaways.reroll', $g->id) }}" style="display:inline" onsubmit="return confirm('Træk én ny vinder blandt de øvrige deltagere?')">@csrf<button class="nx-st-btn nx-st-btn--sm"><i class="fa fa-refresh"></i> Træk ny vinder</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5">Ingen giveaways endnu.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </div>

        <div class="nx-st-stack">
            <form method="POST" action="{{ route('admin.discord.giveaways.store') }}" class="nx-st-card">
                @csrf
                <div class="nx-st-card-head">
                    <span class="nx-st-card-icon"><i class="fa fa-gift"></i></span>
                    <div><h2>Ny giveaway</h2><p>Sendes straks til kanalen.</p></div>
                </div>
                <div class="nx-st-card-body">
                    <div class="nx-st-field">
                        <label for="gw-prize">Præmie</label>
                        <input id="gw-prize" name="prize" value="{{ old('prize') }}" maxlength="200" required placeholder="1 måneds gratis FiveM-server">
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="gw-desc">Beskrivelse <span class="nx-st-opt">valgfri</span></label>
                        <textarea id="gw-desc" name="description" rows="3" maxlength="1500" placeholder="Fejr 1000 medlemmer med os!">{{ old('description') }}</textarea>
                    </div>
                    <div class="nx-st-grid" style="margin-top:14px">
                        <div class="nx-st-field">
                            <label for="gw-credit">Wallet-kredit pr. vinder <span class="nx-st-opt">valgfri</span></label>
                            <input id="gw-credit" type="number" name="credit" value="{{ old('credit', 0) }}" min="0" max="100000" step="0.01">
                        </div>
                        <div class="nx-st-field">
                            <label for="gw-winners">Antal vindere</label>
                            <input id="gw-winners" type="number" name="winners" value="{{ old('winners', 1) }}" min="1" max="50" required>
                        </div>
                        <div class="nx-st-field">
                            <label for="gw-duration">Varighed</label>
                            <input id="gw-duration" type="number" name="duration" value="{{ old('duration', 24) }}" min="1" max="43200" required>
                        </div>
                        <div class="nx-st-field">
                            <label for="gw-unit">&nbsp;</label>
                            <select id="gw-unit" name="unit">
                                @foreach(['minutes' => 'Minutter', 'hours' => 'Timer', 'days' => 'Dage'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('unit', 'hours') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="gw-req">Hvem kan deltage?</label>
                        <select id="gw-req" name="requirement">
                            @foreach(DiscordGiveaways::REQUIREMENTS as $value => $label)
                                <option value="{{ $value }}" @selected(old('requirement', 'linked') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="nx-st-hint">Med forbundet konto bliver Wallet-kredit udbetalt automatisk, og det er sværere at deltage med flere konti.</p>
                    </div>
                    <div class="nx-st-field" style="margin-top:14px">
                        <label for="gw-channel">Kanal-id</label>
                        <input id="gw-channel" name="channel_id" value="{{ old('channel_id', $defaultChannel) }}" inputmode="numeric" placeholder="Fx din #giveaways-kanal">
                        <p class="nx-st-hint">Huskes til næste gang. Botten skal kunne se og skrive i kanalen.</p>
                    </div>
                </div>
                <div class="nx-st-card-foot">
                    <span></span>
                    <button type="submit" class="nx-st-btn nx-st-btn--primary" @disabled(!$botReady || !$ready)><i class="fa fa-paper-plane"></i> Start giveaway</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
