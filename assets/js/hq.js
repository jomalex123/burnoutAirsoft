(function () {
    'use strict';
    window.initHqPage = function () {
        if (window.initHqPage.cleanup) window.initHqPage.cleanup();
        var root = document.querySelector('[data-hq-console]');
        if (!root || root.dataset.hqReady) return;
        root.dataset.hqReady = 'true';
        var teamView = root.dataset.hqMode === 'team';
        var operationId = teamView ? Number(new URLSearchParams(window.location.search).get('operacion')) || 0 : 0;
        var missionTeam = 'alpha', missionCards = new Map(), scriptSignature = '', scriptMissions = [];
        var scriptTeam = root.querySelector('[data-hq-script-team]'), selectedScriptMission = 0;
        var channel = 'alpha', section = teamView ? 'canales' : 'mapa';
        var cursor = 0, generation = 0, signature = '', timer, connected = false, connectionFailed = false, operation, operations = [];
        var selectionGeneration = 0;
        var rosterSignature = '';
        var teamMapSignature = '', teamMapVersion = 0;
        function clearTeamMissionMap() {
            teamMapVersion++; teamMapSignature = '';
            var map = root.querySelector('#hq-team-map');
            if (map && map.burnoutMap) map.burnoutMap.setAnnotations(null);
        }
        async function updateTeamMissionMap(current, requestGeneration) {
            if (!teamView) return;
            var map = root.querySelector('#hq-team-map');
            if (!map) return;
            var component = window.burnoutCreateMap(map);
            var key = current ? operationId + ':' + current.mission_id + ':' + current.version : 'empty';
            if (key === teamMapSignature) return;
            var version = ++teamMapVersion;
            await component.setAnnotations(null);
            teamMapSignature = '';
            if (current && current.version) {
                var response = await api('team_map');
                if (!root.isConnected || version !== teamMapVersion || requestGeneration !== generation) return;
                var saved = response.mission_map;
                if (!saved || saved.mission_id !== current.mission_id || saved.version !== current.version) return;
                await component.setAnnotations(saved.annotations);
            }
            if (root.isConnected && version === teamMapVersion && requestGeneration === generation) teamMapSignature = key;
        }
        var rosterBusy = false;
        var teamRoster = [], rolePlayer = null, roleOpener = null;
        var rolePopup = root.querySelector('[data-hq-role-popup]');
        var playerGroups = [], selectedPlayerGroup = 0, playersSignature = '', playersBusy = false, playersGeneration = 0;
        var staffOpener = root.querySelector('[data-hq-staff-open]');
        var staffPopup = root.querySelector('[data-hq-staff-popup]');
        var staffForm = staffPopup?.querySelector('[data-hq-staff-form]');
        var attendanceOpener = root.querySelector('[data-hq-attendance-open]');
        var attendancePopup = root.querySelector('[data-hq-attendance-popup]');
        var statusLabels = { draft: 'Pendiente', active: 'En curso', completed: 'Completada', failed: 'Fallida' };
        var feedback = root.querySelector('[data-hq-feedback]');
        var signal = root.querySelector('[data-hq-signal]');
        var catalog = [], catalogCategories = [], catalogGeneration = 0, importTarget = null, importOpener = null, importing = false;
        var importPopup = root.querySelector('[data-hq-import-popup]');
        var filterPopup = root.querySelector('[data-hq-catalog-filter-popup]');
        var filterOpener = null;
        var catalogEditor = root.querySelector('[data-hq-catalog-editor-popup]'), catalogEditorOpener = null, catalogEditorVersion = 0;
        var speechButton = root.querySelector('[data-hq-mission-speech]');
        var speechEngine = window.speechSynthesis, speechActive = false, speechVersion = 0, speechUtterance = null;
        var speechVoiceCleanup = null;
        function stopMissionSpeech() {
            speechVersion++;
            if (speechVoiceCleanup) speechVoiceCleanup();
            if (speechActive && speechEngine) speechEngine.cancel();
            speechActive = false; speechUtterance = null;
            if (speechButton) {
                speechButton.classList.remove('is-active'); speechButton.setAttribute('aria-pressed', 'false');
                speechButton.title = 'Leer guion'; speechButton.setAttribute('aria-label', 'Leer guion');
            }
        }
        function missionSpeechChunks(text) {
            var chunks = [], remaining = text.trim();
            while (remaining.length) {
                var end = Math.min(220, remaining.length);
                if (end < remaining.length) {
                    var sentence = remaining.slice(0, end).match(/[.!?;:\n]\s+/g);
                    if (sentence) {
                        var marker = sentence[sentence.length - 1];
                        end = remaining.slice(0, end).lastIndexOf(marker) + marker.length;
                    } else {
                        var space = remaining.lastIndexOf(' ', end); if (space > 0) end = space;
                    }
                }
                chunks.push(remaining.slice(0, end).trim()); remaining = remaining.slice(end).trim();
            }
            return chunks;
        }
        async function readMissionSpeech(button, text) {
            if (speechActive && (!button || button === speechButton)) { stopMissionSpeech(); return; }
            stopMissionSpeech();
            speechButton = button || root.querySelector('[data-hq-mission-speech]');
            var message = teamView ? feedback : catalogEditor.querySelector('[data-hq-catalog-editor-feedback]');
            function fail(text) { stopMissionSpeech(); message.textContent = text; message.classList.add('is-error'); }
            if (!speechEngine || !window.SpeechSynthesisUtterance) { fail('Este navegador no permite leer el guion en voz alta.'); return; }
            text = (text === undefined ? catalogEditor.querySelector('[name="briefing"]').value : text).trim();
            if (!text) { fail('Escribe el guion antes de escucharlo.'); return; }
            message.textContent = ''; message.classList.remove('is-error');
            speechActive = true;
            var version = ++speechVersion;
            speechButton.classList.add('is-active'); speechButton.setAttribute('aria-pressed', 'true');
            speechButton.title = 'Detener lectura'; speechButton.setAttribute('aria-label', 'Detener lectura');
            var voices = speechEngine.getVoices();
            if (!voices.length) voices = await new Promise(function (resolve) {
                var timer;
                function finish() {
                    window.clearTimeout(timer); speechEngine.removeEventListener('voiceschanged', changed);
                    speechVoiceCleanup = null; resolve(speechEngine.getVoices());
                }
                function changed() { if (speechEngine.getVoices().length) finish(); }
                speechVoiceCleanup = finish;
                speechEngine.addEventListener('voiceschanged', changed);
                timer = window.setTimeout(finish, 2000);
                changed();
            });
            if (version !== speechVersion || !root.isConnected) return;
            var spanish = voices.filter(function (voice) {
                var name = voice.name.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                return voice.lang.replace('_', '-').toLowerCase() === 'es-es' && /\b(pablo|alvaro|jorge|enrique|andres|antonio|diego|manuel|carlos|miguel|raul|sergio|david|male|masculina|masculino)\b/.test(name);
            });
            spanish.sort(function (a, b) { return Number(b.localService) - Number(a.localService) || Number(b.default) - Number(a.default); });
            if (!spanish.length) { fail('No hay una voz masculina de castellano de España disponible. Instala una voz masculina es-ES, como Pablo, para escuchar el guion.'); return; }
            var chunks = missionSpeechChunks(text), index = 0;
            function next() {
                if (version !== speechVersion || !root.isConnected) return;
                if (index >= chunks.length) { stopMissionSpeech(); return; }
                speechUtterance = new window.SpeechSynthesisUtterance(chunks[index++]);
                speechUtterance.voice = spanish[0]; speechUtterance.lang = 'es-ES';
                speechUtterance.rate = .92; speechUtterance.pitch = .85; speechUtterance.volume = 1;
                speechUtterance.onend = next;
                speechUtterance.onerror = function () { if (version === speechVersion) fail('No se ha podido reproducir el guion. Vuelve a intentarlo.'); };
                try { speechEngine.speak(speechUtterance); } catch (error) { fail('No se ha podido reproducir el guion. Vuelve a intentarlo.'); }
            }
            next();
        }
        var catalogDelete = root.querySelector('[data-hq-catalog-delete-popup]'), catalogDeleteId = 0, catalogDeleteOpener = null, catalogDeleting = false;
        var scriptRemovePopup = root.querySelector('[data-hq-script-remove-popup]');
        var scriptRemoveResolve = null, scriptRemoveOpener = null;
        function closeScriptRemove(accepted) {
            if (!scriptRemoveResolve) return;
            var resolve = scriptRemoveResolve, opener = scriptRemoveOpener;
            scriptRemoveResolve = null;
            scriptRemoveOpener = null;
            scriptRemovePopup.classList.remove('is-open');
            scriptRemovePopup.setAttribute('aria-hidden', 'true');
            if (!root.querySelector('.burnout-popup.is-open')) document.body.classList.remove('burnout-popup-open');
            if (root.isConnected) {
                var button = opener.isConnected ? opener : root.querySelector('[data-hq-script-action="remove"][data-hq-script-mission="' + opener.dataset.hqScriptMission + '"]');
                (!accepted && button && !button.disabled ? button : scriptTeam).focus();
            }
            resolve(accepted === true);
        }
        function confirmScriptRemove(mission, button) {
            if (scriptRemoveResolve) return Promise.resolve(false);
            scriptRemoveOpener = button;
            scriptRemovePopup.querySelector('[data-hq-script-remove-name]').textContent = mission.title;
            scriptRemovePopup.classList.add('is-open');
            scriptRemovePopup.setAttribute('aria-hidden', 'false');
            document.body.classList.add('burnout-popup-open');
            scriptRemovePopup.querySelector('.burnout-popup__actions [data-hq-script-remove-close]').focus();
            return new Promise(function (resolve) { scriptRemoveResolve = resolve; });
        }
        var accessPopup = root.querySelector('[data-hq-access-popup]'), accessResolve = null;
        var accessView = root.querySelector('[data-hq-access-view]'), accessOpener = null, accessVersion = 0;
        var accessOutput = accessView?.querySelector('[data-hq-access-code]');
        var accessGenerate = accessView?.querySelector('[data-hq-access-generate]');
        var accessMap = accessView?.querySelector('[data-hq-access-map]');
        var accessQr = accessView?.querySelector('[data-hq-access-qr]');
        var accessQrPopup = root.querySelector('[data-hq-access-qr-popup]');
        var accessQrImage = accessQrPopup?.querySelector('[data-hq-access-qr-image]');
        var accessCode = '';
        function accessMapUrl() {
            var url = new URL('mapa_equipo.php', document.baseURI);
            url.searchParams.set('codigo', accessCode);
            return url.href;
        }
        function closeAccessQr(restoreView) {
            if (!accessQrPopup.classList.contains('is-open')) return;
            accessQrPopup.classList.remove('is-open');
            accessQrPopup.setAttribute('aria-hidden', 'true');
            accessQrImage.hidden = true;
            accessQrImage.removeAttribute('src');
            if (restoreView) {
                setAccessView(true);
                accessQr.focus();
            }
        }
        function setAccessView(open) {
            accessView.classList.toggle('is-open', open);
            accessView.setAttribute('aria-hidden', String(!open));
            if (open) document.body.classList.add('burnout-popup-open');
        }
        function closeAccessView() {
            if (!accessOpener) return;
            var opener = accessOpener;
            accessOpener = null;
            accessVersion++;
            closeAccessQr(false);
            closeAccessConfirm(false);
            setAccessView(false);
            accessOutput.textContent = '';
            accessCode = '';
            accessMap.disabled = true;
            accessQr.disabled = true;
            if (!root.querySelector('.burnout-popup.is-open')) document.body.classList.remove('burnout-popup-open');
            if (opener.isConnected) opener.focus();
        }
        async function openAccessView(button) {
            accessOpener = button;
            accessView.querySelector('[data-hq-access-title]').textContent = button.dataset.hqAccess === 'alpha' ? 'Código Alpha' : 'Código Bravo';
            setAccessView(true);
            accessView.querySelector('.burnout-popup__actions [data-hq-access-view-close]').focus();
            await loadAccessCode(false);
        }
        async function loadAccessCode(generate) {
            var version = ++accessVersion;
            var team = accessOpener.dataset.hqAccess;
            if (generate) accessView.querySelector('.burnout-popup__actions [data-hq-access-view-close]').focus();
            accessGenerate.disabled = true;
            accessCode = '';
            accessMap.disabled = true;
            accessQr.disabled = true;
            accessOutput.textContent = generate ? 'Generando código…' : 'Consultando código…';
            try {
                var result = await api(generate ? 'access' : 'access_view', { team: team }, generate);
                if (version !== accessVersion || !root.isConnected) return;
                accessCode = result.code || '';
                accessMap.disabled = !accessCode;
                accessQr.disabled = !accessCode;
                accessOutput.textContent = result.code || (result.has_code
                    ? 'El código vigente se generó en otra sesión. Puedes generar uno nuevo.'
                    : 'Este equipo todavía no tiene código.');
            } catch (error) {
                if (version === accessVersion && root.isConnected) accessOutput.textContent = error.message;
            } finally {
                if (version === accessVersion && root.isConnected) accessGenerate.disabled = false;
            }
        }
        function closeAccessConfirm(accepted) {
            if (!accessResolve) return;
            var resolve = accessResolve; accessResolve = null;
            accessPopup.classList.remove('is-open'); accessPopup.setAttribute('aria-hidden', 'true');
            if (!root.querySelector('.burnout-popup.is-open')) document.body.classList.remove('burnout-popup-open');
            if (accessOpener && root.isConnected) {
                setAccessView(true);
                accessGenerate.focus();
            }
            resolve(accepted === true);
        }
        function confirmAccess() {
            if (accessResolve) return Promise.resolve(false);
            accessPopup.querySelector('[data-hq-access-confirm-team]').textContent = accessOpener.dataset.hqAccess === 'alpha' ? 'Alpha' : 'Bravo';
            setAccessView(false);
            accessPopup.classList.add('is-open'); accessPopup.setAttribute('aria-hidden', 'false');
            document.body.classList.add('burnout-popup-open');
            accessPopup.querySelector('.burnout-popup__actions [data-hq-access-close]').focus();
            return new Promise(function (resolve) { accessResolve = resolve; });
        }
        var missionMapPopup = root.querySelector('[data-hq-mission-map-popup]');
        var missionMapParent = null, missionMapOpener = null, missionMapId = 0, missionMapApi = null;
        var missionMapOperationId = null;
        var missionMapGeneration = 0, missionMapBusy = false, missionMapReady = false, missionMapDraft = null;
        function mapIcon(button) {
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true');
            var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', 'm10 5-2-1-6 3v14l6-3 8 3 6-3v-5M8 4v14M16 16v5M22 7c0 3-5 7-5 7s-5-4-5-7a5 5 0 0 1 10 0ZM19 7a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z');
            svg.append(path); button.append(svg);
        }
        async function closeMissionMap() {
            if (missionMapBusy) return;
            missionMapGeneration++;
            if (document.fullscreenElement && missionMapPopup.contains(document.fullscreenElement)) await document.exitFullscreen();
            if (missionMapApi) missionMapApi.closePopups();
            missionMapPopup.classList.remove('is-open'); missionMapPopup.setAttribute('aria-hidden', 'true');
            if (missionMapParent) {
                missionMapParent.classList.add('is-open'); missionMapParent.setAttribute('aria-hidden', 'false');
                document.body.classList.add('burnout-popup-open');
            } else {
                document.body.classList.remove('burnout-popup-open');
            }
            if (missionMapOpener && missionMapOpener.isConnected) {
                missionMapOpener.focus();
            } else if (missionMapOperationId !== null && missionMapOperationId === operationId) {
                var button = root.querySelector('[data-hq-script-action="map"][data-hq-script-mission="' + missionMapId + '"]');
                (button || scriptTeam).focus();
            }
        }
        async function openMissionMap(id, editable, opener, { assigned = false, parent = catalogEditor } = {}) {
            if (missionMapBusy) return;
            var request = ++missionMapGeneration;
            missionMapId = Number(id); missionMapOpener = opener;
            missionMapOperationId = assigned ? operationId : null;
            missionMapParent = assigned ? null : parent;
            if (missionMapParent) {
                missionMapParent.classList.remove('is-open'); missionMapParent.setAttribute('aria-hidden', 'true');
            }
            document.body.classList.add('burnout-popup-open');
            missionMapPopup.classList.add('is-open'); missionMapPopup.setAttribute('aria-hidden', 'false');
            var edit = missionMapPopup.querySelector('[data-hq-mission-map-editable]');
            var preview = missionMapPopup.querySelector('[data-hq-mission-map-preview]');
            edit.hidden = !editable; preview.hidden = editable;
            var save = missionMapPopup.querySelector('[data-hq-mission-map-save]');
            save.hidden = !editable; save.disabled = true; missionMapReady = false;
            var message = missionMapPopup.querySelector('[data-hq-mission-map-feedback]');
            message.textContent = 'Cargando mapa…'; message.classList.remove('is-error');
            missionMapPopup.querySelector('button[data-hq-mission-map-close]').focus();
            missionMapApi = window.burnoutCreateMap((editable ? edit : preview).querySelector('[data-burnout-map]'));
            // Ocultar el dibujo anterior mientras se recupera la misión elegida.
            (editable ? edit : preview).style.visibility = 'hidden';
            try {
                var data = { annotations: missionMapDraft };
                if (assigned) data = await api('mission_map_preview', { operation_id: missionMapOperationId, mission_id: missionMapId });
                else if (missionMapId) data = await api('catalog_map', { catalog_id: missionMapId });
                if (!root.isConnected || request !== missionMapGeneration) return;
                await missionMapApi.setAnnotations(data.annotations);
                if (!root.isConnected || request !== missionMapGeneration) return;
                missionMapApi.changeZoom(-3); missionMapReady = true;
                save.disabled = false; message.textContent = '';
                (editable ? edit : preview).style.visibility = '';
            } catch (error) {
                if (request === missionMapGeneration) { message.textContent = error.message; message.classList.add('is-error'); }
            }
        }
        var catalogTables = [];
        function normalizeCatalog(value) { return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es'); }
        function classificationLabel(value) { return value || 'Sin clasificar'; }
        function renderCatalogTable(state) {
            var browser = state.element;
            if (browser.dataset.hqCatalogBrowser === 'import') state.size = 5;
            var search = normalizeCatalog(state.filters.search);
            var items = catalog.filter(function (item) {
                return (!search || normalizeCatalog(item.title + ' ' + item.briefing).includes(search)) &&
                    (!state.filters.category || classificationLabel(item.category) === state.filters.category);
            });
            items.sort(function (first, second) {
                var left = state.sort === 'title' ? first.title : classificationLabel(first[state.sort]);
                var right = state.sort === 'title' ? second.title : classificationLabel(second[state.sort]);
                return state.direction * (left.localeCompare(right, 'es', { sensitivity: 'base' }) || Number(first.id) - Number(second.id));
            });
            var pages = Math.max(1, Math.ceil(items.length / state.size));
            state.page = Math.min(Math.max(state.page, 1), pages);
            var body = browser.querySelector('[data-hq-table-body]'); body.replaceChildren();
            items.slice((state.page - 1) * state.size, state.page * state.size).forEach(function (item) {
                var row = node('tr');
                row.classList.toggle('is-selected', Number(state.selected) === Number(item.id));
                row.dataset.hqCatalogItem = item.id;
                row.tabIndex = 0;
                row.setAttribute('aria-selected', String(Number(state.selected) === Number(item.id)));
                row.setAttribute('aria-label', item.title + ', ' + classificationLabel(item.category));
                row.append(node('td', '', item.title), node('td', '', classificationLabel(item.category)));
                if (browser.dataset.hqCatalogBrowser === 'manage') {
                    var cell = node('td', 'hq-catalog-actions-column'), actions = node('div', 'hq-catalog-row-actions');
                    [['edit', 'Editar misión', 'M15 3l6 6M3 21l2-8L17 1l6 6L11 19z'], ['delete', 'Borrar misión', 'M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7']].forEach(function (action) {
                        var button = node('button'); button.type = 'button'; button.title = action[1]; button.setAttribute('aria-label', action[1] + ': ' + item.title);
                        button.dataset.hqCatalogAction = action[0]; button.dataset.hqCatalogId = item.id;
                        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true');
                        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('d', action[2]); svg.append(path); button.append(svg); actions.append(button);
                    });
                    cell.append(actions); row.append(cell);
                } else {
                    var mapCell = node('td', 'hq-mission-map-column');
                    var mapButton = node('button', 'hq-mission-map-button'); mapButton.type = 'button';
                    mapButton.dataset.hqImportMissionMap = item.id;
                    mapButton.title = 'Editar mapa'; mapButton.setAttribute('aria-label', 'Editar mapa: ' + item.title);
                    mapIcon(mapButton); mapCell.append(mapButton); row.append(mapCell);
                }
                body.append(row);
            });
            if (!items.length) { var row = node('tr'), cell = node('td', 'hq-muted', 'No hay misiones con estos filtros.'); cell.colSpan = 3; row.append(cell); body.append(row); }
            browser.querySelector('[data-hq-table-count]').textContent = items.length + ' de ' + catalog.length + ' misiones';
            var pageButtons = browser.querySelector('[data-hq-table-pages]'); pageButtons.replaceChildren();
            browser.querySelector('[data-hq-table-pagination]').hidden = pages <= 1;
            for (var page = 1; page <= pages; page++) {
                var button = node('button', page === state.page ? 'is-active' : '', String(page));
                button.type = 'button'; button.dataset.hqTablePage = page;
                button.setAttribute('aria-label', 'Página ' + page);
                if (page === state.page) button.setAttribute('aria-current', 'page');
                pageButtons.append(button);
            }
            browser.querySelectorAll('[data-hq-table-sort]').forEach(function (button) {
                var active = button.dataset.hqTableSort === state.sort;
                button.closest('th').setAttribute('aria-sort', active ? state.direction === 1 ? 'ascending' : 'descending' : 'none');
                button.classList.toggle('is-asc', active && state.direction === 1); button.classList.toggle('is-desc', active && state.direction === -1);
            });
        }
        function syncCatalogTables() {
            catalogTables.forEach(function (state) {
                ['category'].forEach(function (field) {
                    var select = state.filterRoot.querySelector('[data-hq-filter="' + field + '"]'), selected = select.value;
                    var options = Array.from(new Set(catalogCategories.concat(['Sin clasificar']))).sort(function (a, b) { return a.localeCompare(b, 'es'); });
                    if (selected && !options.includes(selected)) options.push(selected);
                    select.replaceChildren(node('option', '', field === 'category' ? 'Todas' : 'Todos')); select.firstElementChild.value = '';
                    options.forEach(function (value) { var option = node('option', '', value); option.value = value; select.append(option); }); select.value = selected;
                });
                renderCatalogTable(state);
            });
            var categorySelect = root.querySelector('[data-hq-form="catalog_save"]').elements.category;
            var categories = catalogCategories.slice().sort(function (a, b) { return a.localeCompare(b, 'es'); });
            var selected = categorySelect.value;
            if (selected && !categories.includes(selected)) categories.push(selected);
            categorySelect.replaceChildren(node('option', '', 'Sin clasificar')); categorySelect.firstElementChild.value = '';
            categories.forEach(function (category) { var option = node('option', '', category); option.value = category; categorySelect.append(option); });
            categorySelect.value = selected;
        }
        async function loadCatalog() {
            var request = ++catalogGeneration, data = await api('catalog');
            if (!root.isConnected || request !== catalogGeneration) return false;
            catalog = data.missions; catalogCategories = data.categories; syncCatalogTables(); return true;
        }
        function closeCatalogFilters() {
            if (!filterPopup) return;
            filterPopup.classList.remove('is-open'); filterPopup.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('burnout-popup-open');
            if (filterOpener && filterOpener.isConnected) filterOpener.focus();
        }
        function trapPopupFocus(event, popup) {
            if (event.key !== 'Tab') return;
            var elements = Array.from(popup.querySelectorAll('button:not(:disabled), input:not([type="hidden"]):not(:disabled), select:not(:disabled), [tabindex="0"]')).filter(function (element) { return element.getClientRects().length; });
            var first = elements[0], last = elements[elements.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
        function closeImport() {
            if (!importTarget) return;
            importPopup.classList.remove('is-open'); importPopup.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('burnout-popup-open'); importTarget = null;
            if (importOpener && importOpener.isConnected) importOpener.focus();
            importOpener = null;
        }
        function selectImportItem(id) {
            var item = catalog.find(function (entry) { return Number(entry.id) === Number(id); });
            importPopup.querySelector('[data-hq-import-select]').value = item ? item.id : '';
            importPopup.querySelector('[data-hq-import-preview]').textContent = item ? item.title + '\n\n' + item.briefing : 'Selecciona una misión para consultar su guion.';
            importPopup.querySelector('[data-hq-import-accept]').disabled = !item || importing;
            catalogTables.find(function (state) { return state.element.dataset.hqCatalogBrowser === 'import'; }).selected = item ? item.id : 0;
        }
        async function openImport(button) {
            if (!operation || operation.status !== 'active' || importing) return;
            var target = { operationId: operationId, team: scriptTeam.value };
            importTarget = target; importOpener = button;
            importPopup.classList.add('is-open'); importPopup.setAttribute('aria-hidden', 'false'); document.body.classList.add('burnout-popup-open');
            selectImportItem(0);
            var browser = importPopup.querySelector('[data-hq-catalog-browser]'); browser.hidden = true;
            importPopup.querySelector('[data-hq-import-feedback]').textContent = 'Cargando misiones...';
            importPopup.querySelector('[data-hq-import-close][type="button"]').focus();
            try {
                if (!await loadCatalog() || importTarget !== target) return;
                browser.hidden = false; importPopup.querySelector('[data-hq-import-feedback]').textContent = '';
                browser.querySelector('[data-hq-filter="search"]').focus();
            } catch (error) {
                if (importTarget === target) importPopup.querySelector('[data-hq-import-feedback]').textContent = error.message;
            }
        }
        function closeCatalogEditor() {
            if (!catalogEditor) return;
            stopMissionSpeech();
            catalogEditorVersion++;
            catalogEditor.classList.remove('is-open'); catalogEditor.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('burnout-popup-open');
            var opener = catalogEditorOpener;
            if (!opener || !opener.isConnected) {
                opener = Array.from(root.querySelectorAll('[data-hq-catalog-browser="manage"] [data-hq-catalog-item]')).find(function (row) { return row.getAttribute('aria-selected') === 'true'; }) || root.querySelector('[data-hq-catalog-new]');
            }
            if (opener) opener.focus();
        }
        function closeCatalogDelete() {
            if (!catalogDelete || catalogDeleting) return;
            catalogDelete.classList.remove('is-open'); catalogDelete.setAttribute('aria-hidden', 'true'); document.body.classList.remove('burnout-popup-open');
            catalogDeleteId = 0;
            var opener = catalogDeleteOpener && catalogDeleteOpener.isConnected ? catalogDeleteOpener : root.querySelector('[data-hq-catalog-new]');
            if (opener) opener.focus();
        }
        function openCatalogDelete(id, opener) {
            var item = catalog.find(function (entry) { return Number(entry.id) === Number(id); });
            if (!item) return;
            catalogDeleteId = Number(item.id); catalogDeleteOpener = opener;
            catalogDelete.querySelector('[data-hq-catalog-delete-name]').textContent = item.title;
            catalogDelete.querySelector('[data-hq-catalog-delete-feedback]').textContent = '';
            catalogDelete.classList.add('is-open'); catalogDelete.setAttribute('aria-hidden', 'false'); document.body.classList.add('burnout-popup-open');
            catalogDelete.querySelector('button[data-hq-catalog-delete-close]').focus();
        }
        function openCatalogEditor(id, opener) {
            stopMissionSpeech();
            catalogEditorVersion++;
            missionMapDraft = null;
            catalogEditorOpener = opener; selectCatalogItem(id);
            catalogEditor.querySelector('#hqCatalogEditorTitle').textContent = id ? 'Editar misión' : 'Nueva misión';
            catalogEditor.querySelector('[data-hq-catalog-editor-feedback]').textContent = '';
            catalogEditor.querySelector('[data-hq-catalog-editor-feedback]').classList.remove('is-error');
            catalogEditor.classList.add('is-open'); catalogEditor.setAttribute('aria-hidden', 'false');
            document.body.classList.add('burnout-popup-open');
            root.querySelector('[data-hq-form="catalog_save"]').elements.title.focus();
        }
        function selectCatalogItem(id) {
            var form = root.querySelector('[data-hq-form="catalog_save"]');
            var item = catalog.find(function (entry) { return Number(entry.id) === Number(id); });
            form.elements.catalog_id.value = item ? item.id : '';
            ['title', 'briefing', 'category'].forEach(function (field) { form.elements[field].value = item ? item[field] || '' : ''; });
            var state = catalogTables.find(function (state) { return state.element.dataset.hqCatalogBrowser === 'manage'; });
            state.selected = item ? item.id : 0; renderCatalogTable(state);
        }
        window.addEventListener('pagehide', stopMissionSpeech);
        if (!teamView) {
            scriptRemovePopup.querySelectorAll('[data-hq-script-remove-close]').forEach(function (element) {
                element.addEventListener('click', function () { closeScriptRemove(false); });
            });
            scriptRemovePopup.querySelector('[data-hq-script-remove-confirm]').addEventListener('click', function () { closeScriptRemove(true); });
            scriptRemovePopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeScriptRemove(false); return; }
                trapPopupFocus(event, scriptRemovePopup);
            });
            mapIcon(accessMap);
            accessMap.addEventListener('click', function () {
                if (accessCode) window.location.assign(accessMapUrl());
            });
            accessQr.addEventListener('click', function () {
                if (!accessCode) return;
                var name = accessView.querySelector('[data-hq-access-title]').textContent;
                accessQrPopup.querySelector('[data-hq-access-qr-title]').textContent = name + ' · QR del mapa';
                var message = accessQrPopup.querySelector('[data-hq-access-qr-error]');
                message.hidden = true;
                try {
                    var qr = window.qrcode(0, 'M');
                    qr.addData(accessMapUrl());
                    qr.make();
                    accessQrImage.src = qr.createDataURL(8, 32);
                    accessQrImage.hidden = false;
                } catch (error) {
                    message.hidden = false;
                }
                setAccessView(false);
                accessQrPopup.classList.add('is-open');
                accessQrPopup.setAttribute('aria-hidden', 'false');
                accessQrPopup.querySelector('.burnout-popup__actions [data-hq-access-qr-close]').focus();
            });
            accessQrPopup.querySelectorAll('[data-hq-access-qr-close]').forEach(function (element) {
                element.addEventListener('click', function () { closeAccessQr(true); });
            });
            accessQrPopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeAccessQr(true); return; }
                trapPopupFocus(event, accessQrPopup);
            });
            accessView.querySelectorAll('[data-hq-access-view-close]').forEach(function (button) { button.addEventListener('click', closeAccessView); });
            accessView.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeAccessView(); return; }
                trapPopupFocus(event, accessView);
            });
            accessGenerate.addEventListener('click', async function () {
                var version = accessVersion;
                if (await confirmAccess() && version === accessVersion && root.isConnected) await loadAccessCode(true);
            });
            speechButton.addEventListener('click', function (event) { readMissionSpeech(event.currentTarget); });
            catalogEditor.querySelector('[name="briefing"]').addEventListener('input', stopMissionSpeech);
            accessPopup.querySelectorAll('[data-hq-access-close]').forEach(function (button) { button.addEventListener('click', function () { closeAccessConfirm(false); }); });
            accessPopup.querySelector('[data-hq-access-confirm]').addEventListener('click', function () { closeAccessConfirm(true); });
            accessPopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeAccessConfirm(false); return; }
                trapPopupFocus(event, accessPopup);
            });
            missionMapPopup.querySelectorAll('[data-hq-mission-map-close]').forEach(function (button) { button.addEventListener('click', closeMissionMap); });
            missionMapPopup.addEventListener('keydown', function (event) {
                if (event.target.closest('[data-map-clear-modal].is-open, [data-map-text-modal].is-open')) return;
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeMissionMap(); return; }
                // Los diálogos internos del componente gestionan su propio foco.
                if (!missionMapPopup.querySelector('.burnout-map .burnout-popup.is-open')) trapPopupFocus(event, missionMapPopup);
            });
            missionMapPopup.querySelector('[data-hq-mission-map-save]').addEventListener('click', async function () {
                if (missionMapBusy || !missionMapReady) return;
                var saveButton = missionMapPopup.querySelector('[data-hq-mission-map-save]');
                var assignedOperation = missionMapOperationId;
                missionMapBusy = true; saveButton.disabled = true;
                try {
                    if (!await missionMapApi.flush() || !root.isConnected) return;
                    var annotations = missionMapApi.exportAnnotations();
                    if (assignedOperation !== null) {
                        await api('mission_map_save', { operation_id: assignedOperation, mission_id: missionMapId, annotations: annotations }, true);
                    } else if (missionMapId) await api('catalog_map_save', { catalog_id: missionMapId, annotations: annotations }, true);
                    else missionMapDraft = annotations;
                    missionMapBusy = false;
                    if (root.isConnected) {
                        await closeMissionMap();
                        if (assignedOperation !== null && assignedOperation === operationId) void refresh();
                    }
                } catch (error) {
                    var message = missionMapPopup.querySelector('[data-hq-mission-map-feedback]');
                    message.textContent = error.message; message.classList.add('is-error');
                } finally { missionMapBusy = false; saveButton.disabled = false; }
            });
            root.querySelectorAll('[data-hq-catalog-browser]').forEach(function (element) {
                var state = { element: element, filters: { search: '', category: '' }, sort: 'title', direction: 1, page: 1, size: 5, selected: 0, filterRoot: element.dataset.hqCatalogBrowser === 'manage' ? filterPopup : element };
                catalogTables.push(state);
                function filter() {
                    state.filterRoot.querySelectorAll('[data-hq-filter]').forEach(function (input) { state.filters[input.dataset.hqFilter] = input.value; });
                    state.page = 1; renderCatalogTable(state);
                }
                if (element.dataset.hqCatalogBrowser === 'import') {
                    element.querySelectorAll('[data-hq-filter]').forEach(function (input) {
                        input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', filter);
                        input.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); filter(); } });
                    });
                } else {
                    filterPopup.querySelector('[data-hq-catalog-filter-form]').addEventListener('submit', function (event) { event.preventDefault(); filter(); closeCatalogFilters(); });
                    filterPopup.querySelector('[data-hq-catalog-filter-form]').addEventListener('reset', function (event) {
                        event.preventDefault();
                        state.filterRoot.querySelectorAll('[data-hq-filter]').forEach(function (input) { input.value = ''; }); filter();
                    });
                    element.querySelector('[data-hq-table-size]').addEventListener('change', function (event) { state.size = Number(event.target.value); state.page = 1; renderCatalogTable(state); });
                }
                function selectRow(item) {
                    if (element.dataset.hqCatalogBrowser === 'import') { selectImportItem(item.dataset.hqCatalogItem); renderCatalogTable(state); }
                    else selectCatalogItem(item.dataset.hqCatalogItem);
                    var selectedRow = Array.from(element.querySelectorAll('[data-hq-catalog-item]')).find(function (row) { return Number(row.dataset.hqCatalogItem) === Number(state.selected); });
                    if (selectedRow) selectedRow.focus();
                }
                element.addEventListener('click', function (event) {
                    if (event.target.closest('[data-hq-catalog-action], [data-hq-import-mission-map]')) return;
                    var sort = event.target.closest('[data-hq-table-sort]'), item = event.target.closest('[data-hq-catalog-item]'), page = event.target.closest('[data-hq-table-page]');
                    if (sort) { state.direction = state.sort === sort.dataset.hqTableSort ? -state.direction : 1; state.sort = sort.dataset.hqTableSort; state.page = 1; renderCatalogTable(state); }
                    if (page) {
                        state.page = Number(page.dataset.hqTablePage); renderCatalogTable(state);
                        var current = element.querySelector('[aria-current="page"]'); if (current) current.focus();
                    }
                    if (item) selectRow(item);
                });
                element.addEventListener('keydown', function (event) {
                    if (event.target.closest('button')) return;
                    var item = event.target.closest('[data-hq-catalog-item]');
                    if (item && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); selectRow(item); }
                });
            });
            catalogDelete.querySelectorAll('[data-hq-catalog-delete-close]').forEach(function (element) { element.addEventListener('click', closeCatalogDelete); });
            catalogDelete.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeCatalogDelete(); }
                trapPopupFocus(event, catalogDelete);
            });
            catalogDelete.querySelector('[data-hq-catalog-delete-confirm]').addEventListener('click', async function (event) {
                if (!catalogDeleteId || catalogDeleting) return;
                var id = catalogDeleteId, button = event.currentTarget; catalogDeleting = true; button.disabled = true;
                try {
                    await api('catalog_remove', { catalog_id: id }, true);
                    await loadCatalog(); selectCatalogItem(0);
                    catalogDeleting = false; closeCatalogDelete();
                    report('Misión desactivada. Los guiones asignados se conservan.');
                } catch (error) {
                    var message = catalogDelete.querySelector('[data-hq-catalog-delete-feedback]'); message.textContent = error.message; message.classList.add('is-error');
                } finally { catalogDeleting = false; button.disabled = false; }
            });
            catalogEditor.querySelectorAll('[data-hq-catalog-editor-close]').forEach(function (element) { element.addEventListener('click', closeCatalogEditor); });
            catalogEditor.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeCatalogEditor(); }
                trapPopupFocus(event, catalogEditor);
            });
            root.querySelector('[data-hq-catalog-filter-open]').addEventListener('click', function (event) {
                filterOpener = event.currentTarget;
                var state = catalogTables.find(function (entry) { return entry.element.dataset.hqCatalogBrowser === 'manage'; });
                filterPopup.querySelectorAll('[data-hq-filter]').forEach(function (input) { input.value = state.filters[input.dataset.hqFilter] || ''; });
                filterPopup.classList.add('is-open'); filterPopup.setAttribute('aria-hidden', 'false'); document.body.classList.add('burnout-popup-open');
                filterPopup.querySelector('[data-hq-filter="search"]').focus();
            });
            filterPopup.querySelectorAll('[data-hq-catalog-filter-close]').forEach(function (element) { element.addEventListener('click', closeCatalogFilters); });
            filterPopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeCatalogFilters(); }
                trapPopupFocus(event, filterPopup);
            });
            importPopup.querySelectorAll('[data-hq-import-close]').forEach(function (element) { element.addEventListener('click', closeImport); });
            importPopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); closeImport(); }
                trapPopupFocus(event, importPopup);
            });
            importPopup.querySelector('[data-hq-import-form]').addEventListener('submit', async function (event) {
                event.preventDefault();
                var id = importPopup.querySelector('[data-hq-import-select]').value;
                var target = importTarget;
                if (!id || !target || target.operationId !== operationId || importing) return;
                var accept = importPopup.querySelector('[data-hq-import-accept]');
                var message = importPopup.querySelector('[data-hq-import-feedback]');
                importing = true;
                accept.disabled = true;
                message.textContent = 'Importando misión…';
                try {
                    var result = await api('mission', { operation_id: target.operationId, team: target.team, catalog_id: id }, true);
                    if (!root.isConnected || target.operationId !== operationId) return;
                    if (target.team === scriptTeam.value) selectedScriptMission = Number(result.mission_id);
                    if (importTarget === target) closeImport();
                    report('Misión importada.');
                    await refresh();
                } catch (error) {
                    if (importTarget === target) message.textContent = error.message;
                    else if (root.isConnected && target.operationId === operationId) report(error.message, true);
                } finally {
                    importing = false;
                    if (importTarget === target) accept.disabled = !importPopup.querySelector('[data-hq-import-select]').value;
                }
            });
        }
        function node(tag, className, text) {
            var element = document.createElement(tag);
            if (className) element.className = className;
            if (text !== undefined) element.textContent = text;
            return element;
        }
        function report(message, error) {
            feedback.textContent = message;
            feedback.classList.toggle('is-error', Boolean(error));
        }
        async function api(action, data, post) {
            var params = new URLSearchParams(Object.assign({ action: action, operation_id: operationId, view: teamView ? 'team' : 'admin' }, data || {}));
            if (post) params.set('csrf_token', root.dataset.hqCsrf);
            var response = await fetch('hq_api.php' + (post ? '' : '?' + params.toString()), {
                method: post ? 'POST' : 'GET', credentials: 'same-origin', cache: 'no-store',
                headers: post ? { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' } : {},
                body: post ? params.toString() : undefined
            });
            var result;
            try { result = await response.json(); } catch (error) { throw new Error('HQ no responde. Comprueba la conexión y vuelve a intentarlo.'); }
            if (!response.ok) {
                var failure = new Error(result.error || 'No se ha podido completar la transmisión.');
                failure.status = response.status;
                throw failure;
            }
            return result;
        }
        function setConnection(text, active) {
            signal.textContent = text;
            signal.classList.toggle('is-connected', active);
        }
        function playerRoleIcon(role) {
            var paths = {
                TL: 'm5 9 7-5 7 5M5 14l7-5 7 5M5 19l7-5 7 5',
                Ingeniero: 'm14 6 4 4 4-4a6 6 0 0 1-8 8L6 22l-4-4 8-8a6 6 0 0 1 8-8Z',
                'Radio Operator': 'M7 9h10v13H7ZM9 9V2m1 11h4m-4 4h4M14 2a6 6 0 0 1 6 6M14 5a3 3 0 0 1 3 3',
                'Segundo TL': 'm5 11 7-5 7 5M5 18l7-5 7 5',
                Medico: 'M9 3h6v6h6v6h-6v6H9v-6H3V9h6Z'
            };
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true');
            var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', paths[role] || ''); svg.append(path);
            return svg;
        }
        function syncRolePopup() {
            if (!rolePopup || !rolePlayer) return;
            rolePopup.querySelector('#hqPlayerRoleTitle').textContent = rolePlayer.name;
            rolePopup.querySelectorAll('[data-hq-role-choice]').forEach(function (button) {
                var active = button.dataset.hqRoleChoice === rolePlayer.tactical_role;
                button.setAttribute('aria-pressed', String(active)); button.classList.toggle('is-active', active);
                button.disabled = rosterBusy || !operation || operation.status !== 'active';
            });
        }
        function closeRolePopup(force) {
            if (!rolePopup || (rosterBusy && !force)) return;
            rolePopup.classList.remove('is-open'); rolePopup.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('burnout-popup-open');
            var current = rolePlayer && root.querySelector('[data-hq-player-role="' + rolePlayer.id + '"]');
            if (current) current.focus();
            else if (roleOpener?.isConnected) roleOpener.focus();
            else root.querySelector('.hq-team-roster summary')?.focus();
            rolePlayer = null; roleOpener = null;
        }
        function openRolePopup(button) {
            if (!rolePopup || rosterBusy) return;
            rolePlayer = teamRoster.find(function (player) { return Number(player.id) === Number(button.dataset.hqPlayerRole); });
            if (!rolePlayer) return;
            roleOpener = button;
            rolePopup.querySelector('[data-hq-role-feedback]').textContent = '';
            syncRolePopup();
            rolePopup.classList.add('is-open'); rolePopup.setAttribute('aria-hidden', 'false');
            document.body.classList.add('burnout-popup-open');
            (rolePopup.querySelector('[data-hq-role-choice][aria-pressed="true"]') || rolePopup.querySelector('[data-hq-role-choice]')).focus();
        }
        function renderTeamPlayers(roster) {
            if (!teamView) return;
            teamRoster = roster ? roster.players : [];
            if (!roster || (rolePlayer && !teamRoster.some(function (player) { return player.id === rolePlayer.id; }))) closeRolePopup(true);
            var nextSignature = JSON.stringify([roster, operation?.status]);
            if (nextSignature === rosterSignature) return;
            rosterSignature = nextSignature;
            root.querySelector('[data-hq-roster-team]').textContent = roster ? (roster.team === 'alpha' ? 'Equipo Alpha' : 'Equipo Bravo') : 'Equipo';
            root.querySelector('[data-hq-roster-count]').textContent = teamRoster.length + (teamRoster.length === 1 ? ' jugador' : ' jugadores');
            var list = root.querySelector('[data-hq-roster-list]');
            var focusedPlayer = document.activeElement?.dataset?.hqPlayerRole;
            list.replaceChildren();
            teamRoster.forEach(function (player) {
                var row = node('li', 'hq-team-player'), info = node('div', 'hq-team-player-info');
                var name = node('button', 'hq-team-player-name', player.name);
                name.type = 'button'; name.dataset.hqPlayerRole = player.id;
                name.setAttribute('aria-haspopup', 'dialog');
                name.disabled = !operation || operation.status !== 'active';
                info.append(name, node('span', '', 'Equipo: ' + (player.team_name || 'Sin equipo')), node('span', '', player.role));
                row.append(info);
                if (player.tactical_role) {
                    row.dataset.hqFunction = player.tactical_role;
                    var badge = node('span', 'hq-team-player-function');
                    var label = { TL: 'Team Leader', Medico: 'Médico' }[player.tactical_role] || player.tactical_role;
                    badge.setAttribute('title', label); badge.setAttribute('aria-label', label); badge.setAttribute('role', 'img');
                    badge.append(playerRoleIcon(player.tactical_role)); row.append(badge);
                }
                list.append(row);
            });
            if (!teamRoster.length) list.append(node('li', 'hq-empty', 'Sin jugadores asignados.'));
            if (focusedPlayer) root.querySelector('[data-hq-player-role="' + focusedPlayer + '"]')?.focus();
            if (rolePlayer) { rolePlayer = teamRoster.find(function (player) { return player.id === rolePlayer.id; }); syncRolePopup(); }
        }
        async function savePlayerRole(button) {
            if (!teamView || rosterBusy || !operationId || !rolePlayer) return;
            rosterBusy = true;
            var request = ++generation, selectedOperation = operationId;
            var role = button.dataset.hqRoleChoice === rolePlayer.tactical_role ? '' : button.dataset.hqRoleChoice;
            window.clearTimeout(timer); syncRolePopup();
            var message = rolePopup.querySelector('[data-hq-role-feedback]'); message.textContent = '';
            try {
                var data = await api('player_role', { player_id: rolePlayer.id, tactical_role: role }, true);
                if (request !== generation || selectedOperation !== operationId || !root.isConnected) return;
                rosterSignature = ''; renderTeamPlayers(data.roster); closeRolePopup(true);
            } catch (error) {
                if (request !== generation || !root.isConnected) return;
                message.textContent = error.message; message.classList.add('is-error');
            } finally {
                rosterBusy = false;
                if (root.isConnected) { syncRolePopup(); schedule(); }
            }
        }
        if (rolePopup) {
            rolePopup.addEventListener('click', function (event) {
                if (event.target.closest('[data-hq-role-close]')) { closeRolePopup(); return; }
                var button = event.target.closest('[data-hq-role-choice]');
                if (button && !button.disabled) savePlayerRole(button);
            });
            rolePopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); closeRolePopup(); }
                trapPopupFocus(event, rolePopup);
            });
        }
        function closeStaffPopup(restoreFocus) {
            if (!staffPopup?.classList.contains('is-open')) return;
            staffPopup.classList.remove('is-open');
            staffPopup.setAttribute('aria-hidden', 'true');
            if (!root.querySelector('.burnout-popup.is-open')) document.body.classList.remove('burnout-popup-open');
            if (restoreFocus) staffOpener.focus();
        }
        function selectStaffTeam(team) {
            staffForm.elements.team.value = team;
            staffForm.querySelectorAll('[data-hq-staff-team]').forEach(function (button) {
                var selected = button.dataset.hqStaffTeam === team;
                button.classList.toggle('is-active', selected);
                button.setAttribute('aria-pressed', String(selected));
            });
            playerControls();
        }
        if (staffPopup) {
            staffOpener.addEventListener('click', function () {
                staffForm.reset();
                selectStaffTeam('');
                staffPopup.querySelector('[data-hq-staff-feedback]').hidden = true;
                staffPopup.classList.add('is-open');
                staffPopup.setAttribute('aria-hidden', 'false');
                document.body.classList.add('burnout-popup-open');
                staffForm.elements.nombre.focus();
            });
            staffPopup.addEventListener('click', function (event) {
                var team = event.target.closest('[data-hq-staff-team]');
                if (team && !playersBusy) selectStaffTeam(team.dataset.hqStaffTeam);
                if (event.target.closest('[data-hq-staff-close]') && !playersBusy) closeStaffPopup(true);
            });
            staffPopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    if (!playersBusy) closeStaffPopup(true);
                }
                trapPopupFocus(event, staffPopup);
            });
            staffForm.addEventListener('submit', function (event) {
                event.preventDefault();
                if (staffForm.elements.team.value) changePlayers('staff_add', Object.fromEntries(new FormData(staffForm)));
            });
        }
        function closeAttendancePopup(restoreFocus) {
            if (!attendancePopup?.classList.contains('is-open')) return;
            attendancePopup.classList.remove('is-open');
            attendancePopup.setAttribute('aria-hidden', 'true');
            if (!root.querySelector('.burnout-popup.is-open')) document.body.classList.remove('burnout-popup-open');
            if (restoreFocus) attendanceOpener.focus();
        }
        function renderAttendance(playerId) {
            var group = playerGroups.find(function (item) { return item.id === selectedPlayerGroup && !item.staff; });
            if (!group) { closeAttendancePopup(false); return; }
            var list = attendancePopup.querySelector('[data-hq-attendance-list]');
            list.replaceChildren();
            group.players.forEach(function (player) {
                var row = node('li');
                var label = player.absent ? 'Habilitar' : 'Deshabilitar';
                var button = node('button', player.absent ? 'admin-back-link' : 'admin-login-submit', label);
                button.type = 'button';
                button.dataset.hqAttendancePlayer = player.id;
                button.dataset.hqAttendanceAbsent = player.absent ? '0' : '1';
                button.setAttribute('aria-label', label + ' a ' + player.name);
                row.append(node('span', '', player.name + ' · ' + player.role), button);
                list.append(row);
            });
            var target = playerId && list.querySelector('[data-hq-attendance-player="' + playerId + '"]');
            (target || attendancePopup.querySelector('button[data-hq-attendance-close]')).focus();
        }
        if (attendancePopup) {
            attendanceOpener.addEventListener('click', function () {
                attendancePopup.querySelector('[data-hq-attendance-feedback]').hidden = true;
                attendancePopup.classList.add('is-open');
                attendancePopup.setAttribute('aria-hidden', 'false');
                document.body.classList.add('burnout-popup-open');
                renderAttendance();
            });
            attendancePopup.addEventListener('click', function (event) {
                if (playersBusy) return;
                if (event.target.closest('[data-hq-attendance-close]')) { closeAttendancePopup(true); return; }
                var button = event.target.closest('[data-hq-attendance-player]');
                if (button) changePlayers('player_attendance', {
                    registration_id: selectedPlayerGroup,
                    player_id: button.dataset.hqAttendancePlayer,
                    absent: button.dataset.hqAttendanceAbsent
                });
            });
            attendancePopup.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    if (!playersBusy) closeAttendancePopup(true);
                }
                trapPopupFocus(event, attendancePopup);
            });
        }
        function playerControls() {
            if (teamView) return;
            var selected = playerGroups.find(function (group) { return group.id === selectedPlayerGroup; });
            var disabled = playersBusy || !operation || operation.status !== 'active';
            root.querySelectorAll('[data-hq-players-move]').forEach(function (button) {
                button.disabled = disabled || !selected || selected.team === button.dataset.hqPlayersMove;
            });
            root.querySelector('[data-hq-players-balance]').disabled = disabled || !playerGroups.some(function (group) { return !group.staff && group.points > 0; });
            if (attendanceOpener) {
                attendanceOpener.disabled = disabled || !selected || Boolean(selected.staff);
                attendancePopup.querySelectorAll('[data-hq-attendance-player]').forEach(function (button) { button.disabled = disabled; });
            }
            if (staffOpener) {
                staffOpener.disabled = disabled;
                staffForm.querySelector('[type="submit"]').disabled = disabled || !staffForm.elements.team.value;
            }
            root.querySelectorAll('[data-hq-player-group]').forEach(function (button) {
                button.disabled = disabled;
                var active = Number(button.dataset.hqPlayerGroup) === selectedPlayerGroup;
                button.classList.toggle('is-selected', active);
                button.setAttribute('aria-pressed', String(active));
            });
        }
        function renderPlayers(groups) {
            if (teamView) return;
            playerGroups = groups;
            if (!groups.some(function (group) { return group.id === selectedPlayerGroup; })) selectedPlayerGroup = 0;
            var nextSignature = JSON.stringify(groups);
            if (nextSignature !== playersSignature) {
                playersSignature = nextSignature;
                var focused = document.activeElement;
                var focusedGroup = focused && focused.dataset ? focused.dataset.hqPlayerGroup : null;
                ['alpha', 'bravo'].forEach(function (team) {
                    var list = root.querySelector('[data-hq-players-list="' + team + '"]');
                    var absentList = root.querySelector('[data-hq-players-absent="' + team + '"]');
                    list.replaceChildren();
                    absentList.replaceChildren();
                    var count = 0, points = 0, mmr = 0, roles = {};
                    groups.filter(function (group) { return group.team === team; }).forEach(function (group) {
                        group.players.forEach(function (player) {
                            if (player.absent) return;
                            roles[player.role] = (roles[player.role] || 0) + 1;
                            mmr += player.mmr;
                            count++;
                        });
                        points += group.points;
                        [list, absentList].forEach(function (container) {
                            var players = group.players.filter(function (player) { return Boolean(player.absent) === (container === absentList); });
                            if (!players.length) return;
                            var button = node('button', 'hq-players-group');
                            if (group.staff) button.classList.add('hq-players-group--staff');
                            button.type = 'button'; button.dataset.hqPlayerGroup = group.id;
                            var playerLabel = players.length === 1 ? ' jugador' : ' jugadores';
                            button.append(node('strong', '', (group.name || 'Sin Equipo') + ' · ' + players.length + playerLabel));
                            players.forEach(function (player) { button.append(node('span', '', player.name + ' · ' + player.role)); });
                            container.append(button);
                        });
                    });
                    if (!list.children.length) list.append(node('p', 'hq-empty', operation ? 'Sin jugadores en este equipo.' : 'Selecciona una partida.'));
                    if (!absentList.children.length) absentList.append(node('p', 'hq-empty', operation ? 'Sin jugadores ausentes.' : 'Selecciona una partida.'));
                    var totalPoints = points + (mmr - count);
                    root.querySelector('[data-hq-players-total="' + team + '"]').textContent =
                        count + ' jugadores · P.ROL ' + points + ' · MMR ' + mmr.toLocaleString('es-ES') +
                        ' · Puntos ' + totalPoints.toLocaleString('es-ES');
                    root.querySelector('[data-hq-players-roles="' + team + '"]').textContent = ['Fusilero', 'Tirador Selecto', 'Francotirador', 'Apoyo', 'Escudo', 'Sin especificar'].filter(function (role) { return role !== 'Sin especificar' || roles[role] > 0; }).map(function (role) { return role + ': ' + (roles[role] || 0); }).join(' · ');
                });
                if (focusedGroup) root.querySelector('[data-hq-player-group="' + focusedGroup + '"]')?.focus();
            }
            playerControls();
        }
        async function loadPlayers() {
            if (teamView || section !== 'jugadores' || playersBusy) return;
            var request = ++playersGeneration, selectedOperation = operationId;
            var data = await api('players');
            if (request !== playersGeneration || selectedOperation !== operationId || !root.isConnected || section !== 'jugadores') return;
            renderPlayers(data.groups);
        }
        async function changePlayers(action, payload) {
            if (playersBusy || !operationId) return;
            var submittedOperation = operationId;
            var addingStaff = action === 'staff_add';
            var changingAttendance = action === 'player_attendance';
            var popupFeedback = addingStaff ? staffPopup.querySelector('[data-hq-staff-feedback]')
                : changingAttendance ? attendancePopup.querySelector('[data-hq-attendance-feedback]') : null;
            if (popupFeedback) popupFeedback.hidden = true;
            var request = ++playersGeneration;
            playersBusy = true;
            window.clearTimeout(timer);
            playerControls();
            try {
                var data = await api(action, payload, true);
                if (request !== playersGeneration || submittedOperation !== operationId || !root.isConnected) return;
                renderPlayers(data.groups);
                if (addingStaff) closeStaffPopup(false);
            } catch (error) {
                if (submittedOperation === operationId && root.isConnected) {
                    if (popupFeedback) {
                        popupFeedback.textContent = error.message;
                        popupFeedback.hidden = false;
                    } else report(error.message, true);
                }
            } finally {
                playersBusy = false;
                if (root.isConnected) {
                    playerControls();
                    if (changingAttendance && submittedOperation === operationId && attendancePopup.classList.contains('is-open')) renderAttendance(payload.player_id);
                    if (addingStaff && submittedOperation === operationId && section === 'jugadores' && !staffPopup.classList.contains('is-open')) staffOpener.focus();
                    schedule();
                }
            }
        }
        function resetChannel() {
            stopMissionSpeech();
            if (teamView) clearTeamMissionMap();
            generation++;
            cursor = 0;
            signature = '';
            root.querySelector('[data-hq-messages]').replaceChildren(node('p', 'hq-empty', 'Sin transmisiones. Abre el canal con un mensaje.'));
            closeAccessView();
        }
        function missionButton(label, id, status) {
            var button = node('button', '', label);
            button.type = 'button';
            button.dataset.hqMission = id;
            button.dataset.hqStatus = status;
            return button;
        }
        function selectScriptMission(mission) {
            selectedScriptMission = mission ? Number(mission.id) : 0;
            root.querySelector('[data-hq-script-title]').value = mission?.title || '';
            root.querySelector('[data-hq-script-category]').value = mission ? classificationLabel(mission.category) : '';
            root.querySelector('[data-hq-script-briefing]').value = mission?.briefing || '';
            root.querySelectorAll('[data-hq-script-select]').forEach(function (button) {
                button.setAttribute('aria-pressed', String(Number(button.dataset.hqScriptSelect) === selectedScriptMission));
            });
        }
        function renderScript() {
            var list = root.querySelector('[data-hq-script-list]');
            if (!list) return;
            var team = scriptTeam.value;
            var missions = scriptMissions.filter(function (mission) { return mission.team === team && mission.status !== 'deleted'; });
            var nextSignature = JSON.stringify([operationId, operation?.status, team, missions]);
            if (nextSignature === scriptSignature) return;
            scriptSignature = nextSignature;
            var focused = list.contains(document.activeElement) ? document.activeElement : null;
            var focusMission = focused && (focused.dataset.hqScriptMission || focused.dataset.hqScriptSelect);
            var focusAction = focused && focused.dataset.hqScriptAction;
            list.replaceChildren();
            if (!missions.length) list.append(node('li', 'hq-script-row hq-muted', 'No hay misiones para este equipo.'));
            missions.forEach(function (mission, index) {
                var row = node('li', 'hq-script-row');
                var select = node('button', 'hq-script-select', mission.title);
                select.type = 'button';
                select.dataset.hqScriptSelect = mission.id;
                row.append(select);
                var actions = node('div', 'hq-script-actions');
                var canEditMap = operation?.status === 'active' && Boolean(mission.catalog_id);
                [['up', 'Subir misión', 'M12 20V4M5 11l7-7 7 7'], ['down', 'Bajar misión', 'M12 4v16M5 13l7 7 7-7'], ['map', canEditMap ? 'Editar mapa' : 'Ver mapa'], ['remove', 'Eliminar misión', 'M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7']].forEach(function (item) {
                    var button = node('button'); button.type = 'button'; button.title = item[1]; button.setAttribute('aria-label', item[1] + ': ' + mission.title);
                    button.dataset.hqScriptMission = mission.id; button.dataset.hqScriptAction = item[0];
                    actions.append(button);
                    if (item[0] === 'map') {
                        button.dataset.hqScriptMapEditable = String(canEditMap);
                        mapIcon(button);
                        return;
                    }
                    button.disabled = !operation || operation.status !== 'active' || (item[0] === 'up' && index === 0) || (item[0] === 'down' && index === missions.length - 1);
                    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true');
                    var path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('d', item[2]); svg.append(path); button.append(svg);
                });
                row.append(actions); list.append(row);
            });
            selectScriptMission(missions.find(function (mission) { return Number(mission.id) === selectedScriptMission; }));
            if (focusMission) {
                var next = Array.from(list.querySelectorAll('button')).find(function (button) {
                    if (button.disabled) return false;
                    return focusAction ? button.dataset.hqScriptMission === focusMission && button.dataset.hqScriptAction === focusAction : button.dataset.hqScriptSelect === focusMission;
                });
                (next || scriptTeam).focus();
            }
        }
        function renderMissions(missions) {
            var nextSignature = operationId + operation.status + missionTeam + JSON.stringify(missions);
            if (root.querySelector('[data-hq-mission-editor]:not([hidden])')) return;
            if (signature === nextSignature) return;
            signature = nextSignature;
            var list = root.querySelector('[data-hq-missions]');
            list.querySelectorAll('details[data-mission-id]').forEach(function (card) { missionCards.set(card.dataset.missionId, { open: card.open, status: card.dataset.status }); });
            missions = missions.filter(function (mission) { return teamView || mission.team === missionTeam; });
            if (teamView) stopMissionSpeech();
            list.replaceChildren();
            if (!missions.length) list.append(node('p', 'hq-empty', 'Sin misiones transmitidas. Canal en espera.'));
            missions.forEach(function (mission) {
                var card = node('details', 'hq-briefing');
                card.dataset.missionId = operationId + ':' + mission.id;
                card.dataset.status = mission.status;
                var previous = missionCards.get(card.dataset.missionId);
                var terminal = ['completed', 'failed'].includes(mission.status);
                card.open = previous && previous.status === mission.status ? previous.open : !terminal;
                card.dataset.team = mission.team;
                var header = node('summary', 'hq-briefing-header');
                header.append(node('span', 'hq-mission-title', mission.title), node('span', 'hq-mission-state', statusLabels[mission.status]));
                var screen = node('div', 'hq-briefing-screen');
                screen.append(node('span', 'hq-eyebrow', 'TRANSMISIÓN ' + String(mission.id).padStart(3, '0')), node('p', 'hq-briefing-text', mission.briefing));
                var footer = node('div', 'hq-briefing-footer');
                footer.append(node('span', '', mission.status === 'draft' ? 'Pendiente de inicio' : mission.acknowledged_at ? '✓ Recepción confirmada · ' + mission.acknowledged_at : 'Pendiente de recepción'));
                var actions = node('div', 'hq-mission-actions');
                if (teamView) {
                    var speaker = node('button', 'hq-mission-audio-button'); speaker.type = 'button';
                    speaker.dataset.hqTeamMissionSpeech = String(mission.id);
                    speaker.title = 'Leer guion'; speaker.setAttribute('aria-label', 'Leer guion: ' + mission.title); speaker.setAttribute('aria-pressed', 'false');
                    var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true');
                    var path = document.createElementNS('http://www.w3.org/2000/svg', 'path'); path.setAttribute('d', 'M11 4 6 8H2v8h4l5 4ZM15 8a6 6 0 0 1 0 8M18 4a11 11 0 0 1 0 16');
                    svg.append(path); speaker.append(svg); actions.append(speaker);
                }
                if (teamView && mission.status === 'active' && !mission.acknowledged_at) actions.append(missionButton('Recibido, HQ', mission.id, 'ack'));
                if (!teamView) {
                    if (mission.status === 'draft') actions.append(missionButton('Iniciar', mission.id, 'active'));
                    if (mission.status === 'active') {
                        actions.append(missionButton('Completada', mission.id, 'completed'), missionButton('Fallida', mission.id, 'failed'));
                        var revealed = Number(mission.map_revealed) === 1;
                        var mapButton = missionButton(revealed ? 'Mapa compartido' : 'Mapa', mission.id, 'reveal-map');
                        mapButton.disabled = revealed || Number(mission.map_available) !== 1;
                        mapButton.title = revealed ? 'Anotaciones visibles para el enlace' : mapButton.disabled ? 'Esta misión no tiene un dibujo guardado' : 'Mostrar las anotaciones al enlace de este equipo';
                        actions.append(mapButton);
                    }
                    if (mission.status !== 'draft') actions.append(missionButton('Reiniciar', mission.id, 'reset'));
                }
                actions.querySelectorAll('button').forEach(function (button) { button.disabled = button.disabled || operation.status !== 'active'; });
                footer.append(actions);
                card.append(header, screen, footer);
                list.append(card);
            });
            root.querySelector('[data-hq-call]').hidden = !teamView || !missions.some(function (mission) { return mission.status === 'active' && !mission.acknowledged_at; });
        }
        function renderMessages(messages) {
            if (!messages.length) return;
            var log = root.querySelector('[data-hq-messages]');
            var atBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 70;
            if (cursor === 0) log.replaceChildren();
            messages.forEach(function (message) {
                if (Number(message.id) <= cursor) return;
                var item = node('article', 'hq-message' + (message.sender === 'hq' ? ' hq-message--hq' : ''));
                var heading = node('div', 'hq-message-heading');
                heading.append(node('strong', '', message.sender.toUpperCase()), node('time', '', message.created_at));
                item.append(heading, node('p', '', message.body));
                log.append(item);
                cursor = Number(message.id);
            });
            while (log.children.length > 200) log.firstElementChild.remove();
            if (atBottom) log.scrollTop = log.scrollHeight;
        }
        function updateHeading() {
            var headings = {
                misiones: ['Briefing de operaciones', 'MISIONES'],
                canales: ['Canales', 'CANALES'],
                jugadores: ['Jugadores', 'JUGADORES'],
                ajustes: ['Control de operación', 'AJUSTES']
            };
            var heading = !teamView && headings[section];
            root.querySelector('[data-hq-operation-heading]').textContent = heading ? 'Centro de Operaciones / ' + heading[0] : 'Centro de operaciones';
            var operationTitle = root.querySelector('[data-hq-operation-title]');
            if (operationTitle) operationTitle.textContent = operation ? eventLabel(operation) : 'Selecciona una partida';
            signal.hidden = teamView || Boolean(heading);
        }
        function updateOperation() {
            updateHeading();
            root.querySelector('[data-hq-channel-title]').textContent = channel === 'alpha' ? 'Equipo Alpha' : 'Equipo Bravo';
            root.querySelector('[data-hq-send]').disabled = operation.status !== 'active';
            setConnection(operation.status === 'active' ? '● Canal disponible' : 'Partida cerrada', operation.status === 'active');
            root.querySelectorAll('[data-hq-needs-operation]').forEach(function (element) { element.hidden = false; });
            if (!teamView) {
                root.querySelector('[data-hq-settings-empty]').hidden = true;
                root.querySelector('[data-hq-team-link]').href = 'hq_equipo.php';
            }
        }
        function schedule() {
            window.clearTimeout(timer);
            if (!root.isConnected) { document.removeEventListener('visibilitychange', visibility); return; }
            if (operationId && connected && !document.hidden && (teamView || section === 'misiones' || section === 'canales' || section === 'ajustes' || section === 'jugadores')) timer = window.setTimeout(refresh, 5000);
        }
        async function refresh() {
            window.clearTimeout(timer);
            if (teamView && rosterBusy) return;
            if (!root.isConnected || (!teamView && !operationId)) return;
            var requestGeneration = ++generation;
            try {
                var data = await api('state', { channel: channel, after: cursor });
                if (!root.isConnected || requestGeneration !== generation) return;
                operation = data.operation;
                operationId = Number(operation.id);
                channel = data.channel;
                connected = true;
                if (connectionFailed) report('Conexión restablecida.');
                connectionFailed = false;
                if (teamView) {
                    root.querySelector('[data-hq-login]').hidden = true;
                    root.querySelector('[data-hq-dashboard]').hidden = false;
                    document.querySelector('[data-hq-team-heading]').hidden = false;
                }
                updateOperation();
                scriptMissions = data.missions;
                renderScript();
                renderMissions(data.missions);
                renderMessages(data.messages);
                renderTeamPlayers(data.roster || null);
                await updateTeamMissionMap(data.mission_map || null, requestGeneration);
                await loadPlayers();
            } catch (error) {
                if (requestGeneration !== generation || !root.isConnected) return;
                setConnection('Conexión interrumpida', false);
                connectionFailed = true;
                report(error.message, true);
                if ((error.status === 401 || error.status === 410) && teamView) {
                    connected = false;
                    root.querySelector('[data-hq-login]').hidden = false;
                    root.querySelector('[data-hq-dashboard]').hidden = true;
                    document.querySelector('[data-hq-team-heading]').hidden = true;
                    renderTeamPlayers(null);
                    resetChannel();
                } else if (error.status === 410 && !teamView) {
                    clearOperation('La partida ya no está disponible. Selecciona otro evento del calendario.');
                    loadOperations().catch(function (failure) { report(failure.message, true); });
                }
            }
            schedule();
        }
        function eventLabel(item) {
            var slot = { M: 'Mañana', T: 'Tarde', N: 'Noche' }[item.time_slot] || '';
            return item.title + ' · ' + item.operation_date + ' · ' + slot;
        }
        function clearOperation(message) {
            closeStaffPopup(false);
            closeAttendancePopup(false);
            closeScriptRemove(false);
            document.querySelector('.admin-map-page')?.hqMap?.load(0);
            operationId = 0;
            operation = undefined;
            playersGeneration++;
            selectedPlayerGroup = 0;
            playersSignature = '';
            renderPlayers([]);
            connected = false;
            window.clearTimeout(timer);
            resetChannel();
            closeImport();
            closeCatalogFilters();
            if (scriptTeam) scriptTeam.value = 'alpha';
            updateHeading();
            scriptMissions = [];
            renderScript();
            root.querySelector('[data-hq-missions]').replaceChildren(node('p', 'hq-empty', message || 'Selecciona un evento del calendario.'));
            root.querySelectorAll('[data-hq-needs-operation]').forEach(function (element) { element.hidden = true; });
            root.querySelector('[data-hq-settings-empty]').hidden = false;
            root.querySelector('[data-hq-send]').disabled = true;
            setConnection('Sin partida', false);
        }
        async function selectEvent(eventId) {
            var selection = ++selectionGeneration;
            var map = document.querySelector('.admin-map-page')?.hqMap;
            if (map && !await map.flush()) {
                document.querySelectorAll('[data-hq-operation], [data-hq-map-operation]').forEach(function (select) { select.value = operation ? operation.event_id : ''; });
                return;
            }
            if (selection !== selectionGeneration || !root.isConnected) return;
            clearOperation();
            if (!eventId) return;
            try {
                var result = await api('select', { event_id: eventId }, true);
                if (!root.isConnected || selection !== selectionGeneration) return;
                operationId = Number(result.operation_id);
                if (map) await map.load(operationId);
                if (!root.isConnected || selection !== selectionGeneration) return;
                await refresh();
            } catch (error) {
                if (root.isConnected && selection === selectionGeneration) report(error.message, true);
            }
        }
        async function loadOperations(selected, keepSelection) {
            var selection = selectionGeneration;
            var data = await api('list');
            if (!root.isConnected || selection !== selectionGeneration) return;
            operations = data.operations;
            var select = root.querySelector('[data-hq-operation]');
            select.replaceChildren(node('option', '', operations.length ? 'Selecciona un evento del calendario' : 'No hay eventos de hoy o futuros'));
            select.firstElementChild.value = '';
            operations.forEach(function (item) {
                var option = node('option', '', eventLabel(item) + (item.status === 'closed' ? ' · HQ cerrado' : ''));
                option.value = item.event_id;
                select.append(option);
            });
            var current = operations.find(function (item) { return Number(item.operation_id) === Number(selected || operationId) && Number(item.operation_id) > 0; });
            var next = current || operations[0];
            select.value = next ? next.event_id : '';
            var mapSelect = document.querySelector('[data-hq-map-operation]');
            if (mapSelect) { mapSelect.replaceChildren(...Array.from(select.options).map(function (option) { return option.cloneNode(true); })); mapSelect.value = select.value; }
            if (keepSelection && current && Number(current.operation_id) === operationId) {
                await refresh();
            } else {
                await selectEvent(next ? Number(next.event_id) : 0);
                if (!next) clearOperation('No hay eventos del calendario disponibles para hoy o fechas futuras.');
            }
        }
        var statsPanel = root.querySelector('[data-hq-stats]');
        var loadStats = statsPanel && !teamView ? initStatsTable(statsPanel) : function () {};

        function initStatsTable(panel) {
            var fields = Array.from(panel.querySelectorAll('[data-stats-sort]'));
            var body = panel.querySelector('tbody');
            var size = panel.querySelector('select');
            var count = panel.querySelector('[role=status]');
            var pages = panel.querySelector('.admin-registration-pages');
            var filterButton = panel.querySelector('[data-stats-filter]');
            var actions = panel.querySelector('template');
            var players = [], filters = {}, page = 1, sort = 'full_name', direction = 1;
            var busy = false, opener, current;

            function matches(player) {
                if (filters.skill && Number(player.skill) !== Number(filters.skill)) return false;
                if (filters.full_name && !normalizeCatalog(player.full_name).includes(normalizeCatalog(filters.full_name))) return false;
                return !filters.document_key || player.document_key.toUpperCase().includes(filters.document_key.toUpperCase().replace(/[\s-]/g, ''));
            }

            function render() {
                var items = players.filter(matches);
                items.sort(function (a, b) {
                    var order = sort === 'full_name' || sort === 'document_key'
                        ? a[sort].localeCompare(b[sort], 'es', { sensitivity: 'base', numeric: true })
                        : Number(a[sort]) - Number(b[sort]);
                    return direction * order;
                });
                var limit = Number(size.value);
                var total = Math.max(1, Math.ceil(items.length / limit));
                page = Math.min(page, total);
                count.textContent = items.length + ' de ' + players.length + ' jugadores';
                fields.forEach(function (button) {
                    var active = button.dataset.statsSort === sort;
                    button.parentElement.setAttribute('aria-sort', active ? direction === 1 ? 'ascending' : 'descending' : 'none');
                    button.classList.toggle('is-asc', active && direction === 1);
                    button.classList.toggle('is-desc', active && direction === -1);
                });
                body.replaceChildren();
                items.slice((page - 1) * limit, page * limit).forEach(function (player) {
                    var row = body.insertRow();
                    fields.forEach(function (button) {
                        row.insertCell().textContent = player[button.dataset.statsSort];
                    });
                    var cell = row.insertCell();
                    cell.append(actions.content.cloneNode(true));
                    cell.querySelectorAll('button').forEach(function (button) {
                        button.setAttribute('aria-label', button.title + ': ' + player.full_name);
                        if (button.dataset.action === 'skill') {
                            button.statsKey = player.source_key;
                            button.setAttribute('aria-pressed', String(Number(player.skill) === 1));
                            button.addEventListener('click', function () { return toggleSkill(button, player); });
                        } else button.addEventListener('click', function () { open('delete', button, player); });
                    });
                });
                if (!items.length) {
                    var empty = body.insertRow().insertCell();
                    empty.colSpan = fields.length + 1;
                    empty.textContent = players.length ? 'No hay jugadores con estos filtros.' : 'Todavía no hay jugadores.';
                }
                pages.replaceChildren();
                pages.parentElement.hidden = total <= 1;
                for (var index = 1; index <= total; index++) {
                    var button = node('button', index === page ? 'is-active' : '', index);
                    button.type = 'button';
                    button.setAttribute('aria-label', 'Página ' + index);
                    if (index === page) button.setAttribute('aria-current', 'page');
                    pages.append(button);
                }
            }

            async function toggleSkill(button, player) {
                if (busy) return;
                busy = true;
                button.setAttribute('aria-busy', 'true');
                try {
                    var result = await api('player_stats_save', {
                        source_key: player.source_key,
                        revision: player.revision,
                        skill: Number(player.skill) === 1 ? '0' : '1'
                    }, true);
                    players = result.stats;
                    var restoreFocus = document.activeElement === button;
                    render();
                    if (restoreFocus) {
                        var next = Array.from(body.querySelectorAll('[data-action="skill"]')).find(function (item) {
                            return item.statsKey === player.source_key;
                        });
                        (next || filterButton).focus();
                    }
                } catch (error) {
                    count.textContent = error.message;
                } finally {
                    busy = false;
                    button.removeAttribute('aria-busy');
                }
            }

            function open(mode, button, player) {
                if (busy) return;
                current = player;
                opener = button;
                var popup = panel.querySelector('[data-stats-popup="' + mode + '"]');
                var values = player || filters;
                popup.querySelectorAll('input, select').forEach(function (input) {
                    input.value = values[input.name] ?? '';
                });
                if (mode === 'delete') popup.querySelector('strong').textContent = player.full_name;
                popup.querySelector('[role=alert]').textContent = '';
                popup.classList.add('is-open');
                popup.setAttribute('aria-hidden', 'false');
                popup.querySelector('input, .burnout-popup__actions button').focus();
            }

            function close(popup) {
                if (busy) return;
                popup.classList.remove('is-open');
                popup.setAttribute('aria-hidden', 'true');
                (opener.isConnected ? opener : filterButton).focus();
                current = null;
            }

            filterButton.addEventListener('click', function () { open('filter', filterButton); });
            size.addEventListener('change', function () { page = 1; render(); });
            fields.forEach(function (button) {
                button.addEventListener('click', function () {
                    direction = sort === button.dataset.statsSort ? -direction : 1;
                    sort = button.dataset.statsSort;
                    page = 1;
                    render();
                });
            });
            pages.addEventListener('click', function (event) {
                if (!event.target.matches('button')) return;
                page = Number(event.target.textContent);
                render();
                pages.querySelector('[aria-current]').focus();
            });

            panel.querySelectorAll('[data-stats-popup]').forEach(function (popup) {
                var mode = popup.dataset.statsPopup;
                var form = popup.querySelector('form');
                popup.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape') { event.preventDefault(); close(popup); }
                    else trapPopupFocus(event, popup);
                });
                popup.querySelectorAll('[data-stats-close]').forEach(function (button) {
                    button.addEventListener('click', function () { close(popup); });
                });
                form.addEventListener('reset', function () {
                    filters = {}; page = 1; render(); close(popup);
                });
                form.addEventListener('submit', async function (event) {
                    event.preventDefault();
                    if (busy) return;
                    var data = Object.fromEntries(new FormData(form));
                    if (mode === 'filter') {
                        filters = data; page = 1; render(); close(popup); return;
                    }
                    data.source_key = current.source_key;
                    data.revision = current.revision;
                    var submit = form.querySelector('[type=submit]');
                    busy = submit.disabled = true;
                    try {
                        var result = await api('player_stats_delete', data, true);
                        players = result.stats;
                        render();
                    } catch (error) {
                        popup.querySelector('[role=alert]').textContent = error.message;
                        return;
                    } finally {
                        busy = submit.disabled = false;
                    }
                    close(popup);
                });
            });

            return async function () {
                if (busy) return;
                busy = true;
                count.textContent = 'Cargando jugadores…';
                try {
                    players = (await api('player_stats', {}, true)).stats;
                    render();
                } catch (error) {
                    count.textContent = error.message;
                } finally {
                    busy = false;
                }
            };
        }

        root.addEventListener('burnout:hq-section', function (event) {
            section = event.detail;
            if (section !== 'jugadores') {
                closeStaffPopup(false);
                closeAttendancePopup(false);
            }
            updateHeading();
            if (section === 'ajustes') {
                loadStats();
                loadCatalog().catch(function (error) { report(error.message, true); });
            }
            if (section === 'mapa') { window.clearTimeout(timer); return; }
            loadOperations(operationId, true).catch(function (error) { report(error.message, true); });
        });
        document.querySelector('[data-hq-map-operation]')?.addEventListener('change', async function (event) {
            root.querySelector('[data-hq-operation]').value = event.target.value;
            await selectEvent(Number(event.target.value));
        });
        root.querySelector('[data-hq-operation]')?.addEventListener('change', async function (event) {
            var mapSelect = document.querySelector('[data-hq-map-operation]');
            if (mapSelect) mapSelect.value = event.target.value;
            await selectEvent(Number(event.target.value));
        });
        scriptTeam?.addEventListener('change', function () {
            closeScriptRemove(false);
            closeImport();
            renderScript();
        });
        root.addEventListener('submit', async function (event) {
            var form = event.target.closest('[data-hq-form]');
            if (!form) return;
            event.preventDefault();
            var action = form.dataset.hqForm;
            var payload = Object.fromEntries(new FormData(form));
            if (action === 'catalog_save' && missionMapDraft !== null) payload.annotations = missionMapDraft;
            if (action === 'message') payload.team = channel;
            var submitButtons = form.querySelectorAll('[type="submit"]');
            submitButtons.forEach(function (button) { button.disabled = true; });
            var submittedOperation = operationId;
            var submittedEditorVersion = catalogEditorVersion;
            try {
                var result = await api(action, payload, true);
                if (!root.isConnected) return;
                report(action === 'message' ? 'Transmisión enviada.' : 'Cambios guardados.');
                if (action === 'catalog_save') {
                    await loadCatalog();
                    if (submittedEditorVersion === catalogEditorVersion) { selectCatalogItem(result.catalog_id); closeCatalogEditor(); }
                } else if (action === 'login') {
                    operationId = Number(result.operation_id); channel = result.team;
                    resetChannel();
                    await refresh();
                    form.elements.code.value = '';
                } else if (submittedOperation === operationId) {
                    if (action === 'mission_update') { form.hidden = true; signature = ''; }
                    if (action === 'message' && form.elements.body.value === payload.body) form.reset();
                    if (action === 'settings') await loadOperations(operationId);
                    else await refresh();
                }
            } catch (error) {
                report(error.message, true);
                if (action === 'catalog_save' && submittedEditorVersion === catalogEditorVersion) { var editorFeedback = catalogEditor.querySelector('[data-hq-catalog-editor-feedback]'); editorFeedback.textContent = error.message; editorFeedback.classList.add('is-error'); }
            }
            finally { submitButtons.forEach(function (button) { button.disabled = action === 'message' && (!operation || operation.status !== 'active'); }); }
        });
        root.addEventListener('click', async function (event) {
            var button = event.target.closest('button');
            if (!button) return;
            if (button.hasAttribute('data-hq-team-mission-speech')) {
                var card = button.closest('.hq-briefing');
                readMissionSpeech(button, card.querySelector('.hq-briefing-text').textContent); return;
            }
            if (button.hasAttribute('data-hq-mission-map-edit')) {
                stopMissionSpeech();
                openMissionMap(root.querySelector('[data-hq-form="catalog_save"]').elements.catalog_id.value, true, button); return;
            }
            if (button.hasAttribute('data-hq-import-mission-map')) {
                openMissionMap(button.dataset.hqImportMissionMap, true, button, { parent: importPopup }); return;
            }
            if (button.hasAttribute('data-hq-player-role')) { openRolePopup(button); return; }
            if (button.hasAttribute('data-hq-player-group')) {
                selectedPlayerGroup = selectedPlayerGroup === Number(button.dataset.hqPlayerGroup) ? 0 : Number(button.dataset.hqPlayerGroup);
                playerControls();
                return;
            }
            if (button.hasAttribute('data-hq-players-balance')) {
                await changePlayers('players_balance');
                return;
            }
            if (button.hasAttribute('data-hq-players-move')) {
                var target = { team: button.dataset.hqPlayersMove };
                if (selectedPlayerGroup < 0) target.staff_id = -selectedPlayerGroup;
                else target.registration_id = selectedPlayerGroup;
                await changePlayers('players_move', target);
                return;
            }
            if (button.dataset.hqCatalogAction) {
                if (button.dataset.hqCatalogAction === 'edit') openCatalogEditor(button.dataset.hqCatalogId, button);
                else openCatalogDelete(button.dataset.hqCatalogId, button);
                return;
            }
            if (button.dataset.hqScriptSelect) {
                var selected = scriptMissions.find(function (mission) {
                    return Number(mission.id) === Number(button.dataset.hqScriptSelect) && mission.team === scriptTeam.value && mission.status !== 'deleted';
                });
                if (selected) selectScriptMission(selected);
                return;
            }
            if (button.dataset.hqScriptAction) {
                var scriptAction = button.dataset.hqScriptAction;
                if (scriptAction === 'map') {
                    openMissionMap(button.dataset.hqScriptMission, button.dataset.hqScriptMapEditable === 'true', button, { assigned: true });
                    return;
                }
                var scriptOperation = operationId;
                var team = scriptTeam.value;
                if (scriptAction === 'remove') {
                    var mission = scriptMissions.find(function (item) { return String(item.id) === button.dataset.hqScriptMission && item.team === team; });
                    if (!mission || !await confirmScriptRemove(mission, button)) return;
                    if (!root.isConnected || scriptOperation !== operationId || team !== scriptTeam.value) return;
                }
                button.disabled = true;
                try {
                    await api(scriptAction === 'remove' ? 'mission_remove' : 'mission_move', { mission_id: button.dataset.hqScriptMission, direction: scriptAction, team: team }, true);
                    await refresh();
                } catch (error) { report(error.message, true); button.disabled = false; }
                return;
            }
            if (button.dataset.hqMissionTeam) {
                missionTeam = button.dataset.hqMissionTeam;
                root.querySelectorAll('[data-hq-mission-team]').forEach(function (item) {
                    item.classList.toggle('is-active', item === button);
                    item.setAttribute('aria-pressed', String(item === button));
                });
                await refresh(); return;
            }
            if (button.hasAttribute('data-hq-import')) { await openImport(button); return; }
            if (button.hasAttribute('data-hq-catalog-new')) {
                openCatalogEditor(0, button);
                return;
            }
            if (button.hasAttribute('data-hq-cancel-edit')) {
                button.closest('[data-hq-mission-editor]').hidden = true;
                signature = '';
                await refresh();
                return;
            }
            if (button.dataset.hqStatus === 'edit') {
                var editor = button.closest('.hq-briefing').querySelector('[data-hq-mission-editor]');
                editor.hidden = false;
                editor.elements.title.focus();
                return;
            }
            if (button.dataset.hqChannel) {
                channel = button.dataset.hqChannel;
                resetChannel();
                root.querySelectorAll('[data-hq-channel]').forEach(function (item) {
                    item.classList.toggle('is-active', item === button);
                    item.setAttribute('aria-pressed', String(item === button));
                });
                refresh();
                return;
            }
            if (button.dataset.hqAccess) {
                openAccessView(button);
                return;
            }
            if (!button.hasAttribute('data-hq-mission') && !button.hasAttribute('data-hq-logout')) return;
            button.disabled = true;
            var selectedOperation = operationId;
            try {
                if (button.hasAttribute('data-hq-logout')) {
                    missionMapGeneration++;
                generation++;
                    window.clearTimeout(timer);
                    await api('logout', {}, true);
                    connected = false;
                    resetChannel();
                    window.clearTimeout(timer);
                    root.querySelector('[data-hq-login]').hidden = false;
                    root.querySelector('[data-hq-dashboard]').hidden = true;
                    document.querySelector('[data-hq-team-heading]').hidden = true;
                    renderTeamPlayers(null);
                    operationId = 0;
                } else if (button.dataset.hqStatus === 'reveal-map') {
                    await api('mission_map_reveal', { mission_id: button.dataset.hqMission }, true);
                    if (selectedOperation !== operationId || !root.isConnected) return;
                    report('Mapa compartido con el enlace del equipo.');
                    await refresh();
                } else {
                    await api(button.dataset.hqStatus === 'ack' ? 'ack' : 'mission_status', { mission_id: button.dataset.hqMission, status: button.dataset.hqStatus }, true);
                    report('Misión actualizada.');
                    await refresh();
                }
            } catch (error) { report(error.message, true); }
            finally { button.disabled = false; }
        });
        function visibility() { if (document.hidden) window.clearTimeout(timer); else if (connected && operationId) refresh(); }
        document.addEventListener('visibilitychange', visibility);
        window.initHqPage.cleanup = function () {
            if (!root.isConnected) {
                stopMissionSpeech();
                window.removeEventListener('pagehide', stopMissionSpeech);
                teamMapVersion++;
                closeAccessView();
                closeScriptRemove(false);
                generation++;
                window.clearTimeout(timer);
                document.removeEventListener('visibilitychange', visibility);
                document.body.classList.remove('burnout-popup-open');
            }
        };
        if (teamView) {
            refresh();
        } else {
            root.querySelector('[data-hq-send]').disabled = true;
            loadOperations().catch(function (error) { report(error.message, true); });
        }
    };
    if (!window.__burnoutLoadingPageScript) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initHqPage);
        else window.initHqPage();
    }
})();
