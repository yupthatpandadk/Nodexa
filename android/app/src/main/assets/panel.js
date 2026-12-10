(() => {
    if (window.nodexaAndroidReady) return;
    window.nodexaAndroidReady = true;

    const installStyle = () => {
        if (document.getElementById('nodexa-android-style')) return;
        const style = document.createElement('style');
        style.id = 'nodexa-android-style';
        style.textContent = `
            .topline, header.nav nav.links, .subnav, footer.footer,
            .nx-head-links, .nx-horizon-utility, .nx-horizon-navigation, .nx-dino-games,
            .nx-ember-drawer > nav, .nx-mobile-menu > nav, footer.nx-layout-footer {
                display: none !important;
            }
            header.nav .brand, .nx-head-brand { pointer-events: none; }
            header.nav .profileDropdown { top: 64px; }
            .nd-sidebar, .clientSide { top: 80px !important; }
            @media (max-width: 767px) {
                .nodexa-admin .content-wrapper { overflow-wrap: anywhere; }
                .nodexa-admin .table-responsive { overflow-x: auto; }
            }
        `;
        (document.head || document.documentElement).append(style);
    };

    if (document.head) installStyle();
    else document.addEventListener('DOMContentLoaded', installStyle, { once: true });

    // WebView cannot save blob URLs with its regular download callback.
    document.addEventListener('click', async (event) => {
        const link = event.target.closest?.('a[download]');
        const bridge = window.NodexaDownload;
        if (!link || !link.href.startsWith('blob:') || !bridge) return;
        event.preventDefault();
        try {
            const blob = await (await fetch(link.href)).blob();
            if (blob.size > 4 * 1024 * 1024) throw Error();
            const reader = new FileReader();
            reader.onload = () => bridge.postMessage(JSON.stringify({name: link.download, data: reader.result}));
            reader.onerror = () => bridge.postMessage('{}');
            reader.readAsDataURL(blob);
        } catch (_) {
            bridge.postMessage('{}');
        }
    }, true);
})();
