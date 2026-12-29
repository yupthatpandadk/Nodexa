@extends('layouts.admin')

@section('title')
    {{ $node->name }}: Konfiguration
@endsection

@section('content-header')
@endsection

@section('content')
@php
    $yaml = $node->getYamlConfiguration();
    $masked = preg_replace('/^(token:\s*).+$/m', '$1•••••••••••••••• (skjult)', $yaml);
@endphp
<div class="nx-st nx-db nx-mg nx-nv">
    @include('partials.admin.node-header', ['nodeTab' => 'configuration'])

    <div class="nx-st-cols">
        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-file-code-o"></i></span>
                <div><h2>config.yml</h2><p>Læg filen i <code>/etc/nodexa/config.yml</code> på noden (Wings: <code>/etc/pterodactyl/config.yml</code>).</p></div>
            </div>
            <div class="nx-st-card-body">
                <div class="nx-st-alert nx-st-alert--warn" style="margin-bottom:12px"><i class="fa fa-lock"></i><p>Filen indeholder nodens hemmelige token. Den er skjult her, men med når du kopierer eller downloader.</p></div>
                <pre class="nx-nv-code" id="nx-cfg" aria-label="Konfigurationsfil">{{ $masked }}</pre>
                <template id="nx-cfg-full">{{ $yaml }}</template>
                <div class="nx-st-actions" style="margin-top:12px">
                    <button type="button" class="nx-st-btn nx-st-btn--sm" id="nx-cfg-reveal" aria-pressed="false"><i class="fa fa-eye"></i> Vis token</button>
                    <button type="button" class="nx-st-btn nx-st-btn--sm" id="nx-cfg-copy"><i class="fa fa-clone"></i> Kopiér</button>
                    <button type="button" class="nx-st-btn nx-st-btn--sm" id="nx-cfg-download"><i class="fa fa-download"></i> Download config.yml</button>
                </div>
            </div>
        </section>

        <section class="nx-st-card">
            <div class="nx-st-card-head">
                <span class="nx-st-card-icon"><i class="fa fa-rocket"></i></span>
                <div><h2>Auto-deploy</h2><p>Opsæt Nodexa Engine med én kommando.</p></div>
            </div>
            <div class="nx-st-card-body">
                <ol class="nx-nv-steps">
                    <li>Brug en ny Debian/Ubuntu-node uden eksisterende Wings/Nodexa-konfiguration.</li>
                    <li>Generér en installation, og kør kommandoen på noden med sudo.</li>
                    <li>Indsæt engangskoden, når installeren spørger. Engine installeres og startes automatisk.</li>
                </ol>
                <button type="button" id="configTokenBtn" class="nx-st-btn nx-st-btn--primary" style="width:100%;margin-top:14px"><i class="fa fa-magic"></i> Lav deploy-kommando</button>
                <div id="nx-deploy" hidden style="margin-top:14px">
                    <div class="nx-nv-cmd"><code id="deployCommand"></code><button type="button" class="nx-st-btn nx-st-btn--sm" id="nx-deploy-copy" aria-label="Kopiér kommando"><i class="fa fa-clone"></i></button></div>
                    <p>Engangskode (gyldig i 15 minutter):</p>
                    <div class="nx-nv-cmd"><code id="deployToken"></code><button type="button" class="nx-st-btn nx-st-btn--sm" id="nx-token-copy" aria-label="Kopiér engangskode"><i class="fa fa-clone"></i></button></div>
                    <p class="nx-st-hint"><i class="fa fa-exclamation-triangle" style="color:var(--st-warn)"></i> Hold koden hemmelig. Den kan kun hente konfiguration til denne node én gang. Eksisterende noder kan fortsat bruge den manuelle config.yml.</p>
                </div>
            </div>
        </section>
    </div>
</div>
@endsection

@section('footer-scripts')
    @parent
    @stack('nx-node-scripts')
    <script>
    (function () {
        var pre = document.getElementById('nx-cfg'), masked = pre.textContent;
        var full = document.getElementById('nx-cfg-full').content.textContent;
        function copy(text, btn) {
            var i = btn.querySelector('i'), done = function () { i.className = 'fa fa-check'; setTimeout(function () { i.className = 'fa fa-clone'; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done);
        }
        document.getElementById('nx-cfg-reveal').addEventListener('click', function () {
            var show = this.getAttribute('aria-pressed') !== 'true';
            pre.textContent = show ? full : masked;
            this.setAttribute('aria-pressed', show ? 'true' : 'false');
            this.innerHTML = show ? '<i class="fa fa-eye-slash"></i> Skjul token' : '<i class="fa fa-eye"></i> Vis token';
        });
        document.getElementById('nx-cfg-copy').addEventListener('click', function () { copy(full, this); });
        document.getElementById('nx-cfg-download').addEventListener('click', function () {
            var a = document.createElement('a');
            a.href = URL.createObjectURL(new Blob([full], { type: 'text/yaml' }));
            a.download = 'config.yml'; document.body.appendChild(a); a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 0);
        });

        $('#configTokenBtn').on('click', function () {
            var btn = $(this).prop('disabled', true).html('<i class="fa fa-refresh fa-spin"></i> Laver kommando…');
            $('#nx-deploy').prop('hidden', true);
            $('#deployToken, #deployCommand').text('');
            $.ajax({
                method: 'POST',
                url: @json(route('admin.nodes.view.configuration.token', $node->id)),
                headers: { 'X-CSRF-TOKEN': @json(csrf_token()) },
            }).done(function (data) {
                // Quote the endpoint for a POSIX shell; the token is entered separately,
                // never put in the command, URL, shell history or application API key table.
                var quote = function (v) { return "'" + String(v).replace(/'/g, "'\\''") + "'"; };
                var cmd = 'tmp=$(mktemp) && curl -fsSL https://raw.githubusercontent.com/yupthatpandadk/Nodexa/main/installers/enroll-node.sh -o "$tmp" && sudo bash "$tmp" ' + quote(data.endpoint) + '; status=$?; rm -f "$tmp"; (exit "$status")';
                $('#deployCommand').text(cmd);
                $('#deployToken').text(data.token);
                $('#nx-deploy').prop('hidden', false);
                btn.html('<i class="fa fa-refresh"></i> Lav ny kommando');
            }).fail(function () {
                swal({ title: 'Fejl', text: 'Kunne ikke lave en deploy-kommando.', type: 'error' });
                btn.html('<i class="fa fa-magic"></i> Lav deploy-kommando');
            }).always(function () { btn.prop('disabled', false); });
        });
        document.getElementById('nx-deploy-copy').addEventListener('click', function () { copy(document.getElementById('deployCommand').textContent, this); });
        document.getElementById('nx-token-copy').addEventListener('click', function () { copy(document.getElementById('deployToken').textContent, this); });
    })();
    </script>
@endsection
