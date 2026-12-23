@extends('layouts.admin')

@section('title', 'Panel-backups')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
<style>
    .nx-bk-table { width:100%; border-collapse:collapse; }
    .nx-bk-table th, .nx-bk-table td { padding:10px 8px; text-align:left; border-top:1px solid rgba(255,255,255,.08); vertical-align:middle; }
    .nx-bk-table th { border-top:0; font-size:12px; text-transform:uppercase; letter-spacing:.04em; opacity:.7; }
    .nx-bk-table td.act { text-align:right; white-space:nowrap; }
    .nx-bk-table td.act form { display:inline; }
    .nx-bk-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px; }
    .nx-bk-grid label { display:block; font-size:13px; margin-bottom:4px; }
    .nx-bk-grid input, .nx-bk-grid select { width:100%; }
    .nx-bk-chk { display:flex; gap:8px; align-items:center; cursor:pointer; margin:4px 0 14px; }
    .nx-bk-sub { margin:20px 0 10px; font-size:15px; }
    @media (max-width: 700px) { .nx-bk-table .hide-sm { display:none; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Panel-backups</span></div>
            <h1>Panel-backups</h1>
            <p>Backup af panelets database: kunder, fakturaer, abonnementer og indstillinger. Spillerservernes filer har deres egne backups.</p>
        </div>
        <form method="POST" action="{{ route('admin.backups.create') }}" onsubmit="if (this.dataset.ok) return true; this.dataset.ok = 1; this.querySelector('button').disabled = true; return true;">@csrf<button class="nx-st-btn nx-st-btn--primary"><i class="fa fa-database"></i> Lav backup nu</button></form>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-history"></i></span><div>
            <h2>Backups på serveren</h2>
            <p>
                @if($settings['enabled'])Natlig backup kl. {{ sprintf('%02d', $settings['hour']) }}:07 · @else<strong>Natlig backup er slået fra</strong> · @endif
                Der laves også en backup før hver opdatering · gemmes i {{ $settings['keep_days'] }} dage (de {{ $settings['keep_min'] }} nyeste beholdes altid)
                @if($last && !empty($last['at'])) · sidste {{ \Carbon\Carbon::parse($last['at'])->format('d.m.Y H:i') }}@endif
            </p>
        </div></div>
        <div class="nx-st-card-body">
            @if($last && ($last['offsite'] ?? null) && $last['offsite'] !== 'ok')
                <div class="alert alert-warning">Sidste offsite-upload fejlede: {{ $last['offsite'] }}</div>
            @endif
            @if(!$backups)
                <p>Der er ingen backups endnu. Klik "Lav backup nu" for at lave den første.</p>
            @else
                <table class="nx-bk-table">
                    <thead><tr><th>Tidspunkt</th><th class="hide-sm">Type</th><th>Størrelse</th><th></th></tr></thead>
                    <tbody>
                    @foreach($backups as $b)
                        <tr>
                            <td>{{ $b['created_at']->format('d.m.Y H:i') }}<br><small class="hide-sm" style="opacity:.6">{{ $b['name'] }}</small></td>
                            <td class="hide-sm"><span class="nx-mg-pill">{{ \Pterodactyl\Services\Nodexa\PanelBackupService::REASONS[$b['reason']] }}</span></td>
                            <td>{{ $b['size'] >= 1048576 ? number_format($b['size'] / 1048576, 1, ',', '.') . ' MB' : number_format(max(1, $b['size'] / 1024), 0, ',', '.') . ' KB' }}</td>
                            <td class="act">
                                <a class="nx-st-btn nx-st-btn--sm" href="{{ route('admin.backups.download', $b['name']) }}" aria-label="Hent {{ $b['name'] }}"><i class="fa fa-download"></i> Hent</a>
                                <form method="POST" action="{{ route('admin.backups.delete', $b['name']) }}" onsubmit="if (this.dataset.ok) return true; if (!window.confirm('Slet denne backup?')) return false; this.dataset.ok = 1; return true;">@csrf @method('DELETE')<button class="nx-st-btn nx-st-btn--sm" aria-label="Slet {{ $b['name'] }}"><i class="fa fa-trash-o"></i></button></form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </section>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-cog"></i></span><div><h2>Indstillinger</h2><p>En backup på samme server hjælper ikke, hvis serveren går tabt. Slå offsite til for også at gemme backups i en S3-bucket et andet sted.</p></div></div>
        <div class="nx-st-card-body">
            <form method="POST" action="{{ route('admin.backups.settings') }}">
                @csrf
                <label class="nx-bk-chk"><input type="checkbox" name="enabled" value="1" @checked($settings['enabled'])> Lav en backup hver nat</label>
                <div class="nx-bk-grid">
                    <div><label for="bk-hour">Tidspunkt</label><select id="bk-hour" name="hour">@for($h = 0; $h < 24; $h++)<option value="{{ $h }}" @selected($settings['hour'] === $h)>{{ sprintf('%02d', $h) }}:07</option>@endfor</select></div>
                    <div><label for="bk-days">Gem backups i (dage)</label><input id="bk-days" name="keep_days" type="number" min="1" max="365" value="{{ $settings['keep_days'] }}"></div>
                    <div><label for="bk-min">Behold altid de nyeste</label><input id="bk-min" name="keep_min" type="number" min="1" max="50" value="{{ $settings['keep_min'] }}"></div>
                </div>

                <h3 class="nx-bk-sub">Offsite (S3-kompatibel)</h3>
                <label class="nx-bk-chk"><input type="checkbox" name="offsite" value="1" @checked($settings['offsite'])> Upload hver backup til en bucket @if($offsiteReady)<span class="nx-mg-pill nx-mg-pill--good">Aktiv</span>@endif</label>
                <div class="nx-bk-grid">
                    <div><label for="bk-ep">Endpoint</label><input id="bk-ep" name="s3_endpoint" type="url" placeholder="Tom for AWS, fx https://s3.eu-central-003.backblazeb2.com" value="{{ $settings['s3_endpoint'] }}"></div>
                    <div><label for="bk-region">Region</label><input id="bk-region" name="s3_region" placeholder="auto" value="{{ $settings['s3_region'] }}"></div>
                    <div><label for="bk-bucket">Bucket</label><input id="bk-bucket" name="s3_bucket" value="{{ $settings['s3_bucket'] }}"></div>
                    <div><label for="bk-prefix">Mappe i bucket</label><input id="bk-prefix" name="s3_prefix" value="{{ $settings['s3_prefix'] }}"></div>
                    <div><label for="bk-key">Access key</label><input id="bk-key" name="s3_key" autocomplete="off" value="{{ $settings['s3_key'] }}"></div>
                    <div><label for="bk-secret">Secret key</label><input id="bk-secret" name="s3_secret" type="password" autocomplete="new-password" placeholder="{{ $settings['s3_secret'] !== '' ? 'Gemt · lad stå tom for at beholde' : '' }}"></div>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
                    <button class="nx-st-btn nx-st-btn--primary" name="action" value="save"><i class="fa fa-check"></i> Gem</button>
                    <button class="nx-st-btn" name="action" value="test"><i class="fa fa-plug"></i> Gem og test bucket</button>
                </div>
            </form>
        </div>
    </section>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-life-ring"></i></span><div><h2>Gendan en backup</h2><p>Gendannelse overskriver hele databasen, så det gøres på serveren.</p></div></div>
        <div class="nx-st-card-body">
<pre style="white-space:pre-wrap">cd /var/www/pterodactyl
php artisan down
gunzip -c storage/app/panel-backups/FILNAVN.sql.gz | mysql -u BRUGER -p DATABASE
php artisan up</pre>
            <p style="margin-top:8px">Brug databasenavn og bruger fra <code>.env</code>. Læs mere i <a href="{{ route('admin.docs', '17-backups') }}">dokumentationen</a>.</p>
        </div>
    </section>
</div>
@endsection
