(() => {
    'use strict';
    function init(root) {
        if (root.dataset.nxaiInitialized) return;
        const form = root.querySelector('[data-nxai-form]');
        const thread = root.querySelector('[data-nxai-thread]');
        const input = root.querySelector('[data-nxai-input], #nxai-message');
        const server = root.querySelector('[data-nxai-server], #nxai-server');
        const consent = root.querySelector('[data-nxai-consent]');
        const send = root.querySelector('[data-nxai-send]');
        const clear = root.querySelector('[data-nxai-clear]');
        const status = root.querySelector('[data-nxai-status]');
        const csrf = document.querySelector('meta[name="csrf-token"]');
        if (!form || !csrf || !thread || !input || !server || !consent || !send || !clear || !status) return;
        root.dataset.nxaiInitialized = 'true';
        const welcome = thread.firstElementChild.cloneNode(true);
        let history = [];
        let busy = false;
        const launcher = root.querySelector('[data-nxai-launcher]');
        const panel = root.querySelector('.nxai-popup-panel');
        const close = root.querySelector('[data-nxai-close]');
        let contextLoaded = false;
        let contextLoading = false;
    
        async function loadContext() {
            if (contextLoaded || contextLoading || !root.dataset.nxaiContext) return;
            contextLoading = true;
            try {
                const response = await fetch(root.dataset.nxaiContext, {
                    credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store'
                });
                if (!response.ok) return;
                const data = await response.json();
                if (!Array.isArray(data.servers)) return;
                for (const entry of data.servers) {
                    if (typeof entry.uuid !== 'string' || typeof entry.name !== 'string') continue;
                    const option = document.createElement('option');
                    option.value = entry.uuid;
                    option.textContent = entry.name;
                    server.append(option);
                }
                contextLoaded = true;
            } catch (_) {
                // General support remains usable if the optional server list fails.
            } finally {
                contextLoading = false;
            }
        }
    
        function setOpen(open) {
            if (!launcher || !panel || !close) return;
            panel.hidden = !open;
            launcher.setAttribute('aria-expanded', String(open));
            launcher.setAttribute('aria-label', open ? 'Minimer Nodexa AI' : 'Åbn Nodexa AI');
            if (open) {
                loadContext();
                thread.scrollTop = thread.scrollHeight;
                close.focus();
            } else {
                launcher.focus();
            }
        }
        if (launcher && panel && close) {
            launcher.addEventListener('click', () => setOpen(panel.hidden));
            close.addEventListener('click', () => setOpen(false));
            root.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !panel.hidden) {
                    event.preventDefault();
                    event.stopPropagation();
                    setOpen(false);
                }
            });
        }
    
        function reset() {
            history = [];
            thread.replaceChildren(welcome.cloneNode(true));
            status.textContent = '';
            input.value = '';
        }
        function append(role, content, sources = []) {
            thread.querySelector('.nxai-welcome')?.remove();
            const article = document.createElement('article');
            article.className = 'nxai-message';
            article.dataset.role = role;
            const label = document.createElement('strong');
            label.textContent = role === 'user' ? 'Dig' : 'Nodexa AI';
            const text = document.createElement('p');
            text.textContent = content;
            article.append(label, text);
            if (sources.length) {
                const list = document.createElement('ul');
                for (const source of sources) {
                    try {
                        const url = new URL(source.url, location.href);
                        if (url.origin !== location.origin) continue;
                        const item = document.createElement('li');
                        const link = document.createElement('a');
                        link.href = url.href;
                        link.textContent = source.title;
                        item.append(link);
                        list.append(item);
                    } catch (_) { /* Ignore malformed source links. */ }
                }
                if (list.childElementCount) article.append(list);
            }
            thread.append(article);
            thread.scrollTop = thread.scrollHeight;
        }
        clear.addEventListener('click', reset);
        server.addEventListener('change', reset);
        thread.addEventListener('click', (event) => {
            const button = event.target.closest('[data-nxai-prompt]');
            if (button && !busy) {
                input.value = button.dataset.nxaiPrompt;
                input.focus();
            }
        });
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const question = input.value.trim();
            if (busy || !question || !consent.checked) return;
            busy = true;
            send.disabled = clear.disabled = server.disabled = input.disabled = true;
            status.textContent = 'Nodexa AI tænker…';
            try {
                const response = await fetch(root.dataset.endpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf.content },
                    body: JSON.stringify({ message: question, server: server.value || null, consent: true, history })
                });
                const data = await response.json();
                if (!response.ok || typeof data.answer !== 'string') {
                    status.textContent = response.status === 419 ? 'Genindlæs siden og prøv igen.' :
                        response.status === 429 ? 'AI er optaget. Prøv igen om lidt.' : 'Kunne ikke få svar. Prøv igen eller opret en ticket.';
                    return;
                }
                append('user', question);
                append('assistant', data.answer, Array.isArray(data.sources) ? data.sources : []);
                history = [...history, { role: 'user', content: question.slice(0, 2000) }, { role: 'assistant', content: data.answer.slice(0, 2000) }].slice(-6);
                input.value = '';
                status.textContent = '';
            } catch (_) {
                status.textContent = 'Forbindelsen fejlede. Prøv igen.';
            } finally {
                busy = false;
                send.disabled = clear.disabled = server.disabled = input.disabled = false;
                if (!panel || !panel.hidden) input.focus();
            }
        });
    }
    document.querySelectorAll('[data-nxai]').forEach(init);
})();
