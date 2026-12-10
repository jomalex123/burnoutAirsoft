(function () {
    'use strict';
    var cleanup;

    window.initMapaEquipoPage = function () {
        if (cleanup) cleanup();
        var root = document.querySelector('[data-hq-player-map]');
        if (!root || root.dataset.hqReady) return;
        root.dataset.hqReady = 'true';
        var status = root.querySelector('[data-hq-player-map-status]');
        var content = root.querySelector('[data-hq-player-map-content]');
        var map = window.burnoutCreateMap(root.querySelector('[data-burnout-map]'));
        var controller = new AbortController();
        var timer, signature = '';

        async function request(action, fields, post) {
            var params = new URLSearchParams(Object.assign({ action: action, view: 'map' }, fields));
            if (post) params.set('csrf_token', root.dataset.hqCsrf);
            var response = await fetch('hq_api.php' + (post ? '' : '?' + params), {
                method: post ? 'POST' : 'GET',
                body: post ? params : undefined,
                cache: 'no-store',
                referrerPolicy: 'no-referrer',
                signal: controller.signal
            });
            var result = await response.json();
            if (!response.ok) {
                var error = new Error(result.error || 'No se ha podido abrir el mapa.');
                error.status = response.status;
                throw error;
            }
            return result;
        }

        async function refresh() {
            var result = await request('team_map', { metadata: '1' });
            var current = result.mission_map;
            var next = current ? current.mission_id + ':' + current.version : '';
            if (next !== signature) {
                var saved = current ? (await request('team_map')).mission_map : null;
                await map.setAnnotations(saved?.annotations || null);
                signature = saved ? saved.mission_id + ':' + saved.version : '';
            }
            if (!root.isConnected) return;
            content.hidden = false;
            status.hidden = true;
            timer = window.setTimeout(poll, 5000);
        }

        async function showError(error) {
            if (!root.isConnected) return;
            await map.setAnnotations(null);
            signature = '';
            if (document.fullscreenElement === map.root) document.exitFullscreen().catch(function () {});
            content.hidden = true;
            status.textContent = error.status === 401
                ? 'Abre el enlace con un código de equipo vigente.'
                : error.status ? error.message : 'No se ha podido conectar con HQ.';
            status.hidden = false;
        }

        async function poll() {
            try {
                await refresh();
            } catch (error) {
                await showError(error);
                if (root.isConnected && (!error.status || error.status >= 500)) timer = window.setTimeout(poll, 5000);
            }
        }

        async function start() {
            var url = new URL(window.location.href);
            var fragment = new URLSearchParams(url.hash.slice(1));
            var code = fragment.get('codigo') ?? url.searchParams.get('codigo');
            if (code !== null) {
                url.searchParams.delete('codigo');
                if (fragment.has('codigo')) url.hash = '';
                window.history.replaceState(window.history.state, '', url.href);
                try {
                    await request('login', { code: code.trim().toUpperCase() }, true);
                } catch (error) {
                    await showError(error);
                    return;
                }
            }
            await poll();
        }

        timer = window.setTimeout(start, 0);
        cleanup = function () {
            if (root.isConnected) return;
            window.clearTimeout(timer);
            controller.abort();
            cleanup = null;
        };
    };

    if (!window.__burnoutLoadingPageScript) document.addEventListener('DOMContentLoaded', window.initMapaEquipoPage);
})();
