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
            return text;
        }
        const headers = () => ({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf.content });
        function remember(question, answer) {
            history = [...history, { role: 'user', content: question.slice(0, 2000) }, { role: 'assistant', content: answer.slice(0, 2000) }].slice(-6);
        }
        function confirmation(proposal) {
            if (!proposal || !root.dataset.nxaiConfirm || proposal.uuid !== server.value ||
                typeof proposal.token !== 'string' || typeof proposal.server !== 'string') return;
            const labels = { start: 'Start', stop: 'Stop', restart: 'Genstart' };
            if (!Object.hasOwn(labels, proposal.action)) return;
            const card = document.createElement('article');
            card.className = 'nxai-message nxai-confirm';
            const title = document.createElement('strong');
            title.textContent = labels[proposal.action] + ': ' + proposal.server;
            const details = document.createElement('p');
            details.textContent = 'Spillere kan blive afbrudt. Bekræft inden for 2 minutter.';
            const actions = document.createElement('div');
            actions.className = 'nxai-suggestions';
            const yes = document.createElement('button');
            yes.type = 'button'; yes.textContent = 'Bekræft ' + labels[proposal.action].toLowerCase();
            const no = document.createElement('button');
            no.type = 'button'; no.textContent = 'Annuller';
            actions.append(yes, no); card.append(title, details, actions); thread.append(card);
            thread.scrollTop = thread.scrollHeight;
            no.addEventListener('click', () => card.remove());
            yes.addEventListener('click', async () => {
                if (busy || proposal.uuid !== server.value || !consent.checked || !card.isConnected) return;
                busy = true;
                yes.disabled = no.disabled = send.disabled = clear.disabled = server.disabled = input.disabled = true;
                status.textContent = 'Sender handling til serveren…';
                try {
                    const response = await fetch(root.dataset.nxaiConfirm, {
                        method: 'POST', credentials: 'same-origin', headers: headers(),
                        body: JSON.stringify({ token: proposal.token, server: proposal.uuid, consent: true })
                    });
                    const data = await response.json();
                    append('assistant', response.ok && typeof data.answer === 'string' ? data.answer :
                        'Handlingen kunne ikke bekræftes. Kontrollér serverstatus, før du prøver igen.');
                } catch (_) {
                    append('assistant', 'Forbindelsen blev afbrudt. Kontrollér serverstatus, før du prøver igen.');
                } finally {
                    card.remove(); busy = false; status.textContent = '';
                    send.disabled = clear.disabled = server.disabled = input.disabled = false;
                }
            });
        }
        async function consumeStream(response, question) {
            if (!response.body) throw new Error('No stream body');
            append('user', question);
            const target = append('assistant', '');
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let pending = '', answer = '', complete = false;
            try {
                for (;;) {
                    const { value, done } = await reader.read();
                    pending += decoder.decode(value, { stream: !done });
                    const lines = pending.split('\n');
                    pending = lines.pop();
                    for (const line of lines) {
                        if (!line.trim()) continue;
                        const event = JSON.parse(line);
                        if (event.error) throw new Error('Incomplete response');
                        if (typeof event.delta === 'string') {
                            answer += event.delta; target.textContent = answer;
                            thread.scrollTop = thread.scrollHeight;
                        }
                        if (event.done === true) {
                            complete = true;
                            if (Array.isArray(event.sources) && event.sources.length) {
                                // Reuse the audited link rendering, replacing the streamed bubble.
                                target.parentElement.remove();
                                append('assistant', answer, event.sources);
                            }
                        }
                    }
                    if (done) break;
                }
                if (!complete) throw new Error('Incomplete response');
                remember(question, answer);
            } catch (_) {
                target.textContent = answer + '\n[Svaret blev afbrudt.]';
                throw _;
            } finally {
                reader.cancel().catch(() => {});
            }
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
                    headers: headers(),
                    body: JSON.stringify({ message: question, server: server.value || null, consent: true, history, stream: root.dataset.nxaiStreaming === '1' })
                });
                if (response.ok && response.headers.get('content-type')?.includes('application/x-ndjson')) {
                    await consumeStream(response, question);
                    input.value = '';
                    status.textContent = '';
                    return;
                }
                const data = await response.json();
                if (!response.ok || typeof data.answer !== 'string') {
                    status.textContent = response.status === 419 ? 'Genindlæs siden og prøv igen.' :
                        response.status === 429 ? 'AI er optaget. Prøv igen om lidt.' : response.status === 403 ? 'Funktionen er deaktiveret, eller du mangler servertilladelse.' : 'Kunne ikke få svar. Prøv igen eller opret en ticket.';
                    return;
                }
                append('user', question);
                append('assistant', data.answer, Array.isArray(data.sources) ? data.sources : []);
                remember(question, data.answer);
                if (data.confirmation) confirmation(data.confirmation);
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
