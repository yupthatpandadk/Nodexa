@extends('layouts.admin')

@section('title')
    {{ $server->name }}: Slet
@endsection

@section('content-header')
@endsection

@section('content')
<div class="nx-st nx-db nx-mg nx-nv nx-sv">
    @include('admin.servers.partials.navigation')

    <div class="nx-st-alert nx-st-alert--bad"><i class="fa fa-exclamation-triangle"></i><p><strong>Sletning kan ikke fortrydes.</strong> Alle serverens filer, databaser, backups og underbrugere fjernes.</p></div>

    <div id="nx-del-progress" class="nx-st-card" hidden aria-live="polite">
        <div class="nx-st-card-head">
            <span class="nx-st-card-icon"><i class="fa fa-trash-o"></i></span>
            <div><h2>Sletter {{ $server->name }}</h2><p id="nx-del-label">Starter…</p></div>
            <strong id="nx-del-pct" style="margin-left:auto;font-variant-numeric:tabular-nums">0 %</strong>
        </div>
        <div class="nx-st-card-body">
            <div style="height:10px;border-radius:999px;background:rgba(148,163,184,.16);overflow:hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" id="nx-del-bar">
                <div id="nx-del-fill" style="height:100%;width:0;border-radius:inherit;background:linear-gradient(90deg,#ef4444,#f97316);transition:width .5s ease"></div>
            </div>
            <ol id="nx-del-steps" style="list-style:none;margin:14px 0 0;padding:0;display:grid;gap:6px;font-size:13px"></ol>
            <div id="nx-del-error" class="nx-st-alert nx-st-alert--bad" style="margin-top:14px" hidden><i class="fa fa-exclamation-triangle"></i><p></p></div>
            <div id="nx-del-actions" style="margin-top:12px" hidden><button type="button" class="nx-st-btn" id="nx-del-back"><i class="fa fa-arrow-left"></i> Tilbage</button></div>
        </div>
    </div>

    <div class="nx-sv-manage" id="nx-del-forms">
        <form id="deleteform" action="{{ route('admin.servers.view.delete', $server->id) }}" method="POST" class="nx-st-card nx-nv-danger">
            @csrf
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-trash-o"></i></span>
                <div><h2>Slet sikkert</h2><p>Anbefalet.</p></div>
            </div>
            <div class="nx-st-card-body">
                <p>Serveren slettes fra både panelet og Wings. Melder en af dem fejl, afbrydes sletningen, så intet efterlades halvt.</p>
                <div class="nx-sv-confirm">
                    <label class="nx-st-label" for="nx-del-name">Skriv <code>{{ $server->name }}</code> for at bekræfte</label>
                    <input id="nx-del-name" type="text" autocomplete="off" spellcheck="false" data-confirm-for="deletebtn">
                </div>
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button id="deletebtn" type="submit" class="nx-st-btn nx-st-btn--danger" disabled><i class="fa fa-trash-o"></i> Slet server</button>
            </div>
        </form>

        <form id="forcedeleteform" action="{{ route('admin.servers.view.delete', $server->id) }}" method="POST" class="nx-st-card nx-nv-danger">
            @csrf
            <input type="hidden" name="force_delete" value="1">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-bolt"></i></span>
                <div><h2>Tving sletning</h2><p>Kun hvis noden ikke svarer.</p></div>
            </div>
            <div class="nx-st-card-body">
                <p>Serveren slettes fra panelet, også hvis Wings ikke svarer eller melder fejl. Der kan blive efterladt filer på noden, som skal ryddes op manuelt.</p>
                <div class="nx-sv-confirm">
                    <label class="nx-st-label" for="nx-fdel-name">Skriv <code>{{ $server->name }}</code> for at bekræfte</label>
                    <input id="nx-fdel-name" type="text" autocomplete="off" spellcheck="false" data-confirm-for="forcedeletebtn">
                </div>
            </div>
            <div class="nx-st-card-foot">
                <span></span>
                <button id="forcedeletebtn" type="submit" class="nx-st-btn nx-st-btn--danger" disabled><i class="fa fa-bolt"></i> Tving sletning</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    <script>
    (function () {
        var name = @json($server->name);
        var steps = [['node', 'Stop og slet på noden'], ['addons', 'Subdomæner og addon-data'], ['databases', 'Databaser'], ['panel', 'Fjern fra panelet']];
        var next = { queued: 8, node: 54, addons: 64, databases: 89, panel: 99, done: 100 };
        var box = document.getElementById('nx-del-progress'), forms = document.getElementById('nx-del-forms');
        var fill = document.getElementById('nx-del-fill'), pct = document.getElementById('nx-del-pct');
        var label = document.getElementById('nx-del-label'), list = document.getElementById('nx-del-steps');
        var shown = 0, target = 0, cap = 0, timer = null, creep = null;

        function draw(p) {
            shown = p;
            fill.style.width = p + '%';
            pct.textContent = Math.round(p) + ' %';
            document.getElementById('nx-del-bar').setAttribute('aria-valuenow', Math.round(p));
        }
        function renderSteps(current, failed) {
            var idx = steps.findIndex(function (s) { return s[0] === current; });
            if (current === 'done') idx = steps.length;
            list.innerHTML = steps.map(function (s, i) {
                var icon = i < idx ? 'fa-check-circle' : i === idx ? (failed ? 'fa-times-circle' : 'fa-circle-o-notch fa-spin') : 'fa-circle-thin';
                var color = i < idx ? '#4ade80' : i === idx ? (failed ? '#f87171' : '#fb923c') : 'rgba(148,163,184,.6)';
                return '<li style="display:flex;gap:8px;align-items:center;color:' + (i <= idx ? 'inherit' : 'rgba(148,163,184,.75)') + '"><i class="fa ' + icon + '" style="width:14px;color:' + color + '"></i>' + s[1] + '</li>';
            }).join('');
        }
        // Wings gives no progress inside a step, so the bar creeps towards the next step.
        function startCreep() {
            creep = setInterval(function () {
                if (shown < target) draw(Math.min(target, shown + 2));
                else if (shown < cap) draw(shown + (cap - shown) * 0.04);
            }, 300);
        }
        function fail(message) {
            clearInterval(timer); clearInterval(creep);
            fill.style.background = '#ef4444';
            var err = document.getElementById('nx-del-error');
            err.querySelector('p').textContent = message;
            err.hidden = false;
            document.getElementById('nx-del-actions').hidden = false;
        }
        function poll(url) {
            fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                .then(function (s) {
                    label.textContent = s.label;
                    target = Math.max(target, s.percent);
                    cap = next[s.step] || target;
                    renderSteps(s.step, s.status === 'failed');
                    if (s.status === 'failed') return fail(s.error || 'Sletningen fejlede.');
                    if (s.status === 'done') {
                        clearInterval(timer); clearInterval(creep); draw(100);
                        fill.style.background = '#22c55e';
                        setTimeout(function () { window.location.href = s.redirect; }, 900);
                    }
                })
                .catch(function () { /* keep polling; the next try usually works */ });
        }
        function start(form, btn) {
            var data = new FormData(form);
            forms.hidden = true; box.hidden = false; draw(1); renderSteps('queued', false); startCreep();
            fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                .then(function (r) {
                    poll(r.status_url);
                    timer = setInterval(function () { poll(r.status_url); }, 800);
                })
                .catch(function (e) { fail('Sletningen kunne ikke startes (' + e.message + '). Genindlæs siden, og prøv igen.'); });
        }
        document.getElementById('nx-del-back').addEventListener('click', function () { window.location.reload(); });
        document.querySelectorAll('[data-confirm-for]').forEach(function (input) {
            var btn = document.getElementById(input.getAttribute('data-confirm-for'));
            input.addEventListener('input', function () { btn.disabled = input.value.trim() !== name.trim(); });
            btn.form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (btn.disabled) return;
                btn.disabled = true;
                if (!window.fetch || !window.FormData) { btn.form.submit(); return; }
                start(btn.form, btn);
            });
        });
    })();
    </script>
@endsection
