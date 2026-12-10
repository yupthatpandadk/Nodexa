{{--
    Shown while the Update Center installs a new version (`php artisan down
    --render="errors::nodexa-updating"`). It is pre-rendered when maintenance
    starts, so it must not depend on the database, the session or built assets.
    Progress comes from the static public/nodexa-update-status.json snapshot.
--}}
<!doctype html>
<html lang="da">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#09090b">
    <title>Vi opdaterer · Nodexa</title>
    <style>
        :root { color-scheme: dark; --accent: #6366f1; --accent2: #8b5cf6; --bg: #09090b; --card: #111114; --line: #24242b; --text: #fafafa; --muted: #a1a1aa; }
        * { box-sizing: border-box; }
        html, body { height: 100%; }
        body { margin: 0; display: grid; place-items: center; padding: 24px; background: radial-gradient(700px 380px at 50% -10%, rgba(99,102,241,.22), transparent 70%), var(--bg); color: var(--text); font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; -webkit-font-smoothing: antialiased; }
        main { width: min(460px, 100%); padding: clamp(24px, 6vw, 36px); border: 1px solid var(--line); border-radius: 22px; background: linear-gradient(180deg, rgba(255,255,255,.03), transparent), var(--card); box-shadow: 0 30px 80px rgba(0,0,0,.45); text-align: center; }
        .mark { position: relative; width: 72px; height: 72px; margin: 0 auto 22px; display: grid; place-items: center; border-radius: 20px; background: linear-gradient(140deg, var(--accent), var(--accent2)); box-shadow: 0 14px 40px rgba(99,102,241,.35); }
        .mark svg { width: 34px; height: 34px; }
        .mark::after { content: ""; position: absolute; inset: -7px; border-radius: 26px; border: 2px solid transparent; border-top-color: rgba(139,92,246,.9); animation: spin 1.2s linear infinite; }
        h1 { margin: 0; font-size: clamp(22px, 5vw, 27px); letter-spacing: -.025em; }
        p { margin: 10px 0 0; color: var(--muted); line-height: 1.55; font-size: 15px; }
        .bar { height: 8px; margin: 26px 0 10px; overflow: hidden; border-radius: 99px; background: #1c1c22; }
        .bar span { display: block; height: 100%; width: 8%; border-radius: inherit; background: linear-gradient(90deg, var(--accent), var(--accent2)); transition: width .6s ease; }
        .bar.indeterminate span { width: 35%; animation: slide 1.4s ease-in-out infinite; }
        .meta { display: flex; justify-content: space-between; gap: 12px; font-size: 13px; color: var(--muted); font-variant-numeric: tabular-nums; }
        .meta strong { color: var(--text); font-weight: 600; }
        .note { margin-top: 22px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 13px; }
        .done .mark::after { animation: none; border-color: rgba(74,222,128,.7); }
        @keyframes spin { to { transform: rotate(360deg); } }
        @keyframes slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(290%); } }
        @media (prefers-reduced-motion: reduce) { .mark::after, .bar.indeterminate span { animation: none; } }
    </style>
</head>
<body>
<main id="update" aria-live="polite">
    <div class="mark" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none"><path d="M5 19V5l14 14V5" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </div>
    <h1 id="title">Vi opdaterer Nodexa</h1>
    <p id="lead">Vi installerer en ny version lige nu. Siden er tilbage om et øjeblik og genindlæses af sig selv.</p>
    <div class="bar indeterminate" id="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="Opdatering"><span></span></div>
    <div class="meta"><span id="step">Forbereder opdateringen…</span><strong id="percent"></strong></div>
    <p class="note">Dine servere kører videre som normalt. Det er kun hjemmesiden og panelet, der er utilgængelige under opdateringen.</p>
</main>
<script>
(function () {
    var bar = document.getElementById('bar'), fill = bar.firstElementChild;
    var step = document.getElementById('step'), percent = document.getElementById('percent');
    var steps = [[25, 'Forbereder opdateringen…'], [43, 'Installerer nye filer…'], [68, 'Henter afhængigheder…'], [79, 'Bygger hjemmesiden…'], [93, 'Opdaterer databasen…'], [101, 'Starter op igen…']];
    var stepFor = function (p) { for (var i = 0; i < steps.length; i++) if (p < steps[i][0]) return steps[i][1]; return 'Næsten færdig…'; };
    var reloading = false;

    var backOnline = function () {
        if (reloading) return;
        fetch(location.href, { method: 'GET', cache: 'no-store', credentials: 'same-origin' }).then(function (res) {
            if (res.status !== 503) { reloading = true; location.reload(); }
        }).catch(function () {});
    };

    var poll = function () {
        fetch('/nodexa-update-status.json?t=' + Date.now(), { cache: 'no-store' })
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (data) {
                if (!data || typeof data.percent !== 'number') return;
                var p = Math.max(0, Math.min(100, data.percent));
                bar.classList.remove('indeterminate');
                fill.style.width = Math.max(6, p) + '%';
                bar.setAttribute('aria-valuenow', String(p));
                percent.textContent = p + ' %';
                if (data.status === 'completed') {
                    document.body.classList.add('done');
                    step.textContent = 'Færdig – genindlæser…';
                    backOnline();
                } else if (data.status === 'failed') {
                    step.textContent = 'Opdateringen tager længere tid end ventet…';
                } else {
                    step.textContent = stepFor(p);
                    if (p >= 97) backOnline();
                }
            })
            .catch(function () {});
    };

    poll();
    setInterval(poll, 3000);
    // Even without the progress file, notice when the site is back.
    setInterval(backOnline, 10000);
})();
</script>
</body>
</html>
