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
            @media (max-width: 1023px) {
                #app aside[aria-label='Navigation'] {
                    position: fixed;
                    top: 60px;
                    bottom: 0;
                    left: 0;
                    height: auto;
                    width: 256px;
                    max-width: calc(100% - 48px);
                    display: grid;
                    grid-template-columns: minmax(0, 1fr);
                    grid-template-rows: auto minmax(0, 1fr) auto;
                    background: var(--nodexa-panel-surface, #0c0c0f);
                    overflow: hidden;
                    z-index: 60;
                }
                #app aside[aria-label='Navigation'] > a:first-child + div {
                    min-height: 0;
                    overflow-y: auto;
                    overscroll-behavior-y: contain;
                }
                #app aside[aria-label='Navigation'] + div > header { z-index: 65; }
            }
            @media (max-width: 767px) {
                .nodexa-admin .content-wrapper { overflow-wrap: anywhere; }
                .nodexa-admin .table-responsive { overflow-x: auto; }
            }
            #app .nodexa-android-auth-layout {
                align-items: flex-start;
                padding: 24px 0 16px;
            }
            #app .nodexa-android-auth-shell { width: min(420px, calc(100% - 32px)); }
            #app .nodexa-android-auth-brand { margin-bottom: 16px; }
            #app .nodexa-android-auth-brand img {
                width: 40px !important;
                height: 40px !important;
                margin-bottom: 4px !important;
            }
            #app .nodexa-android-auth-brand h1 { font-size: 20px; line-height: 1.25; }
            #app .nodexa-android-auth-brand > p,
            #app .nodexa-android-auth-shell > p:last-child,
            #app .nodexa-android-auth-promo,
            #app .nodexa-android-auth-body > h2 + p { display: none; }
            #app .nodexa-android-auth-card { width: 100%; grid-template-columns: minmax(0, 1fr); }
            #app .nodexa-android-auth-body { padding: clamp(16px, 5vw, 24px); }
            #app .nodexa-android-auth-body > h2 { margin: 0 0 16px; font-size: 22px; }
            #app .nodexa-android-auth-body > div { margin-top: 12px; }
            #app .nodexa-android-auth-body label { color: #e4e4e7; }
            #app .nodexa-android-auth-body input:not([type='hidden']):not([type='checkbox']) {
                min-height: 46px;
                font-size: 16px;
                background: var(--nodexa-panel-bg, #09090b);
                color: #fafafa;
            }
            #app .nodexa-android-auth-body button[type='submit'] { min-height: 46px; }
            #app .nodexa-android-auth-body a[href^='/auth/'] { color: #d4d4d8; }
        `;
        (document.head || document.documentElement).append(style);
    };

    if (document.head) installStyle();
    else document.addEventListener('DOMContentLoaded', installStyle, { once: true });

    const installCompactAuth = () => {
        const app = document.getElementById('app');
        if (!app || !location.pathname.startsWith('/auth/')) return;

        const compactAuth = () => {
            const form = app.querySelector('form');
            const layout = form?.closest('.min-h-screen');
            const shell = form?.parentElement;
            const brand = shell?.firstElementChild;
            const card = form?.firstElementChild;
            const promo = card?.firstElementChild;
            const body = card?.lastElementChild;
            // Match the shared Nodexa auth card, even when its styled classes change.
            if (!layout || !brand?.querySelector('h1') || card?.children.length !== 2 ||
                promo.querySelector('input, button') || !body.querySelector('button[type="submit"]') ||
                !body.firstElementChild?.matches('h2')) return;

            layout.classList.add('nodexa-android-auth-layout');
            shell.classList.add('nodexa-android-auth-shell');
            brand.classList.add('nodexa-android-auth-brand');
            card.classList.add('nodexa-android-auth-card');
            promo.classList.add('nodexa-android-auth-promo');
            body.classList.add('nodexa-android-auth-body');

            if (location.pathname.replace(/\/$/, '') !== '/auth/login') return;
            for (const [name, label, autocomplete, action] of [
                ['username', 'E-mail eller brugernavn', 'username', 'next'],
                ['password', 'Adgangskode', 'current-password', 'go'],
            ]) {
                const field = body.querySelector('input[name="' + name + '"]');
                if (!field) continue;
                field.autocomplete = autocomplete;
                field.setAttribute('enterkeyhint', action);
                const fieldLabel = field.previousElementSibling;
                if (fieldLabel?.matches('label')) {
                    if (!field.id) field.id = 'nodexa-login-' + name;
                    fieldLabel.htmlFor = field.id;
                    if (fieldLabel.textContent !== label) fieldLabel.textContent = label;
                }
            }
        };

        compactAuth();
        new MutationObserver(compactAuth).observe(app, { childList: true, subtree: true });
    };

    const adaptPage = () => {
        installCompactAuth();
        if (!/^\/client\/servers\/?$/.test(location.pathname)) return;

        // Older Nodexa installations still render the word in the server cards.
        for (const limit of document.querySelectorAll('#serverCollection .nd-sv-limits dd')) {
            if (limit.textContent.trim() !== 'Ubegrænset') continue;
            const symbol = document.createElement('span');
            symbol.setAttribute('role', 'img');
            symbol.setAttribute('aria-label', 'Ubegrænset');
            symbol.textContent = '∞';
            limit.textContent = '';
            limit.append(symbol);
        }
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', adaptPage, { once: true });
    else adaptPage();

    // Older panel bundles use the public homepage for the server overview links.
    document.addEventListener('click', (event) => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
            !event.target.closest?.('#app aside[aria-label="Navigation"] a[href="/"]')) return;
        event.preventDefault();
        if (location.pathname === '/panel') document.querySelector('#app button[aria-label="Luk menu"]')?.click();
        else location.assign('/panel');
    }, true);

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
