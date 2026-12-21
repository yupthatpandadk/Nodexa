@extends('layouts.admin')

@section('title', 'Servere uden betaling')

@section('content-header')
@endsection

@section('content')
@include('partials.admin.manage-assets')
@php
    $customers = $servers->where('root_admin', false)->values();
    $own = $servers->where('root_admin', true)->values();
    $gb = fn ($mb) => (int) $mb > 0 ? rtrim(rtrim(number_format($mb / 1024, 1, ',', ''), '0'), ',') . ' GB' : '∞';
@endphp
<style>
    .nx-sb-row { display:grid; grid-template-columns: minmax(0,1.1fr) minmax(0,2fr); gap:16px; padding:14px 0; border-top:1px solid rgba(255,255,255,.08); }
    .nx-sb-row:first-child { border-top:0; }
    .nx-sb-row form { display:grid; grid-template-columns: minmax(0,1.6fr) 110px 130px minmax(0,1.4fr) auto; gap:8px; align-items:center; }
    .nx-sb-row form select, .nx-sb-row form input { width:100%; min-width:0; }
    .nx-sb-first { display:flex; gap:6px; align-items:center; }
    .nx-sb-first input[type=date] { flex:1; }
    .nx-sb-meta { color:#a1a1aa; font-size:12px; }
    @media (max-width: 1100px) { .nx-sb-row { grid-template-columns: 1fr; } .nx-sb-row form { grid-template-columns: 1fr 1fr; } }
</style>
<div class="nx-st nx-db nx-mg">
    <div class="nx-st-head">
        <div>
            <div class="nx-st-crumb"><a href="{{ route('admin.index') }}">Admin</a><i class="fa fa-angle-right"></i><a href="{{ route('admin.operations') }}">Operations Center</a><i class="fa fa-angle-right"></i><span>Servere uden betaling</span></div>
            <h1>Servere uden betaling</h1>
            <p>Servere, der er oprettet i hånden og ikke har et abonnement. Start betaling, så kunden får faktura, påmindelser og kan opgradere og opsige som ved en server købt i butikken. Eller sæt serveren til gratis. Abonnementer kan senere skiftes mellem gratis og betalt under Operations Center → Abonnementer.</p>
        </div>
    </div>

    @foreach([['Kunders servere', $customers, 'fa-users'], ['Admin-konti (fx dine egne servere)', $own, 'fa-user-secret']] as [$title, $list, $icon])
    <section class="nx-st-card">
        <div class="nx-st-card-head"><span class="nx-st-card-icon"><i class="fa {{ $icon }}"></i></span><div><h2>{{ $title }}</h2><p>{{ $list->count() }} {{ $list->count() === 1 ? 'server' : 'servere' }} uden abonnement.</p></div></div>
        <div class="nx-st-card-body">
            @if($list->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-check"></i>Alle servere her har et abonnement.</div>
            @elseif($products->isEmpty())
                <div class="nx-st-empty"><i class="fa fa-info-circle"></i>Opret mindst ét produkt under Storefront &amp; Billing først.</div>
            @else
                @foreach($list as $s)
                    @php $suggest = \Pterodactyl\Services\Nodexa\ServerBillingService::suggestProduct($s, $products); @endphp
                    <div class="nx-sb-row">
                        <div>
                            <strong><a href="{{ route('admin.servers.view', $s->id) }}">{{ $s->name }}</a></strong>
                            <div class="nx-sb-meta">{{ trim(($s->name_first ?? '') . ' ' . ($s->name_last ?? '')) ?: $s->username }} · {{ $s->email }}</div>
                            <div class="nx-sb-meta">{{ $s->egg_name ?? 'Ukendt spil' }} · {{ $gb($s->memory) }} RAM · {{ $gb($s->disk) }} disk · {{ $s->node_name }}@if($s->status === 'suspended') · <span style="color:#f87171">suspenderet</span>@endif</div>
                        </div>
                        <form method="POST" action="{{ route('admin.operations.server-billing.store', $s->id) }}" data-sb>
                            @csrf
                            <select name="product_id" aria-label="Produkt for {{ $s->name }}" data-product>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}" data-price="{{ $p->price_monthly }}" @selected($suggest && $suggest->id === $p->id)>{{ $p->name }} · {{ number_format((float) $p->price_monthly, 2, ',', '.') }} kr./md.{{ $p->enabled ? '' : ' (ikke til salg)' }}</option>
                                @endforeach
                            </select>
                            <input name="amount" type="number" step="0.01" min="0" required value="{{ $suggest ? $suggest->price_monthly : '' }}" aria-label="Pris pr. periode for {{ $s->name }}" title="Pris pr. periode, inkl. moms" data-amount>
                            <select name="interval" aria-label="Periode for {{ $s->name }}" data-interval>
                                @foreach($intervals as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                            </select>
                            <span class="nx-sb-first">
                                <select name="first" aria-label="Første faktura for {{ $s->name }}" data-first>
                                    <option value="now">Fakturér nu</option>
                                    <option value="date">Fra dato</option>
                                </select>
                                <input type="date" name="first_date" min="{{ now()->format('Y-m-d') }}" value="{{ now()->addMonthNoOverflow()->startOfMonth()->format('Y-m-d') }}" aria-label="Dato for første faktura" hidden>
                            </span>
                            <span style="display:flex;gap:6px">
                                <button class="nx-st-btn nx-st-btn--sm nx-st-btn--primary" type="submit" name="mode" value="paid">Start betaling</button>
                                <button class="nx-st-btn nx-st-btn--sm" type="submit" name="mode" value="free" title="Serveren kører videre uden fakturaer">Gratis</button>
                            </span>
                            <label class="nx-sb-meta" style="grid-column:1/-1;display:flex;gap:6px;align-items:center;justify-content:flex-end">Gratis i
                                <select name="free_months" aria-label="Antal gratis måneder" style="width:auto">
                                    <option value="0">altid</option>
                                    @for($m = 1; $m <= 12; $m++)<option value="{{ $m }}">{{ $m }} {{ $m === 1 ? 'måned' : 'måneder' }}, derefter prisen ovenfor</option>@endfor
                                </select>
                            </label>
                        </form>
                    </div>
                @endforeach
            @endif
        </div>
    </section>
    @endforeach
</div>
<script>
(function () {
    var months = { monthly: 1, quarterly: 3, semiannual: 6, yearly: 12 };
    document.querySelectorAll('form[data-sb]').forEach(function (form) {
        var product = form.querySelector('[data-product]'), amount = form.querySelector('[data-amount]'), interval = form.querySelector('[data-interval]');
        var first = form.querySelector('[data-first]'), date = form.querySelector('input[name=first_date]');
        function price() {
            var p = parseFloat(product.selectedOptions[0].dataset.price || '0');
            amount.value = (p * (months[interval.value] || 1)).toFixed(2);
        }
        product.addEventListener('change', price);
        interval.addEventListener('change', price);
        first.addEventListener('change', function () { date.hidden = first.value !== 'date'; date.required = first.value === 'date'; });
        form.addEventListener('submit', function (e) {
            // The admin layout re-submits forms after refreshing the CSRF token; ask only once.
            if (form.dataset.confirmed) return;
            var name = form.closest('.nx-sb-row').querySelector('strong').textContent.trim();
            var free = e.submitter && e.submitter.value === 'free';
            var when = first.value === 'now' ? 'Kunden får en faktura nu.' : 'Første faktura kommer ' + date.value + '.';
            var fm = parseInt(form.querySelector('[name=free_months]').value || '0', 10);
            var text = free ? (fm ? 'Gør ' + name + ' gratis i ' + fm + (fm === 1 ? ' måned' : ' måneder') + '? Derefter faktureres ' + amount.value + ' kr. ' + interval.selectedOptions[0].textContent.toLowerCase() + '.'
                    : 'Sæt ' + name + ' til gratis? Serveren kører videre og bliver ikke faktureret.')
                : 'Start betaling for ' + name + ': ' + amount.value + ' kr. ' + interval.selectedOptions[0].textContent.toLowerCase() + '? ' + when;
            if (!window.confirm(text)) { e.preventDefault(); return; }
            if (free) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'mode'; h.value = 'free'; form.appendChild(h); }
            form.dataset.confirmed = '1';
        });
    });
})();
</script>
@endsection
