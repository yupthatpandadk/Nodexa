@extends('store.layout')
@section('title','Driftsstatus')
@section('description','Live status for hjemmeside, kontrolpanel, game nodes, SFTP og database, med oppetid for de sidste 90 dage.')

@php
    $brand = \Pterodactyl\Services\Nodexa\InvoiceSettings::get('company');
    $incLabel = ['investigating' => 'Undersøges', 'identified' => 'Årsag fundet', 'monitoring' => 'Overvåges', 'resolved' => 'Løst'];
    $sevLabel = ['info' => 'Information', 'minor' => 'Mindre', 'major' => 'Større', 'critical' => 'Kritisk', 'maintenance' => 'Vedligehold'];
    $levelText = ['none' => 'Ingen data', 'operational' => 'Ingen nedetid', 'degraded' => 'Langsom i perioder', 'partial_outage' => 'Kortvarig nedetid', 'major_outage' => 'Nedetid'];
    $dt = fn ($v) => $v ? \Carbon\Carbon::parse($v)->locale('da')->isoFormat('D. MMM YYYY [kl.] HH:mm') : '';
    $duration = function ($start, $end) {
        if (!$start || !$end) return null;
        $m = max(1, (int) \Carbon\Carbon::parse($start)->diffInMinutes(\Carbon\Carbon::parse($end)));
        return $m < 60 ? $m . ' min.' : floor($m / 60) . ' t. ' . ($m % 60 ? $m % 60 . ' min.' : '');
    };
@endphp

@push('styles')
<style>
.sp{--sp-bg:#0a0d12;--sp-card:#10151d;--sp-line:#1d2531;--sp-text:#e8edf4;--sp-dim:#8b97a8;--sp-ok:#22c55e;--sp-slow:#eab308;--sp-part:#f97316;--sp-down:#ef4444;--sp-mnt:#3b82f6;--sp-none:#232b37;color:var(--sp-text);padding:56px 0 90px}
.sp-wrap{max-width:880px;margin:0 auto;padding:0 20px}
.sp-top{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:22px}
.sp-top h1{margin:0;font-size:clamp(28px,4vw,38px);letter-spacing:-.02em}
.sp-top p{margin:6px 0 0;color:var(--sp-dim);font-size:14px}
.sp-updated{color:var(--sp-dim);font-size:12px;display:flex;align-items:center;gap:8px}
.sp-live{width:8px;height:8px;border-radius:50%;background:var(--sp-ok);box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:sp-pulse 2s infinite}
@keyframes sp-pulse{0%{box-shadow:0 0 0 0 rgba(34,197,94,.55)}70%{box-shadow:0 0 0 8px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
@media (prefers-reduced-motion:reduce){.sp-live{animation:none}}
.sp-banner{display:flex;align-items:center;gap:14px;padding:20px 22px;border-radius:14px;font-weight:700;font-size:18px;color:#fff;margin-bottom:28px}
.sp-banner svg{flex:0 0 28px}
.sp-banner small{display:block;font-weight:500;font-size:13px;opacity:.9;margin-top:2px}
.sp-banner--operational{background:linear-gradient(135deg,#15803d,#16a34a)}
.sp-banner--degraded{background:linear-gradient(135deg,#a16207,#ca8a04)}
.sp-banner--partial_outage{background:linear-gradient(135deg,#c2410c,#ea580c)}
.sp-banner--major_outage{background:linear-gradient(135deg,#b91c1c,#dc2626)}
.sp-banner--maintenance{background:linear-gradient(135deg,#1d4ed8,#2563eb)}
.sp-h2{font-size:13px;text-transform:uppercase;letter-spacing:.08em;color:var(--sp-dim);margin:34px 0 12px;font-weight:700}
.sp-card{background:var(--sp-card);border:1px solid var(--sp-line);border-radius:14px}
.sp-comp{padding:18px 20px}
.sp-comp + .sp-comp{border-top:1px solid var(--sp-line)}
.sp-comp-head{display:flex;justify-content:space-between;align-items:center;gap:12px}
.sp-comp-name{font-weight:650;font-size:15px}
.sp-comp-name small{display:block;color:var(--sp-dim);font-weight:400;font-size:12.5px;margin-top:2px}
.sp-state{display:inline-flex;align-items:center;gap:7px;font-size:13px;font-weight:650;white-space:nowrap}
.sp-dot{width:9px;height:9px;border-radius:50%;flex:0 0 9px}
.sp-c-operational{color:var(--sp-ok)}.sp-c-degraded{color:var(--sp-slow)}.sp-c-partial_outage{color:var(--sp-part)}.sp-c-major_outage{color:var(--sp-down)}.sp-c-maintenance{color:var(--sp-mnt)}
.sp-b-operational{background:var(--sp-ok)}.sp-b-degraded{background:var(--sp-slow)}.sp-b-partial_outage{background:var(--sp-part)}.sp-b-major_outage{background:var(--sp-down)}.sp-b-maintenance{background:var(--sp-mnt)}.sp-b-none{background:var(--sp-none)}
.sp-bars{display:flex;gap:2px;height:34px;margin-top:14px;align-items:stretch}
.sp-bar{flex:1;border-radius:2px;position:relative;min-width:0;transition:opacity .15s}
.sp-bars:hover .sp-bar{opacity:.55}.sp-bars .sp-bar:hover{opacity:1}
.sp-bar:focus-visible{outline:2px solid #fff;outline-offset:1px}
.sp-tip{position:absolute;bottom:calc(100% + 8px);left:50%;transform:translateX(-50%);background:#0b0f15;border:1px solid var(--sp-line);border-radius:8px;padding:8px 10px;font-size:12px;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .12s;z-index:5;box-shadow:0 8px 24px rgba(0,0,0,.45)}
.sp-tip strong{display:block;margin-bottom:2px}
.sp-bar:hover .sp-tip,.sp-bar:focus .sp-tip{opacity:1}
.sp-bars .sp-bar:nth-child(-n+8) .sp-tip{left:0;transform:none}.sp-bars .sp-bar:nth-last-child(-n+8) .sp-tip{left:auto;right:0;transform:none}
.sp-axis{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:8px;font-size:12px;color:var(--sp-dim)}
.sp-axis > span:nth-child(2),.sp-axis > span:nth-child(4){flex:1;height:1px;background:var(--sp-line)}
.sp-axis .sp-from-30{display:none}
.sp-inc{padding:18px 20px}
.sp-inc + .sp-inc{border-top:1px solid var(--sp-line)}
.sp-inc h3{margin:0;font-size:16px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.sp-tag{font-size:11px;font-weight:700;padding:3px 8px;border-radius:999px;border:1px solid currentColor}
.sp-upd{margin-top:12px;display:grid;gap:12px}
.sp-upd div{border-left:2px solid var(--sp-line);padding-left:12px}
.sp-upd strong{font-size:13px}
.sp-upd p{margin:3px 0 0;color:#c7d0dc;font-size:14px;white-space:pre-line}
.sp-upd small{color:var(--sp-dim);font-size:12px}
.sp-day{padding:14px 20px}
.sp-day + .sp-day{border-top:1px solid var(--sp-line)}
.sp-day h4{margin:0;font-size:14px}
.sp-day p{margin:4px 0 0;color:var(--sp-dim);font-size:13px}
.sp-day a{color:var(--sp-text)}
.sp-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:12px;color:var(--sp-dim);margin-top:12px}
.sp-legend span{display:inline-flex;align-items:center;gap:6px}
.sp-legend i{width:10px;height:10px;border-radius:2px;display:inline-block}
.sp-foot{margin-top:34px;color:var(--sp-dim);font-size:12.5px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
.sp-foot a{color:var(--sp-text)}
@media (max-width:640px){.sp{padding-top:34px}.sp-bars{height:28px;gap:1px}.sp-bars .sp-bar:nth-child(-n+60){display:none}.sp-axis .sp-from-90{display:none}.sp-axis .sp-from-30{display:inline}}
.sp-sub{padding:20px 22px}
.sp-sub p{margin:0 0 14px;color:var(--sp-dim);font-size:14px}
.sp-sub-tabs{display:flex;gap:6px;margin-bottom:14px}
.sp-sub-tabs label{padding:7px 14px;border:1px solid var(--sp-line);border-radius:999px;font-size:13px;font-weight:600;cursor:pointer;color:var(--sp-dim)}
.sp-sub-tabs input{position:absolute;opacity:0;pointer-events:none}
.sp-sub-tabs input:checked+span{color:var(--sp-text)}
.sp-sub-tabs label:has(input:checked){border-color:var(--sp-text);color:var(--sp-text)}
.sp-sub-tabs label:has(input:focus-visible){outline:2px solid var(--sp-mnt);outline-offset:2px}
.sp-sub-row{display:flex;gap:10px;flex-wrap:wrap}
.sp-sub-row input{flex:1;min-width:220px;background:var(--sp-bg);border:1px solid var(--sp-line);border-radius:10px;color:var(--sp-text);padding:11px 13px;font-size:14px}
.sp-sub-row button,.sp-sub-un button{background:var(--sp-text);color:var(--sp-bg);border:0;border-radius:10px;padding:11px 18px;font-weight:700;cursor:pointer}
.sp-sub small{display:block;margin-top:10px;color:var(--sp-dim);font-size:12.5px}
.sp-sub [data-sub-pane][hidden]{display:none}
.sp-sub-msg{padding:10px 13px;border-radius:10px;margin-bottom:14px;font-size:13.5px}
.sp-sub-msg.ok{background:rgba(34,197,94,.12);color:#86efac}
.sp-sub-msg.err{background:rgba(239,68,68,.12);color:#fca5a5}
.sp-sub-hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
</style>
@endpush

@section('content')
<main class="sp">
<div class="sp-wrap">
    <div class="sp-top">
        <div>
            <h1>Driftsstatus</h1>
            <p>Status for {{ $brand }} lige nu og de sidste 90 dage.</p>
        </div>
        <div class="sp-updated" aria-live="polite"><span class="sp-live" aria-hidden="true"></span>@if($updatedAt)Opdateret {{ $updatedAt->locale('da')->diffForHumans() }}@else Opdateres automatisk @endif</div>
    </div>

    <div class="sp-banner sp-banner--{{ $overall }}" role="status">
        @if($overall === 'operational')
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m7.5 12.5 3 3 6-6.5"/></svg>
        @elseif($overall === 'maintenance')
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/></svg>
        @else
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4M12 17.5v.01"/></svg>
        @endif
        <div>{{ $headline }}@if($activeIncidents->isNotEmpty())<small>{{ $activeIncidents->count() }} aktiv{{ $activeIncidents->count() === 1 ? '' : 'e' }} hændelse{{ $activeIncidents->count() === 1 ? '' : 'r' }} – se nedenfor</small>@endif</div>
    </div>

    @if($activeIncidents->isNotEmpty() || $maintenance->isNotEmpty())
        <h2 class="sp-h2">{{ $activeIncidents->isNotEmpty() ? 'Aktive hændelser' : 'Vedligehold' }}</h2>
        <div class="sp-card">
            @foreach($activeIncidents->concat($maintenance) as $incident)
                @php $tone = $incident->severity === 'maintenance' ? 'maintenance' : (in_array($incident->severity, ['major', 'critical'], true) ? 'major_outage' : 'degraded'); @endphp
                <article class="sp-inc" id="incident-{{ $incident->id }}">
                    <h3><span class="sp-dot sp-b-{{ $tone }}" aria-hidden="true"></span>{{ $incident->title }} <span class="sp-tag sp-c-{{ $tone }}">{{ $sevLabel[$incident->severity] ?? $incident->severity }}</span></h3>
                    <div class="sp-upd">
                        @forelse($updates[$incident->id] ?? [] as $u)
                            <div><strong>{{ $incLabel[$u->status] ?? $u->status }}</strong><p>{{ $u->message }}</p><small>{{ $dt($u->created_at) }}</small></div>
                        @empty
                            <div><strong>{{ $incLabel[$incident->status] ?? $incident->status }}</strong><p>{{ $incident->message }}</p><small>{{ $dt($incident->started_at ?? $incident->created_at) }}</small></div>
                        @endforelse
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    <h2 class="sp-h2">Tjenester</h2>
    <div class="sp-card">
        @forelse($components as $c)
            <div class="sp-comp">
                <div class="sp-comp-head">
                    <div class="sp-comp-name">{{ $c->name }}@if($c->description)<small>{{ $c->description }}</small>@endif</div>
                    <span class="sp-state sp-c-{{ $c->status }}"><span class="sp-dot sp-b-{{ $c->status }}" aria-hidden="true"></span>{{ $labels[$c->status] ?? $c->status }}</span>
                </div>
                @if($c->uptime !== null || ($c->auto ?? false))
                    @include('store.partials.status-bars', ['item' => $c])
                @endif
            </div>
        @empty
            <div class="sp-comp"><p style="margin:0;color:var(--sp-dim)">Der er ingen tjenester at vise.</p></div>
        @endforelse
    </div>
    @if($nodes->isNotEmpty())
        <h2 class="sp-h2">Nodes</h2>
        <div class="sp-card">
            @foreach($nodes as $n)
                <div class="sp-comp">
                    <div class="sp-comp-head">
                        <div class="sp-comp-name">{{ $n->name }}<small>{{ trim(($n->location_long ?: $n->location) . ($n->response_ms !== null && $n->status === 'operational' ? ' · ' . $n->response_ms . ' ms' : '')) ?: 'Gameserver-node' }}@if($n->note) · {{ $n->note }}@endif</small></div>
                        <span class="sp-state sp-c-{{ $n->status }}"><span class="sp-dot sp-b-{{ $n->status }}" aria-hidden="true"></span>{{ $labels[$n->status] ?? $n->status }}</span>
                    </div>
                    @include('store.partials.status-bars', ['item' => $n, 'c' => $n])
                </div>
            @endforeach
        </div>
    @endif
    <div class="sp-legend" aria-hidden="true">
        <span><i class="sp-b-operational"></i>Ingen nedetid</span><span><i class="sp-b-degraded"></i>Langsom</span><span><i class="sp-b-partial_outage"></i>Kortvarig nedetid</span><span><i class="sp-b-major_outage"></i>Nedetid</span><span><i class="sp-b-none"></i>Ingen data</span>
    </div>

    <h2 class="sp-h2">Tidligere hændelser</h2>
    <div class="sp-card">
        @foreach($history as $day)
            <div class="sp-day">
                <h4>{{ $day['date']->locale('da')->isoFormat('dddd D. MMMM') }}</h4>
                @forelse($day['incidents'] as $i)
                    <p><a href="#past-{{ $i->id }}" onclick="document.getElementById('past-{{ $i->id }}').open = true">{{ $i->title }}</a> · løst {{ \Carbon\Carbon::parse($i->resolved_at)->format('H:i') }}@if($d = $duration($i->started_at, $i->resolved_at)) · varede {{ $d }}@endif</p>
                    <details id="past-{{ $i->id }}" style="margin-top:6px">
                        <summary style="cursor:pointer;color:var(--sp-dim);font-size:12.5px">Vis forløb</summary>
                        <div class="sp-upd">
                            @foreach($updates[$i->id] ?? [] as $u)
                                <div><strong>{{ $incLabel[$u->status] ?? $u->status }}</strong><p>{{ $u->message }}</p><small>{{ $dt($u->created_at) }}</small></div>
                            @endforeach
                        </div>
                    </details>
                @empty
                    <p>Ingen hændelser.</p>
                @endforelse
            </div>
        @endforeach
    </div>

    <h2 class="sp-h2" id="subscribe">Få besked</h2>
    <div class="sp-card sp-sub">
        @if(session('status_ok'))<div class="sp-sub-msg ok" role="status">{{ session('status_ok') }}</div>@endif
        @if(session('status_error'))<div class="sp-sub-msg err" role="alert">{{ session('status_error') }}</div>@endif
        @if(preg_match('/^[A-Za-z0-9]{48}$/', (string) request()->query('afmeld')))
            <form class="sp-sub-un" method="POST" action="{{ route('store.status.unsubscribe.confirm', request()->query('afmeld')) }}" style="margin-bottom:16px">
                @csrf
                <p>Vil du afmelde driftsbeskeder?</p>
                <button type="submit">Afmeld</button>
            </form>
        @endif
        <p>Få en besked, når der er nedetid eller planlagt vedligehold, og når det er løst.</p>
        @php $subType = old('type', 'email'); @endphp
        <form method="POST" action="{{ route('store.status.subscribe') }}">
            @csrf
            <div class="sp-sub-tabs" role="radiogroup" aria-label="Hvordan vil du have besked?">
                <label><input type="radio" name="type" value="email" @checked($subType === 'email')><span>E-mail</span></label>
                <label><input type="radio" name="type" value="discord" @checked($subType === 'discord')><span>Discord</span></label>
            </div>
            <div data-sub-pane="email" @if($subType !== 'email') hidden @endif>
                <div class="sp-sub-row">
                    <label for="sp-email" class="sp-sub-hp">E-mail</label>
                    <input id="sp-email" type="email" name="email" value="{{ old('email') }}" placeholder="din@email.dk" autocomplete="email" aria-label="E-mail">
                    <button type="submit">Abonnér</button>
                </div>
                <small>Du får først en mail, hvor du bekræfter. Du kan altid afmelde dig.</small>
            </div>
            <div data-sub-pane="discord" @if($subType !== 'discord') hidden @endif>
                <div class="sp-sub-row">
                    <input type="url" name="webhook" value="{{ old('webhook') }}" placeholder="https://discord.com/api/webhooks/…" aria-label="Discord-webhook">
                    <button type="submit">Tilføj</button>
                </div>
                <small>I Discord: Kanalindstillinger → Integrationer → Webhooks → Ny webhook → Kopiér webhook-URL. Kanalen får en testbesked med det samme.</small>
            </div>
            <div class="sp-sub-hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        </form>
    </div>

    <div class="sp-foot">
        <span>Tjenesterne tjekkes automatisk hvert minut. Siden opdaterer sig selv.</span>
        <span><a href="{{ route('store.status.json') }}">status.json</a> · <a href="{{ url('/client/tickets/create') }}">Kontakt support</a></span>
    </div>
</div>
</main>
<script>
// Reload quietly every minute while the tab is visible.
setInterval(function () {
    var typing = Array.prototype.some.call(document.querySelectorAll('.sp-sub input[type=email], .sp-sub input[type=url]'), function (i) { return i.value || i === document.activeElement; });
    if (document.visibilityState === 'visible' && !typing && !document.querySelector('.sp details[open]') && !document.querySelector('.sp-sub-msg, .sp-sub-un')) location.reload();
}, 60000);
document.querySelectorAll('.sp-sub-tabs input').forEach(function (radio) {
    radio.addEventListener('change', function () {
        document.querySelectorAll('[data-sub-pane]').forEach(function (pane) { pane.hidden = pane.getAttribute('data-sub-pane') !== radio.value; });
    });
});
</script>
@endsection
