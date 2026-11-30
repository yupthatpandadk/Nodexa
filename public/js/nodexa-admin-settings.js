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

    function boot() { initSaveBars(); initDrops(); initReveal(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
