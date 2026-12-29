(() => {
    'use strict';
    // Send only a coarse topic, never the URL, page HTML, customer records or IDs.
    function platformModule() {
        const path = window.location.pathname;
        if (/^\/admin\/(store|invoice-settings|operations|wallet|accounting)(\/|$)/.test(path)) return 'admin-billing';
        if (/^\/admin\/(nodes|network|proxmox)(\/|$)/.test(path)) return 'admin-nodes';
        if (/^\/admin\/databases(\/|$)/.test(path)) return 'admin-database';
        if (/^\/admin\/(updates|backups)(\/|$)/.test(path)) return 'admin-updates';
        if (/^\/server(\/|$)/.test(path)) return 'game-panel';
        if (/^\/(client\/(billing|invoices|wallet|quotes)|billing|cart)(\/|$)/.test(path)) return 'billing';
        if (/^\/(client\/tickets|support|knowledgebase)(\/|$)/.test(path)) return 'support';
        if (/^\/client(\/|$)/.test(path)) return 'services';
        return 'storefront';
    }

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
            if (server.value === 'all') {
                const greeting = thread.querySelector('.nxai-welcome');
                if (greeting) {
                    greeting.querySelector('p').textContent = 'Undersøg alle servere, du har adgang til.';
                    const suggestions = greeting.querySelector('.nxai-suggestions');
                    if (suggestions) {
                        suggestions.replaceChildren();
                        for (const [label, command] of [['Status', '/status'], ['Offline', '/offline'], ['RAM', '/ram'], ['CPU', '/cpu'], ['Minecraft', '/minecraft'], ['Logs', '/logs'], ['Plugins', '/plugins'], ['Noder', '/nodes'], ['Start offline', '/start-offline']]) {
                            const button = document.createElement('button');
                            button.type = 'button'; button.dataset.nxaiPrompt = command; button.textContent = label;
                            suggestions.append(button);
                        }
                    }
                }
            }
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
            addSources(article, sources);
            thread.append(article);
            thread.scrollTop = thread.scrollHeight;
            return text;
        }
        function addSources(article, sources) {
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
        }
        const headers = () => ({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf.content });
        function remember(question, answer) {
            history = [...history, { role: 'user', content: question.slice(0, 2000) }, { role: 'assistant', content: answer.slice(0, 2000) }].slice(-6);
        }
        function confirmation(proposal, scope = server.value) {
            if (!proposal || !root.dataset.nxaiConfirm || (scope !== 'all' && proposal.uuid !== scope) || scope !== server.value ||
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
                if (busy || scope !== server.value || !consent.checked || !card.isConnected) return;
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
        function startCandidate(row, container) {
            if (typeof row.start_uuid !== 'string') return;
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = 'Forbered start: ' + row.name;
            container.append(button);
            button.addEventListener('click', async () => {
                if (busy || server.value !== 'all' || !consent.checked || !button.isConnected) return;
                busy = true;
                button.disabled = send.disabled = clear.disabled = server.disabled = input.disabled = true;
                try {
                    const response = await fetch(root.dataset.endpoint, {
                        method: 'POST', credentials: 'same-origin', headers: headers(),
                        body: JSON.stringify({ message: '/start', consent: true, server: row.start_uuid, history: [], stream: false })
                    });
                    const data = await response.json();
                    if (!response.ok || data.confirmation?.uuid !== row.start_uuid || data.confirmation.action !== 'start') throw new Error('Rejected');
                    confirmation(data.confirmation, 'all');
                } catch (_) {
                    status.textContent = 'Start kunne ikke forberedes. Kontrollér rettigheder og serverstatus.';
                } finally {
                    busy = false;
                    button.disabled = send.disabled = clear.disabled = server.disabled = input.disabled = false;
                }
            });
        }
        async function globalScan(question) {
            if (!root.dataset.nxaiGlobal) throw new Error('Global endpoint unavailable');
            append('user', question);
            const target = append('assistant', 'Undersøger servere…');
            const actions = document.createElement('div');
            actions.className = 'nxai-suggestions';
            target.parentElement.append(actions);
            const rows = [];
            let cursor = 0, mode = '', finished = false;
            const labels = { running: 'Online', offline: 'Offline', starting: 'Starter', stopping: 'Stopper', unknown: 'Ukendt', checked: 'Kontrolleret' };
            const render = () => {
                let visible = rows.filter(row => !['offline', 'start-offline'].includes(mode) || ['offline', 'unknown'].includes(row.state));
                if (mode === 'ram' || mode === 'cpu') visible = [...visible].sort((a, b) => (b[mode] ?? -1) - (a[mode] ?? -1));
                const lines = visible.map(row => {
                    let line = row.name + ' — ' + (labels[row.state] || 'Ukendt');
                    if (row.node) line += ' (' + row.node + ')';
                    if (row.ram != null) line += ' | RAM: ' + row.ram + ' MiB' + (row.ram_limit > 0 ? ' / ' + row.ram_limit + ' MiB (' + Math.round(row.ram / row.ram_limit * 100) + '%)' : '');
                    if (row.cpu != null) line += ' | CPU: ' + row.cpu + '%';
                    if (row.detail) line += ' | ' + row.detail;
                    return line;
                });
                const count = key => rows.filter(row => row.state === key).length;
                const summary = rows.length + ' servere fundet: ' + count('running') + ' online, ' + count('offline') + ' offline, ' + (count('starting') + count('stopping')) + ' i overgang, ' + count('checked') + ' undersøgt, ' + count('unknown') + ' ukendt.';
                if (mode === 'nodes') {
                    const nodes = new Map();
                    for (const row of rows) {
                        if (!row.node) continue;
                        const n = nodes.get(row.node) || { ram: 0, cpu: 0, ramCount: 0, cpuCount: 0, count: 0 };
                        n.count++;
                        if (row.ram != null) { n.ram += row.ram; n.ramCount++; }
                        if (row.cpu != null) { n.cpu += row.cpu; n.cpuCount++; }
                        nodes.set(row.node, n);
                    }
                    lines.unshift('Målt spilserverforbrug pr. node (ikke værtens totale belastning):', ...Array.from(nodes, ([name, n]) => name + ': RAM ' + (n.ramCount ? n.ram.toFixed(1) + ' MiB' : 'ukendt') + ' (' + n.ramCount + '/' + n.count + '), CPU ' + (n.cpuCount ? n.cpu.toFixed(1) + '%' : 'ukendt') + ' (' + n.cpuCount + '/' + n.count + ')'), '');
                }
                target.textContent = (finished ? 'Analyse afsluttet.' : 'Foreløbig analyse – ikke alle servere kontrolleret endnu.') + '\n' + summary + '\n\n' + (lines.join('\n') || 'Ingen match blandt kontrollerede servere.');
                thread.scrollTop = thread.scrollHeight;
            };
            const scan = async () => {
                for (let page = 0; page < 60; page++) {
                    if (!consent.checked || !target.isConnected) break;
                    status.textContent = 'Kontrollerer servere… (' + rows.length + ' fundet)';
                    const response = await fetch(root.dataset.nxaiGlobal, {
                        method: 'POST', credentials: 'same-origin', headers: headers(),
                        body: JSON.stringify({ message: question, cursor, consent: true })
                    });
                    if (!response.ok) {
                        status.textContent = response.status === 429 ? 'Analysepausen: prøv Fortsæt om lidt.' : response.status === 403 ? 'Funktionen er deaktiveret, eller du mangler rettigheder.' : 'Analysen blev afbrudt.';
                        return response.status !== 403;
                    }
                    const data = await response.json();
                    if (typeof data.answer === 'string') { target.textContent = data.answer; finished = true; return false; }
                    if (!Array.isArray(data.rows)) throw new Error('Invalid scan response');
                    mode = data.mode;
                    for (const row of data.rows) {
                        rows.push(row);
                        startCandidate(row, actions);
                    }
                    finished = data.next_cursor === null;
                    render();
                    if (finished) { status.textContent = ''; return false; }
                    if (!Number.isInteger(data.next_cursor) || data.next_cursor <= cursor) throw new Error('Invalid cursor');
                    cursor = data.next_cursor;
                }
                return true;
            };
            const resume = document.createElement('button');
            resume.type = 'button'; resume.textContent = 'Fortsæt analyse';
            const run = async () => {
                let more = false;
                try { more = await scan(); }
                catch (_) { status.textContent = 'Forbindelsen blev afbrudt. Fortsæt fra sidste gennemførte batch.'; more = true; }
                if (more && target.isConnected) {
                    if (!status.textContent) status.textContent = 'Analysen er på pause. Fortsæt for at undersøge resten.';
                    actions.append(resume);
                }
            };
            resume.addEventListener('click', async () => {
                if (busy || !consent.checked || server.value !== 'all') return;
                resume.remove();
                busy = true;
                send.disabled = clear.disabled = server.disabled = input.disabled = true;
                try { await run(); } finally {
                    busy = false;
                    send.disabled = clear.disabled = server.disabled = input.disabled = false;
                }
            });
            await run();
        }
        async function consumeStream(response, question) {
            if (!response.body) throw new Error('No stream body');
            const target = append('assistant', 'Nodexa AI tænker…');
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let pending = '', answer = '', complete = false;
            const receive = (line) => {
                if (!line.trim()) return;
                const event = JSON.parse(line);
                if (event.error) throw new Error('Incomplete response');
                if (event.fallback === true) status.textContent = 'Streaming ikke tilgængelig. Afventer almindeligt svar…';
                if (typeof event.delta === 'string' && event.delta !== '') {
                    const follow = thread.scrollHeight - thread.scrollTop - thread.clientHeight < 72;
                    answer += event.delta;
                    if (answer.length > 40000) throw new Error('Response too long');
                    target.textContent = answer;
                    status.textContent = 'Nodexa AI skriver…';
                    if (follow) thread.scrollTop = thread.scrollHeight;
                }
                if (event.done === true) {
                    if (!answer.trim()) throw new Error('Empty answer');
                    complete = true;
                    if (Array.isArray(event.sources)) addSources(target.parentElement, event.sources);
                }
            };
            try {
                while (!complete) {
                    const { value, done } = await reader.read();
                    pending += decoder.decode(value, { stream: !done });
                    const lines = pending.split('\n');
                    pending = lines.pop();
                    for (const line of lines) {
                        receive(line);
                        if (complete) break;
                    }
                    if (pending.length > 65536) throw new Error('Invalid stream');
                    if (done) {
                        if (!complete && pending.trim()) receive(pending);
                        break;
                    }
                }
                if (!complete) throw new Error('Incomplete response');
                remember(question, answer);
            } catch (_) {
                target.textContent = answer ? answer + '\n[Svaret blev afbrudt. Du kan prøve igen.]' : 'Kunne ikke få et AI-svar. Prøv igen.';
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
                if (server.value === 'all') {
                    await globalScan(question);
                    input.value = '';
                    return;
                }
                append('user', question);
                const response = await fetch(root.dataset.endpoint, {
                    method: 'POST', credentials: 'same-origin',
                    headers: headers(),
                    body: JSON.stringify({ message: question, server: server.value || null, consent: true, history, stream: root.dataset.nxaiStreaming === '1', module: platformModule() })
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
