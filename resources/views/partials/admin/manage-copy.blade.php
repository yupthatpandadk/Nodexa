<script>
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-copy]');
    if (!button) return;
    var text = button.getAttribute('data-copy');
    var icon = button.querySelector('i');
    var done = function () { if (icon) { icon.className = 'fa fa-check'; setTimeout(function () { icon.className = 'fa fa-clone'; }, 1400); } };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done).catch(function () {}); return; }
    var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select();
    try { document.execCommand('copy'); done(); } catch (e) {}
    t.remove();
});
</script>
