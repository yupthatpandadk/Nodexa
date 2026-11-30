/* Minimal maintenance-safe progress reader; no framework dependency. */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.NodexaUpdateProgress = api;
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
    'use strict';
    function validateSnapshot(data, attemptId, lastTimestamp, lastPercent) {
        if (!data || typeof attemptId !== 'string' || !/^[0-9a-f]{32}$/.test(attemptId) || data.attempt_id !== attemptId) return null;
        if (!Number.isInteger(data.percent) || data.percent < 0 || data.percent > 100 || data.percent < lastPercent) return null;
        if (!['running', 'completed', 'failed'].includes(data.status)) return null;
        if (data.status === 'completed' && data.percent !== 100) return null;
        if (data.status === 'running' && data.percent === 100) return null;
        var timestamp = Date.parse(data.updated_at);
        if (!Number.isFinite(timestamp) || timestamp < lastTimestamp) return null;
        return { percent: data.percent, status: data.status, timestamp: timestamp };
    }
    function stage(percent) {
        if (percent >= 97) return 'Starter Nodexa igen…';
        if (percent >= 93) return 'Kontrollerer filrettigheder…';
        if (percent >= 87) return 'Opdaterer cache…';
        if (percent >= 84) return 'Opdaterer systemkonfiguration…';
        if (percent >= 79) return 'Opdaterer databasestruktur…';
        if (percent >= 68) return 'Bygger frontend…';
        if (percent >= 56) return 'Installerer frontend-afhængigheder…';
        if (percent >= 43) return 'Installerer PHP-afhængigheder…';
        if (percent >= 32) return 'Installerer opdateringsfiler…';
        if (percent >= 25) return 'Vedligeholdelsestilstand…';
        if (percent >= 21) return 'Kontrollerer installationen…';
        if (percent >= 18) return 'Henter opdateringen…';
        if (percent >= 12) return 'Opretter backup…';
        if (percent >= 8) return 'Kontrollerer opdateringsserveren…';
        return 'Forbereder opdatering…';
    }
    function fetchJson(url, timeout) {
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var timer = controller ? setTimeout(function () { controller.abort(); }, timeout) : null;
        var endpoint = new URL(url, window.location.href);
        // A static snapshot must not be served from an old CDN/browser cache.
        endpoint.searchParams.set('_progress', String(Date.now()));
        return fetch(endpoint.toString(), {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
            signal: controller ? controller.signal : undefined
        }).then(function (response) {
            if (response.redirected || [401,403,419].includes(response.status)) {
                var error = new Error('Authentication required');
                error.authRequired = true;
                throw error;
            }
            if (!response.ok) throw new Error('Status unavailable');
            return response.json();
        }).finally(function () { if (timer !== null) clearTimeout(timer); });
    }
    return { validateSnapshot: validateSnapshot, stage: stage, fetchJson: fetchJson };
});
