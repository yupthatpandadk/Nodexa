@extends('layouts.admin')

@section('title', 'Regnskab')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@include('partials.admin.support-assets')
@php
    $money = fn ($v) => number_format((float) $v, 2, ',', '.');
    $r = $report;
    $max = max(1, collect($r['months'])->max(fn ($m) => max(0, $m['total'])));
    $range = $preset === 'custom' ? $from->locale('da')->isoFormat('MMM YYYY') . ' – ' . $to->locale('da')->isoFormat('MMM YYYY') : $presets[$preset][0];
    $query = $preset === 'custom' ? ['from' => $from->format('Y-m'), 'to' => $to->format('Y-m')] : ['period' => $preset];
@endphp
<style>
    .nx-ac-filter { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
    .nx-ac-filter a.is-active { border-color:#f97316; color:#fff; }
    .nx-ac-filter form { display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin-left:auto; }
    .nx-ac-filter input[type=month] { width:150px; background:#111114; color:#e5e7eb; border:1px solid rgba(255,255,255,.12); border-radius:8px; padding:6px 8px; color-scheme:dark; }
    .nx-ac-bars { display:grid; grid-auto-flow:column; grid-auto-columns:minmax(18px,1fr); gap:6px; align-items:end; height:150px; padding-top:8px; }
    .nx-ac-bar { display:flex; flex-direction:column; align-items:center; gap:4px; height:100%; justify-content:flex-end; min-width:0; }
    .nx-ac-bar span { width:100%; max-width:46px; border-radius:6px 6px 2px 2px; background:linear-gradient(180deg,#fb923c,#ea580c); min-height:2px; }
    .nx-ac-bar small { font-size:10px; color:#8b8b95; white-space:nowrap; }
    .nx-ac-vat { display:grid; gap:8px; }
    .nx-ac-vat div { display:flex; justify-content:space-between; gap:12px; }
    .nx-ac-vat .is-total { border-top:1px solid rgba(255,255,255,.1); padding-top:8px; font-weight:700; }
    .nx-ac-neg { color:#f87171; }
</style>
<div class="nx-st nx-db nx-mg nx-sp">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><span>Regnskab</span></div>
            <h1>Regnskab</h1>
            <p>Omsætning, moms og abonnementer · {{ $range }}. Beløb er i DKK inkl. moms.</p>
        </div>
        <a class="nx-st-btn nx-st-btn--primary" href="{{ route('admin.accounting.export', $query) }}"><i class="fa fa-download"></i> Eksportér CSV</a>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-body nx-ac-filter">
            @foreach($presets as $key => [$label])
                <a href="{{ route('admin.accounting', ['period' => $key]) }}" @class(['nx-st-btn', 'nx-st-btn--sm', 'is-active' => $preset === $key])>{{ $label }}</a>
            @endforeach
            <form method="GET" action="{{ route('admin.accounting') }}">
                <label class="sr-only" for="ac-from">Fra</label><input id="ac-from" type="month" name="from" value="{{ $from->format('Y-m') }}" required>
                <span>–</span>
                <label class="sr-only" for="ac-to">Til</label><input id="ac-to" type="month" name="to" value="{{ $to->format('Y-m') }}" required>
                <button class="nx-st-btn nx-st-btn--sm">Vis</button>
            </form>
        </div>
    </section>

    <div class="nx-sp-kpis">
        <div class="nx-db-kpi"><i class="fa fa-line-chart"></i><span><small>Omsætning i perioden</small><strong>{{ $money($r['total']) }}</strong></span></div>
        <div class="nx-db-kpi"><i class="fa fa-percent"></i><span><small>Salgsmoms at betale</small><strong>{{ $money($r['vat']) }}</strong></span></div>
        <div @class(['nx-db-kpi', 'nx-sp-kpi--bad' => $r['outstanding']['overdue_count'] > 0])><i class="fa fa-hourglass-half"></i><span><small>Udestående nu ({{ $r['outstanding']['count'] }})</small><strong>{{ $money($r['outstanding']['total']) }}</strong></span></div>
        <div class="nx-db-kpi nx-sp-kpi--good"><i class="fa fa-refresh"></i><span><small>MRR · {{ $r['mrr']['active'] }} aktive</small><strong>{{ $money($r['mrr']['mrr']) }}</strong></span></div>
    </div>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-bar-chart"></i></span><div><h2>Omsætning pr. måned</h2><p>Betalte fakturaer og ordrer minus kreditnotaer.</p></div></div>
            <div class="nx-st-card-body">
                <div class="nx-ac-bars" role="img" aria-label="Omsætning pr. måned">
                    @foreach($r['months'] as $m)
                        <div class="nx-ac-bar" title="{{ ucfirst($m['label']) }}: {{ $money($m['total']) }} DKK"><span style="height:{{ max(1, round(max(0, $m['total']) / $max * 100)) }}%"></span><small>{{ \Illuminate\Support\Str::limit(ucfirst($m['label']), 3, '') }}</small></div>
                    @endforeach
                </div>
            </div>
        </section>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-percent"></i></span><div><h2>Momsangivelse</h2><p>Tallene til SKAT for {{ strtolower($range) }}.</p></div></div>
            <div class="nx-st-card-body nx-ac-vat">
                <div><span>Salg inkl. moms</span><strong>{{ $money($r['sales']) }}</strong></div>
                <div><span>Kreditnotaer inkl. moms</span><strong class="{{ $r['credits'] < 0 ? 'nx-ac-neg' : '' }}">{{ $money($r['credits']) }}</strong></div>
                <div><span>Omsætning uden moms</span><strong>{{ $money($r['net']) }}</strong></div>
                <div><span>Salgsmoms af salg</span><strong>{{ $money($r['sales_vat']) }}</strong></div>
                <div><span>Moms af kreditnotaer</span><strong class="{{ $r['credits_vat'] < 0 ? 'nx-ac-neg' : '' }}">{{ $money($r['credits_vat']) }}</strong></div>
                <div class="is-total"><span>Salgsmoms i alt</span><strong>{{ $money($r['vat']) }} DKK</strong></div>
                <p class="nx-st-hint">Købsmoms (dine udgifter) er ikke med. Træk den fra i dit regnskabsprogram.</p>
            </div>
        </section>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-table"></i></span><div><h2>Måned for måned</h2><p>{{ $r['count'] }} bilag i perioden.</p></div></div>
        <div class="nx-st-card-body">
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <thead><tr><th>Måned</th><th>Fakturaer</th><th>Ordrer</th><th>Kreditnotaer</th><th>Omsætning</th><th>Moms</th><th>Uden moms</th><th>Nye abon.</th><th>Opsagte</th></tr></thead>
                <tbody>
                @foreach($r['months'] as $m)
                    <tr>
                        <td><strong>{{ ucfirst($m['label']) }}</strong></td>
                        <td style="white-space:nowrap">{{ $money($m['invoices']) }}</td>
                        <td style="white-space:nowrap">{{ $money($m['orders']) }}</td>
                        <td style="white-space:nowrap" class="{{ $m['credits'] < 0 ? 'nx-ac-neg' : '' }}">{{ $money($m['credits']) }}</td>
                        <td style="white-space:nowrap"><strong>{{ $money($m['total']) }}</strong></td>
                        <td style="white-space:nowrap">{{ $money($m['vat']) }}</td>
                        <td style="white-space:nowrap">{{ $money($m['total'] - $m['vat']) }}</td>
                        <td>{{ $m['new'] }}</td>
                        <td>{{ $m['cancelled'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    </section>

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-credit-card"></i></span><div><h2>Betalingsmetoder</h2><p>Hvordan kunderne betalte i perioden.</p></div></div>
            <div class="nx-st-card-body nx-ac-vat">
                @forelse($r['methods'] as $method => $sum)
                    <div><span>{{ \Pterodactyl\Services\Nodexa\AccountingReportService::METHOD_LABELS[$method] ?? $method }}</span><strong>{{ $money($sum) }}</strong></div>
                @empty
                    <div class="nx-st-empty"><i class="fa fa-credit-card"></i>Ingen betalinger i perioden.</div>
                @endforelse
            </div>
        </section>
        <section class="nx-st-card">
            <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-refresh"></i></span><div><h2>Abonnementer nu</h2><p>Løbende omsætning.</p></div></div>
            <div class="nx-st-card-body nx-ac-vat">
                <div><span>MRR (pr. måned)</span><strong>{{ $money($r['mrr']['mrr']) }}</strong></div>
                <div><span>ARR (pr. år)</span><strong>{{ $money($r['mrr']['arr']) }}</strong></div>
                <div><span>Aktive abonnementer</span><strong>{{ $r['mrr']['active'] }}</strong></div>
                <div><span>Opsagt, kører til periodens udløb</span><strong>{{ $r['mrr']['ending'] }}</strong></div>
                <div><span>Forfaldne fakturaer</span><strong class="{{ $r['outstanding']['overdue_count'] ? 'nx-ac-neg' : '' }}">{{ $r['outstanding']['overdue_count'] }} · {{ $money($r['outstanding']['overdue_total']) }}</strong></div>
            </div>
        </section>
    </div>

    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa fa-list"></i></span><div><h2>Seneste bilag</h2><p>De nyeste 50. Hele perioden ligger i CSV-eksporten.</p></div></div>
        <div class="nx-st-card-body">
            @if(empty($entries))
                <div class="nx-st-empty"><i class="fa fa-list"></i>Ingen bilag i perioden.</div>
            @else
            <div style="overflow-x:auto"><table class="nx-mg-table">
                <thead><tr><th>Dato</th><th>Bilag</th><th>Kunde</th><th>Beløb</th><th>Moms</th><th>Betaling</th></tr></thead>
                <tbody>
                @foreach($entries as $e)
                    <tr>
                        <td style="white-space:nowrap">{{ \Carbon\Carbon::parse($e['date'])->format('d.m.Y') }}</td>
                        <td><strong>{{ $e['number'] }}</strong><br><small>{{ $e['type'] }}</small></td>
                        <td>{{ $e['customer'] }}<br><small>{{ $e['email'] }}</small></td>
                        <td style="white-space:nowrap" class="{{ $e['total'] < 0 ? 'nx-ac-neg' : '' }}">{{ $money($e['total']) }} {{ $e['currency'] }}</td>
                        <td style="white-space:nowrap">{{ $money($e['vat']) }}</td>
                        <td>{{ \Pterodactyl\Services\Nodexa\AccountingReportService::METHOD_LABELS[$e['method']] ?? (\Pterodactyl\Services\Nodexa\CreditNoteService::METHODS[$e['method']] ?? $e['method']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            @endif
        </div>
    </section>
</div>
@endsection
