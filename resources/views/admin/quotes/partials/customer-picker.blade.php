{{--
    Searchable list of every customer.
    $customers  collection of [id, name, email, username, quotes]
    $pickerId   unique id
    $mode       'select': choose a customer for a form field ($field, $selected)
                'browse': show all customers with links to their quotes and a new quote
--}}
@php
    $mode = $mode ?? 'select';
    $selected = $selected ?? null;
    $selectedRow = $selected ? $customers->firstWhere('id', (int) $selected) : null;
@endphp
<div class="qt-picker qt-picker--{{ $mode }}" id="{{ $pickerId }}" data-mode="{{ $mode }}"
     data-quotes-url="{{ route('admin.quotes') }}" data-new-url="{{ route('admin.quotes.create') }}">
    @if($mode === 'select')
        <input type="hidden" name="{{ $field }}" value="{{ $selectedRow['id'] ?? old($field, '') }}" data-picker-value>
    @endif
    <div class="qt-picker-search">
        <i class="fa fa-search" aria-hidden="true"></i>
        <input type="search" autocomplete="off" spellcheck="false" data-picker-input
               role="combobox" aria-expanded="{{ $mode === 'browse' ? 'true' : 'false' }}" aria-controls="{{ $pickerId }}-list" aria-autocomplete="list"
               placeholder="Søg på navn, e-mail eller brugernavn"
               value="{{ $selectedRow ? $selectedRow['name'] . ' (' . $selectedRow['email'] . ')' : '' }}"
               @if($mode === 'select') required aria-label="Kunde" @else aria-label="Søg efter kunder" @endif>
    </div>
    <ul class="qt-picker-list" id="{{ $pickerId }}-list" role="listbox" @if($mode === 'select') hidden @endif></ul>
    <p class="qt-picker-count nx-st-hint" data-picker-count></p>
</div>
<script type="application/json" id="{{ $pickerId }}-data">@json($customers->values())</script>
@once
<style>
    .qt-picker { position: relative; display: grid; gap: 6px; }
    .qt-picker-search { position: relative; }
    .qt-picker-search .fa { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--st-dim, #8a8f98); pointer-events: none; }
    .qt-picker-search input { width: 100%; padding-left: 34px !important; }
    .qt-picker-list { list-style: none; margin: 0; padding: 4px; max-height: 320px; overflow-y: auto; border: 1px solid var(--st-line, #2a2d33); border-radius: 10px; background: var(--st-card2, #15171b); }
    .qt-picker--select .qt-picker-list { position: absolute; z-index: 30; top: 46px; left: 0; right: 0; box-shadow: 0 14px 34px rgba(0, 0, 0, .45); }
    .qt-picker--browse .qt-picker-list { max-height: 560px; }
    .qt-picker-list li { display: flex; align-items: center; gap: 10px; padding: 9px 10px; border-radius: 8px; cursor: pointer; }
    .qt-picker--browse .qt-picker-list li { cursor: default; }
    .qt-picker-list li[aria-selected="true"], .qt-picker--select .qt-picker-list li:hover { background: var(--st-accent-soft, rgba(99, 102, 241, .16)); }
    .qt-picker-avatar { flex: none; display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; background: var(--st-accent-soft, rgba(99, 102, 241, .16)); color: var(--st-accent, #818cf8); font-weight: 700; font-size: 13px; text-transform: uppercase; }
    .qt-picker-main { flex: 1; min-width: 0; display: grid; }
    .qt-picker-main strong { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--st-text, #fff); font-size: 13px; }
    .qt-picker-main small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--st-muted, #9aa0a6); font-size: 12px; }
    .qt-picker-actions { flex: none; display: flex; gap: 6px; }
    .qt-picker-empty { padding: 14px 10px; color: var(--st-muted, #9aa0a6); font-size: 13px; cursor: default !important; }
    .qt-picker-count { margin: 0 !important; }
    .qt-picker--select .qt-picker-count { display: none; }
</style>
<script>
(function () {
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    window.nxQuotePicker = function (root) {
        var data = JSON.parse(document.getElementById(root.id + '-data').textContent || '[]');
        data.forEach(function (c) { c.hay = norm(c.name + ' ' + c.email + ' ' + c.username + ' ' + c.id); });
        var mode = root.dataset.mode;
        var input = root.querySelector('[data-picker-input]');
        var hidden = root.querySelector('[data-picker-value]');
        var list = root.querySelector('.qt-picker-list');
        var count = root.querySelector('[data-picker-count]');
        var shown = [], active = -1, LIMIT = 200;

        function label(c) { return c.name + ' (' + c.email + ')'; }
        function render() {
            var words = norm(mode === 'select' && hidden && hidden.value && input.value === input.dataset.chosen ? '' : input.value).split(/\s+/).filter(Boolean);
            var matches = data.filter(function (c) { return words.every(function (w) { return c.hay.indexOf(w) !== -1; }); });
            shown = matches.slice(0, LIMIT);
            active = mode === 'select' && shown.length ? 0 : -1;
            list.innerHTML = shown.length ? shown.map(function (c, i) {
                var quotes = c.quotes ? c.quotes + (c.quotes === 1 ? ' tilbud' : ' tilbud') : 'Ingen tilbud';
                var actions = mode === 'browse'
                    ? '<span class="qt-picker-actions">' +
                        (c.quotes ? '<a class="nx-st-btn nx-st-btn--sm" href="' + root.dataset.quotesUrl + '?user=' + c.id + '">Se tilbud</a>' : '') +
                        '<a class="nx-st-btn nx-st-btn--sm nx-st-btn--primary" href="' + root.dataset.newUrl + '?user=' + c.id + '" title="Nyt tilbud til ' + esc(c.name) + '"><i class="fa fa-plus"></i></a></span>'
                    : '';
                return '<li role="option" id="' + root.id + '-o' + i + '" data-i="' + i + '" aria-selected="' + (i === active) + '">' +
                    '<span class="qt-picker-avatar" aria-hidden="true">' + esc((c.name || '?').charAt(0)) + '</span>' +
                    '<span class="qt-picker-main"><strong>' + esc(c.name) + '</strong><small>' + esc(c.email) + ' · ' + quotes + '</small></span>' + actions + '</li>';
            }).join('') : '<li class="qt-picker-empty">Ingen kunder matcher søgningen.</li>';
            count.textContent = matches.length === data.length
                ? data.length + (data.length === 1 ? ' kunde' : ' kunder')
                : matches.length + ' af ' + data.length + ' kunder' + (matches.length > LIMIT ? ' (viser de første ' + LIMIT + ')' : '');
        }
        function open() { if (mode !== 'select') return; list.hidden = false; input.setAttribute('aria-expanded', 'true'); }
        function close() { if (mode !== 'select') return; list.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); }
        function highlight(i) {
            active = Math.max(0, Math.min(shown.length - 1, i));
            list.querySelectorAll('li[role=option]').forEach(function (li) { li.setAttribute('aria-selected', String(+li.dataset.i === active)); });
            var el = document.getElementById(root.id + '-o' + active);
            if (el) { el.scrollIntoView({block: 'nearest'}); input.setAttribute('aria-activedescendant', el.id); }
        }
        function choose(i) {
            var c = shown[i];
            if (!c || mode !== 'select') return;
            hidden.value = c.id;
            input.value = input.dataset.chosen = label(c);
            input.setCustomValidity('');
            close();
            root.dispatchEvent(new CustomEvent('customer-change', {detail: {id: c.id}}));
        }
        if (mode === 'select') {
            if (hidden.value) input.dataset.chosen = input.value;
            input.addEventListener('focus', function () { render(); open(); });
            input.addEventListener('input', function () {
                if (hidden.value) { hidden.value = ''; root.dispatchEvent(new CustomEvent('customer-change', {detail: {id: null}})); }
                render(); open();
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown') { e.preventDefault(); open(); highlight(active + 1); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active - 1); }
                else if (e.key === 'Enter' && !list.hidden && shown.length) { e.preventDefault(); choose(active < 0 ? 0 : active); }
                else if (e.key === 'Escape') { e.preventDefault(); close(); }
            });
            list.addEventListener('mousedown', function (e) { e.preventDefault(); });
            list.addEventListener('click', function (e) { var li = e.target.closest('li[role=option]'); if (li) choose(+li.dataset.i); });
            document.addEventListener('click', function (e) { if (!root.contains(e.target)) close(); });
            root.addEventListener('focusout', function () { setTimeout(function () { if (!root.contains(document.activeElement)) close(); }, 0); });
            var form = root.closest('form');
            if (form) form.addEventListener('submit', function (e) {
                // Typed but not picked: accept an exact e-mail/username/ID match, otherwise ask to pick one.
                if (hidden.value) return;
                var t = norm(input.value.trim());
                var hit = data.filter(function (c) { return norm(c.email) === t || norm(c.username) === t || String(c.id) === t; })[0];
                if (hit) { hidden.value = hit.id; return; }
                e.preventDefault();
                input.setCustomValidity('Vælg en kunde fra listen.');
                input.reportValidity();
            });
            input.addEventListener('input', function () { input.setCustomValidity(''); });
        } else {
            input.addEventListener('input', render);
        }
        render();
    };
})();
</script>
@endonce
<script>window.nxQuotePicker(document.getElementById(@json($pickerId)));</script>
