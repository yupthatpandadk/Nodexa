/* Nodexa admin Settings: save bar dirty state and file pickers. */
(function () {
    'use strict';

    function initSaveBars() {
        document.querySelectorAll('form[data-nx-dirty]').forEach(function (form) {
            var bar = form.querySelector('.nx-st-savebar, .nx-st-card-foot');
            if (!bar) return;
            var text = bar.querySelector('[data-nx-dirty-text]');
            var idle = text ? text.textContent : '';
            var mark = function (event) {
                if (event && event.target && event.target.closest && event.target.closest('[data-nx-ignore]')) return;
                bar.classList.add('is-dirty');
                if (text) text.textContent = text.getAttribute('data-nx-dirty-text') || idle;
            };
            form.addEventListener('input', mark);
            form.addEventListener('change', mark);
            form.addEventListener('nx:dirty', mark);
        });
    }

    function initDrops() {
        document.querySelectorAll('.nx-st-drop').forEach(function (drop) {
            var input = drop.querySelector('input[type=file]');
            var name = drop.querySelector('[data-nx-file]');
            if (!input || !name) return;
            var initial = name.textContent;
            input.addEventListener('change', function () {
                name.textContent = input.files && input.files[0] ? input.files[0].name : initial;
            });
            ['dragenter', 'dragover'].forEach(function (type) {
                drop.addEventListener(type, function () { drop.classList.add('is-over'); });
            });
            ['dragleave', 'drop'].forEach(function (type) {
                drop.addEventListener(type, function () { drop.classList.remove('is-over'); });
            });
        });
    }

    function initReveal() {
        document.querySelectorAll('[data-nx-reveal]').forEach(function (button) {
            var input = document.getElementById(button.getAttribute('data-nx-reveal'));
            if (!input) return;
            button.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                button.setAttribute('aria-pressed', show ? 'true' : 'false');
                var icon = button.querySelector('i');
                if (icon) icon.className = show ? 'fa fa-eye-slash' : 'fa fa-eye';
            });
        });
    }

    // Generic sub-tabs: <div data-nx-tabs> with <button data-tab="x">, panels #nx-panel-x. Synced to the URL hash.
    function initTabs() {
        document.querySelectorAll('[data-nx-tabs]').forEach(function (bar) {
            var tabs = Array.prototype.slice.call(bar.querySelectorAll('[data-tab]'));
            if (!tabs.length) return;
            function show(name, push) {
                var hit = tabs.filter(function (t) { return t.getAttribute('data-tab') === name; })[0] || tabs[0];
                tabs.forEach(function (t) {
                    var on = t === hit, panel = document.getElementById('nx-panel-' + t.getAttribute('data-tab'));
                    t.setAttribute('aria-selected', on ? 'true' : 'false');
                    t.setAttribute('tabindex', on ? '0' : '-1');
                    if (panel) panel.hidden = !on;
                });
                if (push && history.replaceState) history.replaceState(null, '', '#' + hit.getAttribute('data-tab'));
            }
            tabs.forEach(function (t, i) {
                t.setAttribute('role', 'tab');
                t.addEventListener('click', function () { show(t.getAttribute('data-tab'), true); });
                t.addEventListener('keydown', function (e) {
                    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
                    var next = tabs[(i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
                    next.click(); next.focus();
                });
            });
            // Deep links: #tabname, or #some-id inside a panel (e.g. #checkout-12) opens that panel and scrolls to it.
            var hash = (location.hash || '').slice(1), target = hash && document.getElementById(hash);
            var panel = target && target.closest ? target.closest('.nx-st-panel') : null;
            if (panel && panel.id.indexOf('nx-panel-') === 0) {
                show(panel.id.slice(9), false);
                setTimeout(function () { target.scrollIntoView({ block: 'center' }); target.classList.add('nx-flash'); }, 60);
            } else {
                show(hash, false);
            }
        });
    }

    function boot() { initSaveBars(); initDrops(); initReveal(); initTabs(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
