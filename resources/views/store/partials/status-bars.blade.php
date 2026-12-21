<div class="sp-bars" role="img" aria-label="Oppetid for {{ $item->name }} de sidste {{ $days }} dage: {{ $item->uptime !== null ? number_format($item->uptime, 2, ',', '.') . ' %' : 'ingen data endnu' }}">
    @foreach($item->bars as $bar)
        <span class="sp-bar sp-b-{{ $bar['level'] }}" tabindex="-1"><span class="sp-tip"><strong>{{ $bar['date']->locale('da')->isoFormat('D. MMM YYYY') }}</strong>{{ $levelText[$bar['level']] }}@if($bar['uptime'] !== null) · {{ number_format($bar['uptime'], 2, ',', '.') }} % oppe @endif @if($bar['down_minutes'] > 0)<br>Ca. {{ $bar['down_minutes'] }} min. nedetid @endif </span></span>
    @endforeach
</div>
<div class="sp-axis"><span><span class="sp-from-90">{{ $days }} dage siden</span><span class="sp-from-30">30 dage siden</span></span><span></span><span>{{ $item->uptime !== null ? number_format($item->uptime, 2, ',', '.') . ' % oppetid' : 'Måler …' }}</span><span></span><span>I dag</span></div>
