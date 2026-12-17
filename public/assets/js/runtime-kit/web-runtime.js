/*
 * Browser runtime bootstrap for the World Dataset Contract.
 */
(function () {
    'use strict';

    var runtime = window.ElonnWorldRuntime;
    var root = document.querySelector('[data-world-runtime]');
    var client = null;
    var authClient = null;
    var renderer = null;
    var state = null;
    var queryForm = null;
    var queryInput = null;
    var voiceButton = null;
    var recognition = null;
    var narrator = null;
    var lastNarratedObjectId = '';
    var spokenBehaviorKeys = {};
    var carryStorageKey = 'elonn.web.carry.panels.v1';
    var workspacePanelStorageKey = 'elonn.web.workspace.panel.v1';
    var uiStorageKey = 'elonn.web.runtime.ui.v1';
    var drag = null;
    var resize = null;
    var lastCarryTitleTap = null;
    var workspaceResultsCleared = false;
    // Set by the server when there is no auth cookie. In this mode the runtime renders
    // api.elonn's login / register Dataset instead of the member's world, and every operation
    // dispatch is an auth submission, not a World Call.
    var authMode = String(root && root.dataset.authMode || '') !== '';

    if (!root || !runtime) {
        return;
    }

    client = runtime.WorldClient(root);
    authClient = runtime.AuthClient(root);
    renderer = runtime.WebRenderer(root);
    recognition = speechRecognition();
    narrator = speechSynthesizer();

    renderer.status('Requesting World Dataset.', 'loading');
    renderer.render(runtime.SceneModel.loading());

    // The query form lives inside the workspace panel, which renderer.render() just built (once,
    // reused for every subsequent render) -- these elements don't exist before that first call.
    queryForm = root.querySelector('[data-runtime-query-form]');
    queryInput = root.querySelector('[data-runtime-query-input]');
    voiceButton = root.querySelector('[data-runtime-voice]');

    if (authMode) {
        // No member session -- the previous member's browser-local panels, workspace query
        // text and UI state must not bleed onto (or behind) the login screen. Find/search is a
        // World Call (submitQuery() below already refuses to dispatch one in authMode); the
        // template itself (runtime.php) does not emit [data-workspace-panel-mount] in authMode,
        // so ensureWorkspacePanel() already found nothing to mount above -- queryForm/queryInput/
        // voiceButton stay null, and every call site below already guards on that.
        clearLocalRuntimeState();
        renderAuthForm('login');
    } else {
        restoreLocalUiState();
        loadDataset({operation: 'world.restore'});
    }

    if (voiceButton) {
        voiceButton.disabled = !recognition;
        voiceButton.title = recognition ? 'Start voice input' : 'Voice input is unavailable in this browser.';
    }

    if (queryForm) {
        queryForm.addEventListener('submit', function (event) {
            var text = queryInput ? String(queryInput.value || '').trim() : '';
            event.preventDefault();
            if (text === '') {
                return;
            }
            submitQuery(text);
        });
    }
    if (queryInput) {
        queryInput.addEventListener('input', function () {
            persistLocalUiState();
        });
    }

    if (voiceButton && recognition) {
        voiceButton.addEventListener('click', function () {
            try {
                recognition.start();
            } catch (error) {
                renderer.status('Voice input could not start.', 'error');
            }
        });
    }

    root.addEventListener('click', function (event) {
        var closeButton = event.target.closest('[data-carry-panel-close]');
        var collapseButton = event.target.closest('[data-carry-panel-collapse]');
        var resizeHandle = event.target.closest('[data-carry-panel-resize]');
        var panelTitle = event.target.closest('[data-carry-panel-title]');
        var operationAction = event.target.closest('[data-operation-invocation]');
        var workspaceToggle = event.target.closest('[data-workspace-results-toggle]');
        var workspaceClear = event.target.closest('[data-workspace-results-clear]');
        var collectionButton = event.target.closest('[data-collection-id]');
        var objectButton = event.target.closest('button[data-object-id]');
        var worldBack = event.target.closest('[data-world-back]');
        var worldClose = event.target.closest('[data-world-close]');
        var regionFocus = event.target.closest('[data-focus-region]');

        if (closeButton && state) {
            event.preventDefault();
            closeCarryPanel(String(closeButton.dataset.carryPanelClose || ''));
            return;
        }

        if (collapseButton && state) {
            event.preventDefault();
            toggleCarryPanel(String(collapseButton.dataset.carryPanelCollapse || ''));
            return;
        }

        if (worldBack && state) {
            event.preventDefault();
            dispatchWorldNavigation('world.back', String(worldBack.dataset.worldBack || ''));
            return;
        }

        if (worldClose && state) {
            event.preventDefault();
            dispatchWorldNavigation('world.close', String(worldClose.dataset.worldClose || ''));
            return;
        }

        // Focusing a region displays content the document Object already carries, but it is
        // still a World operation -- world.focus_region pushes it onto the container's own
        // navigation history, the same one a document swap pushes onto (dev.elonn
        // canonical/context.md, Recognized detail: region focus). Returning to the region list
        // is an ordinary world.back -- the panel's own back control (present once depth > 0)
        // pops it exactly like any other navigation step; regions do not need a second one.
        if (regionFocus && state) {
            event.preventDefault();
            var regionOrigin = originObjectFor(regionFocus);
            if (regionOrigin !== '') {
                dispatchWorldNavigation('world.focus_region', regionOrigin, {region: String(regionFocus.dataset.focusRegion || '')});
            }
            return;
        }

        if (operationAction && state) {
            event.preventDefault();
            dispatchOperationAction(operationAction);
            return;
        }

        if (workspaceToggle && state) {
            event.preventDefault();
            toggleWorkspaceResults();
            return;
        }

        if (workspaceClear) {
            event.preventDefault();
            clearResults();
            return;
        }

        if (resizeHandle && state) {
            event.preventDefault();
            return;
        }

        if (panelTitle && state) {
            event.preventDefault();
            return;
        }

        if (objectButton && state) {
            var focusedId = String(objectButton.dataset.objectId || '');
            var originObject = originObjectFor(objectButton);
            selectObject(focusedId);
            if (openActionForObject(focusedId)) {
                // A card with an `open` action opens its Object on Carry. Fired from inside an
                // opened Object panel, World navigates that Object in place instead.
                openObject(focusedId, originObject);
            } else if (originObject !== '') {
                // Inside an opened Object, a card with no open action (a message, a participant)
                // is terminal content -- select it, never spawn a separate panel for it.
                renderState();
            } else {
                // A Finding with no open action: World opens the referenced Object on Carry
                // (dev.elonn canonical/layout.md, Finding). The runtime asks -- world.focus --
                // it does not pull the Object onto Carry itself.
                dispatchWorldNavigation('world.focus', focusedId);
            }
            return;
        }

        if (collectionButton && state) {
            selectCollection(String(collectionButton.dataset.collectionId || ''));
            return;
        }
    });

    root.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-operation-invocation-form]');
        if (!form || !state) {
            return;
        }
        event.preventDefault();
        submitOperationForm(form);
    });

    function submitOperationForm(form) {
        var base = null;
        var submitButton = form.querySelector('.operation-form__submit');
        var statusNode = form.querySelector('[data-operation-form-status]');
        var label = String(form.dataset.operationLabel || '') || (submitButton ? submitButton.textContent : 'Save');
        var payload = {};
        try {
            base = JSON.parse(String(form.dataset.operationBase || '{}'));
        } catch (error) {
            return;
        }
        if (!base || typeof base !== 'object' || Array.isArray(base)) {
            return;
        }

        if (base.payload && typeof base.payload === 'object' && !Array.isArray(base.payload)) {
            payload = Object.assign({}, base.payload);
        }

        new FormData(form).forEach(function (value, key) {
            payload[key] = value;
        });
        form.querySelectorAll('input[type="checkbox"]').forEach(function (checkbox) {
            payload[checkbox.name] = checkbox.checked;
        });
        // runtime-authoring-guide.md, Serialization: a Contract-declared integer/number
        // argument submits as a real JSON number, never the string every native <input
        // type="number"> element's own .value always is. An empty field submits null (a
        // deliberate "no value" per canonical/action.md's Initial values), never 0 or NaN.
        form.querySelectorAll('input[type="number"]').forEach(function (numberInput) {
            payload[numberInput.name] = numberInput.value === '' ? null : Number(numberInput.value);
        });
        // A field whose value is a structured record rather than form-native text (e.g. a
        // drawing_operation argument -- see drawingOperationInput) marks itself with
        // data-json-field so its string value is parsed back into a real object here, instead
        // of being sent as JSON-encoded text. Generic: any future structured argument type
        // reuses this same marker, not something specific to drawing.
        form.querySelectorAll('[data-json-field="true"]').forEach(function (field) {
            try {
                payload[field.name] = JSON.parse(field.value || 'null');
            } catch (error) {
                payload[field.name] = null;
            }
        });
        base.payload = payload;

        if (submitButton) {
            submitButton.disabled = true;
        }
        if (statusNode) {
            statusNode.textContent = 'Saving…';
            statusNode.dataset.state = 'loading';
        }

        dispatchOperationInvocation(base, {label: label}).then(function () {
            renderer.status(label + ' saved.', 'ready');
        }).catch(function (error) {
            var message = error && error.message ? error.message : label + ' failed.';
            var payloadErrors = error && error.payload && Array.isArray(error.payload.errors) ? error.payload.errors : [];
            // The target Object is generically gone -- Service Contracts already classify this
            // error (contract-authoring-guide.md, `class: not_found`), so the runtime detects
            // it from that class alone, never a Paint-specific error code or message string.
            var objectGone = String(base.object_id || '') !== '' && payloadErrors.some(function (item) {
                return item && item.class === 'not_found';
            });
            if (objectGone) {
                removeObjectSurface(String(base.object_id));
                return;
            }
            if (statusNode) {
                statusNode.textContent = message;
                statusNode.dataset.state = 'error';
            }
            if (submitButton) {
                submitButton.disabled = false;
            }
        });
    }

    // Bring any panel the member interacts with to the front -- a plain click anywhere
    // inside it, not only a title or resize drag. Capture phase so it runs before the
    // drag/resize/click handlers; never prevents default, so those still fire.
    root.addEventListener('pointerdown', function (event) {
        var el = event.target.closest('[data-carry-panel-id]');
        var panelState = el && state && event.button === 0
            ? carryPanel(String(el.dataset.carryPanelId || ''))
            : null;
        if (!panelState || Number(panelState.z || 0) >= nextCarryZ() - 1) {
            return;
        }
        bringCarryPanelForward(panelState.id);
        el.style.zIndex = String(panelState.z || 1);
        persistCarryPanels();
        persistWorkspacePanel();
    }, true);

    root.addEventListener('pointerdown', function (event) {
        var handle = event.target.closest('[data-carry-panel-resize]');
        var panel = handle ? handle.closest('[data-carry-panel-id]') : null;
        var panelState = null;
        var size = null;
        if (!handle || !panel || !state || event.button !== 0) {
            return;
        }
        panelState = carryPanel(String(panel.dataset.carryPanelId || ''));
        if (!panelState) {
            return;
        }
        bringCarryPanelForward(panelState.id);
        size = panel.getBoundingClientRect();
        resize = {
            id: panelState.id,
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            panelWidth: Number(panelState.width || size.width || 320),
            panelHeight: Number(panelState.height || size.height || 180),
            node: panel
        };
        panel.style.zIndex = String(panelState.z || 1);
        handle.setPointerCapture(event.pointerId);
        event.preventDefault();
    });

    root.addEventListener('pointerdown', function (event) {
        var title = event.target.closest('[data-carry-panel-title]');
        var panel = title ? title.closest('[data-carry-panel-id]') : null;
        var panelState = null;
        // [data-carry-panel-title] marks the whole header (title text + header actions), so a
        // header button click also matches .closest() here -- exclude the actions area entirely,
        // not just the close button, so extra header actions (Hide/Clear on the workspace panel)
        // never get hijacked into starting a drag instead of firing their own click.
        if (event.target.closest('.carry-object-panel__actions') || event.target.closest('[data-carry-panel-resize]') || !title || !panel || !state || event.button !== 0) {
            return;
        }
        panelState = carryPanel(String(panel.dataset.carryPanelId || ''));
        if (!panelState) {
            return;
        }
        bringCarryPanelForward(panelState.id);
        drag = {
            id: panelState.id,
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            panelX: Number(panelState.x || 0),
            panelY: Number(panelState.y || 0),
            node: panel,
            moved: false
        };
        panel.style.zIndex = String(panelState.z || 1);
        title.setPointerCapture(event.pointerId);
        event.preventDefault();
    });

    window.addEventListener('pointermove', function (event) {
        var panelState = null;
        var bounds = null;
        if (resize && resize.pointerId === event.pointerId && state) {
            panelState = carryPanel(resize.id);
            if (!panelState) {
                return;
            }
            bounds = resizeBounds(resize.node, panelState);
            panelState.width = clamp(resize.panelWidth + event.clientX - resize.startX, bounds.minWidth, bounds.maxWidth);
            panelState.height = clamp(resize.panelHeight + event.clientY - resize.startY, bounds.minHeight, bounds.maxHeight);
            if (resize.node) {
                resize.node.style.width = panelState.width + 'px';
                resize.node.style.height = panelState.height + 'px';
            }
            event.preventDefault();
            return;
        }
        if (!drag || drag.pointerId !== event.pointerId || !state) {
            return;
        }
        panelState = carryPanel(drag.id);
        if (!panelState) {
            return;
        }
        if (Math.abs(event.clientX - drag.startX) > 4 || Math.abs(event.clientY - drag.startY) > 4) {
            drag.moved = true;
        }
        bounds = carryBounds(drag.node);
        panelState.x = clamp(drag.panelX + event.clientX - drag.startX, bounds.minX, bounds.maxX);
        panelState.y = clamp(drag.panelY + event.clientY - drag.startY, bounds.minY, bounds.maxY);
        if (drag.node) {
            drag.node.style.left = panelState.x + 'px';
            drag.node.style.top = panelState.y + 'px';
        }
        event.preventDefault();
    });

    window.addEventListener('pointerup', endDrag);
    window.addEventListener('pointercancel', endDrag);

    function loadDataset(runtimeState) {
        return client.loadDataset(runtimeState).then(function (payload) {
            replaceDataset(payload, runtimeState);
            applyTheme(payload);
            var status = datasetStatus(payload);
            renderer.status(status.message, status.state);
            return payload;
        }).catch(function (error) {
            var message = error && error.message ? error.message : 'World Dataset unavailable.';
            if (runtimeState && String(runtimeState.operation || '') === 'world.clear') {
                workspaceResultsCleared = false;
                persistLocalUiState();
            }
            renderer.status(message, 'error');
            if (!runtimeState || !runtimeState.operationInvocation) {
                renderer.render(runtime.SceneModel.error(message));
            }
            throw error;
        });
    }

    function submitQuery(text) {
        if (authMode) {
            return;
        }
        // A fresh Entry search carries no focused-Finding context. World distinguishes a
        // bare search from focusing a Finding by the operation (world.compose vs world.focus
        // / an open Action), not by context.focus, so the runtime does not scrub its own
        // selection here -- it just does not echo one on a bare search.
        //
        // No threadId here either (2026-10-14; was `state ? state.threadId : ''`, carried
        // over from whichever Thread the member last opened/focused -- stale and invisible,
        // since nothing resets it, and NOT the same thing as the member choosing to continue
        // that Thread). The main Entry is for starting something new -- world-client.js's own
        // contract is that omitting thread_id always starts a fresh, independent Thread.
        // Continuing a specific Finding's own conversation is its own reply Action on that
        // Finding (dev.elonn canonical/object.md, the generic Finding-and-reply model),
        // submitted through the ordinary operation-invocation-form path, not through here.
        var request = {
            inputText: text,
            runtimeSessionId: state ? state.runtimeSessionId : '',
            threadId: '',
            selectedObjectId: '',
            selectedCollectionId: ''
        };

        var panel = carryPanel('workspace-results');
        if (panel) {
            panel.collapsed = false;
        }
        workspaceResultsCleared = false;
        renderer.status('Requesting World Dataset.', 'loading');
        browserOrigin().then(function (origin) {
            request.origin = origin;
            request.radiusMeters = 1000;
            loadDataset(request);
        }).catch(function () {
            loadDataset(request);
        });
    }

    function browserOrigin() {
        return new Promise(function (resolve, reject) {
            if (!navigator.geolocation) {
                reject(new Error('Location is required for nearby requests.'));
                return;
            }
            navigator.geolocation.getCurrentPosition(function (position) {
                var coords = position && position.coords ? position.coords : {};
                var latitude = Number(coords.latitude);
                var longitude = Number(coords.longitude);
                if (!isFinite(latitude) || !isFinite(longitude)) {
                    reject(new Error('Location is required for nearby requests.'));
                    return;
                }
                resolve({
                    latitude: latitude,
                    longitude: longitude
                });
            }, function () {
                reject(new Error('Location is required for nearby requests.'));
            }, {
                enableHighAccuracy: false,
                maximumAge: 60000,
                timeout: 8000
            });
        });
    }

    // World returns a full cumulative snapshot on every path (composeFindings merges prior
    // Findings forward; back/close/clear return the whole placed state). The client never
    // re-merges a Dataset -- a stale client merge would revive an Object World just dropped.
    function replaceDataset(payload, runtimeState) {
        var parsed = runtime.DatasetParser.parse(payload);
        state = runtime.StateIndexer.build(parsed);
        state.carryPanels = reconcileCarryPanels(carryPanelSeed());
        state.workspacePanel = reconcileWorkspacePanel(loadWorkspacePanel());
        persistCarryPanels();
        persistLocalUiState();
        renderState();
        speakNarrationFor(state);
        speakContentBehaviorsFor(state);
    }

    /*
     * Any Object's own content.narration gets spoken once, the moment it becomes the effective
     * content of an opened Carry panel -- a generic Runtime primitive (the same category Android
     * XR's Narrator.kt speaks through the platform TextToSpeech), not something keyed to any one
     * Service. A container whose in-place step replaced its subject (Composer::
     * navigatedSubject()) never changes its own id/content, so what is actually shown -- and
     * narrated -- is its current subject when one is set, never the container's own unchanging
     * content, exactly as openedObjectBody() (web-renderer.js) resolves it.
     */
    function speakNarrationFor(nextState) {
        if (!narrator || !nextState) {
            return;
        }
        var effectiveIds = (nextState.openedObjects || []).map(function (opened) {
            var subject = String(opened.subject || '');
            return subject !== '' ? subject : String(opened.id || '');
        });
        for (var i = 0; i < effectiveIds.length; i++) {
            var id = effectiveIds[i];
            if (id === lastNarratedObjectId) {
                continue;
            }
            var object = (nextState.indexes && nextState.indexes.objects[id]) || null;
            var narration = object && object.content && typeof object.content.narration === 'object'
                ? object.content.narration
                : null;
            if (narration) {
                // World (Composer::withSpokenNarration()) already finishes this text for speech
                // -- speech_text is the same text with its one known TTS-pronunciation fix
                // already applied; text itself (also what's shown on screen) is used only when
                // a Service's narration predates that field.
                var spokenText = String(narration.speech_text || narration.text || '');
                narrator.speak(spokenText, String(narration.language || ''));
                lastNarratedObjectId = id;
                return;
            }
        }
    }

    /*
     * A content.body node's own `behavior.speech` request (dev.elonn canonical/object.md,
     * Behavior) -- distinct from an Object's own content.narration above: this is a
     * node-level request any Service may make on any text-bearing node, not a single
     * Object-level narration. Fires on transition, never on presence (Trigger semantics,
     * same section): keyed by the containing Object's id together with the node's own text,
     * so redelivering the same resolved Dataset -- a refresh, an unrelated sibling update --
     * never speaks the same text twice. A node's text changing, or the same text appearing on
     * a newly opened Object, is treated as a new request. This Runtime has no stable id for a
     * content.body node (object.md, Content body -- only independently promoted content is
     * given one), so text is the practical correlation key here, alongside the Object id;
     * two sibling nodes with identical text on the same Object are treated as one request,
     * an accepted edge case rather than a reason to invent node ids speculatively.
     */
    function speakContentBehaviorsFor(nextState) {
        if (!narrator || !nextState) {
            return;
        }
        var effectiveIds = (nextState.openedObjects || []).map(function (opened) {
            var subject = String(opened.subject || '');
            return subject !== '' ? subject : String(opened.id || '');
        });
        effectiveIds.forEach(function (id) {
            var object = (nextState.indexes && nextState.indexes.objects[id]) || null;
            var body = object && object.content && Array.isArray(object.content.body) ? object.content.body : [];
            speakBehaviorNodesIn(body, id);
        });
    }

    function speakBehaviorNodesIn(nodes, objectId) {
        (Array.isArray(nodes) ? nodes : []).forEach(function (node) {
            if (!node || typeof node !== 'object') {
                return;
            }
            var behavior = node.behavior && typeof node.behavior === 'object' ? node.behavior : null;
            var text = String(node.text || '');
            if (behavior && behavior.speech === true && text !== '') {
                var key = objectId + '#speech#' + text;
                if (!spokenBehaviorKeys[key]) {
                    spokenBehaviorKeys[key] = true;
                    narrator.speak(text, '');
                }
            }
            var kind = String(node.node || '');
            if ((kind === 'group' || kind === 'section') && Array.isArray(node.content)) {
                speakBehaviorNodesIn(node.content, objectId);
            }
            if (kind === 'list' && Array.isArray(node.items)) {
                node.items.forEach(function (item) {
                    if (item && Array.isArray(item.content)) {
                        speakBehaviorNodesIn(item.content, objectId);
                    }
                });
            }
        });
    }

    /*
     * A carry panel exists for exactly the Objects World currently has a carry Placement for
     * (state.openedObjects -- StateIndexer's own reading of those Placements, already filtered
     * to Objects that exist). That list is the only source of *which* panels exist; local
     * storage is consulted only for *where* a remembered one last sat (position/size/z/
     * collapsed), never as a second, independent way for a panel to exist. An Object whose
     * Placement is gone -- world.close removes it unconditionally, even when the Object itself
     * survives as a kept Finding (Composer::close()) -- has no panel here, full stop; whatever
     * geometry local storage still remembers for it just sits unused unless that Object is
     * carry-placed again later. (REGRESSION, found live: treating a locally-remembered entry as
     * a panel in its own right, filtered only by whether its Object still existed, let a just-
     * closed Demo beat panel's Object -- kept as a Finding -- reappear as a plain carried-Finding
     * card right where the closed panel had been, needing a second close for the same Object.)
     */
    function carryPanelSeed() {
        var geometryByObject = {};
        var topZ = 20;
        loadCarryPanels().forEach(function (panel) {
            var objectId = String(panel && (panel.objectId || panel.id) || '');
            if (objectId === '' || geometryByObject[objectId]) {
                return;
            }
            geometryByObject[objectId] = panel;
            topZ = Math.max(topZ, Number(panel.z || 0));
        });
        // state.workspacePanel is NOT yet set at this point -- carryPanelSeed() runs as part of
        // building the brand-new `state` object this very render pass assigns
        // (state.workspacePanel is only set on the line right after), so state.workspacePanel is
        // always undefined here and this check always silently no-ops. Read the persisted
        // workspace panel directly instead: confirmed live, a fresh search brings the Results
        // pane's z well above this function's 20 baseline (nextCarryZ()/bringCarryPanelForward),
        // and a newly opened Object's panel -- seeded below with z relative to this topZ, never
        // accounting for that -- rendered BEHIND the Results pane instead of in front of it.
        topZ = Math.max(topZ, Number(loadWorkspacePanel().z || 0));
        // World lists the just-opened Object first in openedObjects (its carry Placement is
        // prepended), so lower index == more recently opened. On a cold load several opened
        // Objects seed here at once; the newest must land ON TOP, not behind an Object that
        // was already open (e.g. the Dashboard it was launched from).
        var openedList = (state && state.openedObjects || []);
        var newIndex = 0;
        return openedList.map(function (opened, listIndex) {
            var objectId = String(opened.id || '');
            if (objectId === '') {
                return null;
            }
            var remembered = geometryByObject[objectId];
            if (remembered) {
                // Persisted geometry (a prior drag/resize) wins -- only id/objectId/opened
                // are this function's own concern.
                return Object.assign({}, remembered, {id: 'carry-panel:' + objectId, objectId: objectId, opened: true});
            }
            // A freshly opened Object gets room to show a conversation or a browse, staggered
            // so it clears the Results pane, and a z ABOVE every existing box and the Results
            // pane -- it opens in front, and its controls actually receive pointer events.
            newIndex += 1;
            return {
                id: 'carry-panel:' + objectId,
                objectId: objectId,
                x: 24 + newIndex * 24,
                y: 88 + newIndex * 24,
                width: 400,
                height: 420,
                z: topZ + (openedList.length - listIndex),
                opened: true
            };
        }).filter(function (panel) {
            return panel !== null;
        });
    }

    function isOpenedObjectPanel(objectId) {
        return (state && state.openedObjects || []).some(function (opened) {
            return String(opened.id || '') === String(objectId || '');
        });
    }

    function renderState() {
        var panel = carryPanel('workspace-results') || {};
        renderer.render(runtime.SceneModel.fromState(state), {
            workspace: {
                collapsed: panel.collapsed === true,
                closed: false,
                emptyVisible: workspaceResultsCleared,
                x: panel.x,
                y: panel.y,
                width: panel.width,
                height: panel.height,
                z: panel.z
            }
        });
    }

    /*
     * The clear control clears the Results pane (see dev.elonn canonical/layout.md, Entry).
     * world.clear removes the Findings from saved World state and has no effect on Carry,
     * Field, or Objects placed on either layer. The local flag hides the list immediately so
     * there is no round-trip flicker; the world.clear response resets it with the (now empty)
     * Findings.
     */
    function clearResults() {
        var panel = carryPanel('workspace-results');
        if (panel) {
            panel.collapsed = false;
        }
        workspaceResultsCleared = true;
        if (queryInput) {
            queryInput.value = '';
            queryInput.focus();
        }
        persistCarryPanels();
        persistLocalUiState();
        renderState();
        loadDataset({
            operation: 'world.clear',
            runtimeSessionId: state ? state.runtimeSessionId : '',
            threadId: state ? state.threadId : '',
            inputText: 'world.clear'
        }).then(function () {
            workspaceResultsCleared = false;
            persistLocalUiState();
            renderState();
            renderer.status('Results cleared.', 'neutral');
        }).catch(function () {
            workspaceResultsCleared = false;
            persistLocalUiState();
            renderState();
        });
    }

    function toggleWorkspaceResults() {
        toggleCarryPanel('workspace-results');
    }

    // Fetch api.elonn's login / register screen and render it through the ordinary Dataset
    // pipeline -- the same parser, scene model and renderer used for the member's world. All
    // display copy (title, help, error text) rides on the Dataset; nothing is authored here.
    function renderAuthForm(mode) {
        return authClient.loadForm(mode).then(function (dataset) {
            replaceDataset(dataset, {operation: 'identity.auth_form'});
            var status = datasetStatus(dataset);
            renderer.status(status.message, status.state);
        }).catch(function (error) {
            renderer.status(authFailureText(error), 'error');
        });
    }

    // The auth request itself failed (network / api.elonn down) -- there is no Dataset to
    // read a status from, so this is the runtime's own fallback, not World-authored copy.
    function authFailureText(error) {
        return error && error.message ? error.message : 'Sign-in is unavailable right now.';
    }

    // In authMode every operation dispatch is an auth action, never a World Call.
    function handleAuthInvocation(command) {
        var operation = String(command && command.operation || '');
        if (operation === 'identity.auth_form') {
            return renderAuthForm(String(command && command.switch_mode || 'login'));
        }
        if (operation !== 'identity.login' && operation !== 'identity.register') {
            return Promise.resolve();
        }
        return authClient.submit(operation, command && command.payload).then(function (result) {
            var context = result && typeof result.context === 'object' ? result.context : {};
            if (context.status === 'ok') {
                // The shared auth cookie is set; reload into the authenticated world.
                window.location.reload();
                return;
            }
            // api returned the same form Dataset with a validation / credential error on it;
            // the error text rides on the form object, so re-rendering it is enough.
            replaceDataset(result, {operation: 'identity.auth_form'});
        }).catch(function (error) {
            renderer.status(authFailureText(error), 'error');
        });
    }

    function dispatchOperationInvocation(command, opts) {
        // Logout rides on every member.profile object; it is a direct api call, not a World
        // Call, in or out of authMode.
        if (String(command && command.operation || '') === 'identity.logout') {
            return authClient.logout().then(function () {
                window.location.reload();
            });
        }
        if (authMode) {
            return handleAuthInvocation(command);
        }
        opts = opts && typeof opts === 'object' ? opts : {};
        var objectId = String(command && command.object_id || '');
        var originObject = String(opts.originObject || '');
        if (originObject === '') {
            // A result not navigated into an opened Object lands as Findings in the Results
            // pane -- make sure it is visible and on top so the member sees what they asked for.
            var panel = carryPanel('workspace-results');
            if (panel) {
                panel.collapsed = false;
                bringCarryPanelForward('workspace-results');
            }
            workspaceResultsCleared = false;
        }
        // input_text records what the member actually did, for the Turn it produces in the
        // Thread/Findings. A typed search carries its own text on the command; a button/form
        // invocation carries none, so the caller passes the action's own already-resolved
        // label (opts.label) -- the real, distinct description of that action, not an
        // invented one. Only when neither exists (should not happen for a well-formed
        // invocation) does this fall back to a generic label.
        var label = String(opts.label || '');
        renderer.status('Requesting World Dataset.', 'loading');
        return loadDataset({
            runtimeSessionId: state ? state.runtimeSessionId : '',
            threadId: state ? state.threadId : '',
            selectedObjectId: objectId,
            selectedCollectionId: state ? state.selectedCollectionId : '',
            inputText: String(command && command.input_text || label || 'Action'),
            operationInvocation: command,
            originObject: originObject
        });
    }

    function dispatchOperationAction(control) {
        var command = null;
        try {
            command = JSON.parse(String(control.dataset.operationInvocation || '{}'));
        } catch (error) {
            renderer.status('Action could not be read.', 'error');
            return;
        }
        if (!command || typeof command !== 'object' || Array.isArray(command)) {
            renderer.status('Action could not be read.', 'error');
            return;
        }
        // An action fired from inside an opened Object panel (Reply, RSVP, Save, a nested
        // entrance) navigates that Object in place; otherwise its result lands as Findings.
        var originObject = originObjectFor(control);
        var opts = originObject !== '' ? {originObject: originObject} : {};
        // The clicked control's own text is the action's already-resolved label (set by
        // actionButton/operationLine from action.label) -- the real record of what the
        // member clicked, read back rather than re-derived.
        opts.label = String(control.textContent || '').trim();
        dispatchOperationInvocation(command, opts);
    }

    function removeObjectSurface(objectId) {
        objectId = String(objectId || '');
        if (objectId === '' || !state) {
            return;
        }
        state.carryPanels = (state.carryPanels || []).filter(function (panel) {
            return String(panel.objectId || '') !== objectId;
        });
        if (state.selectedObjectId === objectId) {
            state.selectedObjectId = '';
        }
        persistCarryPanels();
        renderState();
    }

    function selectCollection(collectionId) {
        var collection = state.indexes.collections[collectionId] || null;
        var firstItem = null;
        if (!collection) {
            return;
        }
        state.selectedCollectionId = collectionId;
        firstItem = runtime.Common.sectionItems({items: collection.items})[0] || {};
        firstItem = runtime.Common.itemIds(collection.items)[0] || '';
        if (firstItem && state.indexes.objects[String(firstItem)]) {
            state.selectedObjectId = String(firstItem);
        }
        renderState();
    }

    function selectObject(objectId) {
        if (!state.indexes.objects[objectId]) {
            return;
        }
        state.selectedObjectId = objectId;
        state.selectedCollectionId = collectionContainingObject(state, objectId) || state.selectedCollectionId;
    }

    function toggleCarryPanel(panelId) {
        var panel = carryPanel(panelId);
        if (!panel) {
            return;
        }
        panel.collapsed = panel.collapsed !== true;
        bringCarryPanelForward(panelId);
        persistCarryPanels();
        renderState();
    }

    function closeCarryPanel(panelId) {
        var objectId = String(panelId || '').indexOf('carry-panel:') === 0
            ? String(panelId).slice('carry-panel:'.length)
            : String(panelId || '');
        // Closing an Object World opened on Carry is a world.close (it leaves saved state).
        // Closing a client-only Finding panel just removes the panel.
        if (isOpenedObjectPanel(objectId)) {
            dispatchWorldNavigation('world.close', objectId);
            return;
        }
        state.carryPanels = (state.carryPanels || []).filter(function (panel) {
            return String(panel.id || '') !== panelId;
        });
        persistCarryPanels();
        renderState();
    }

    function bringCarryPanelForward(panelId) {
        var panel = carryPanel(panelId);
        if (!panel) {
            return;
        }
        panel.z = nextCarryZ();
    }

    /*
     * Resolves any panel by id, real carried object or the workspace results panel alike -- the
     * same generic lookup every drag/resize/collapse handler already uses regardless of which
     * kind of panel it's operating on.
     */
    function carryPanel(panelId) {
        var match = null;
        if (!state) {
            return null;
        }
        if (panelId === 'workspace-results') {
            return state.workspacePanel || null;
        }
        (state.carryPanels || []).some(function (panel) {
            if (String(panel.id || '') === panelId) {
                match = panel;
                return true;
            }
            return false;
        });
        return match;
    }

    function nextCarryZ() {
        var max = 20;
        (state.carryPanels || []).forEach(function (panel) {
            max = Math.max(max, Number(panel.z || 0));
        });
        if (state.workspacePanel) {
            max = Math.max(max, Number(state.workspacePanel.z || 0));
        }
        return max + 1;
    }

    function carrySnapshot(object) {
        return {
            id: String(object.id || ''),
            type: String(object.type || 'object'),
            title: String(object.title || 'Object'),
            summary: String(object.summary || ''),
            content: object.content || {},
            format: String(object.format || ''),
            metadata: object.metadata || {},
            visibility: object.visibility || {},
            permissions: object.permissions || {},
            availability: object.availability || {},
            resources: object.resources || []
        };
    }

    function reconcileCarryPanels(panels) {
        var rootBounds = root.getBoundingClientRect();
        return panels.map(function (panel) {
            var object = state.indexes.objects[String(panel.objectId || '')] || null;
            var width = 320;
            var height = 180;
            var x = 72;
            var y = 116;
            if (!object) {
                return null;
            }
            width = clamp(Number(panel.width || 320), 220, Math.max(220, rootBounds.width));
            height = clamp(Number(panel.height || 180), 120, Math.max(120, rootBounds.height));
            x = clamp(Number(panel.x != null ? panel.x : 72), 0, Math.max(0, rootBounds.width - width));
            y = clamp(Number(panel.y != null ? panel.y : 116), 0, Math.max(0, rootBounds.height - height));
            return {
                id: String(panel.id || 'carry-panel:' + String(panel.objectId || '')),
                objectId: String(panel.objectId || object.id || ''),
                object: carrySnapshot(object),
                x: x,
                y: y,
                width: width,
                height: height,
                // Floor at 21: above the Results pane (10) and the field layers, so the box
                // is the frontmost thing at its position and actually receives pointer events.
                z: Math.max(21, Number(panel.z || 0)),
                collapsed: panel.collapsed === true
            };
        }).filter(function (panel) {
            return panel && panel.objectId !== '';
        });
    }

    function loadCarryPanels() {
        var stored = '';
        try {
            stored = window.localStorage ? window.localStorage.getItem(carryStorageKey) : '';
            return stored ? JSON.parse(stored) : [];
        } catch (error) {
            return [];
        }
    }

    // Drop every browser-local trace of a member session (carry panels, workspace panel +
    // its query text, misc UI state). Used when the runtime loads with no auth cookie.
    function clearLocalRuntimeState() {
        try {
            if (window.localStorage) {
                window.localStorage.removeItem(carryStorageKey);
                window.localStorage.removeItem(workspacePanelStorageKey);
                window.localStorage.removeItem(uiStorageKey);
            }
        } catch (error) {
            // localStorage unavailable / full -- nothing to clear.
        }
    }

    function persistCarryPanels() {
        try {
            if (window.localStorage) {
                window.localStorage.setItem(carryStorageKey, JSON.stringify(state.carryPanels || []));
            }
        } catch (error) {
            renderer.status('Carry panels could not be saved locally.', 'error');
        }
        persistWorkspacePanel();
    }

    function persistWorkspacePanel() {
        try {
            if (window.localStorage && state && state.workspacePanel) {
                window.localStorage.setItem(workspacePanelStorageKey, JSON.stringify(state.workspacePanel));
            }
        } catch (error) {
            renderer.status('Workspace panel could not be saved locally.', 'error');
        }
    }

    function loadWorkspacePanel() {
        var stored = '';
        try {
            stored = window.localStorage ? window.localStorage.getItem(workspacePanelStorageKey) : '';
            return stored ? JSON.parse(stored) : {};
        } catch (error) {
            return {};
        }
    }

    /*
     * Same shape as reconcileCarryPanels() -- clamp persisted geometry to the current viewport.
     * Width defaults to a readable column, capped so lines of text don't stretch edge-to-edge on
     * a wide desktop viewport. Height has no such reason to be capped short: it defaults to
     * nearly the full available viewport height (matching width's own top/bottom margin), so the
     * working space actually uses the vertical room it has instead of leaving most of it empty.
     * A member who has already dragged or resized the panel keeps their own saved geometry either
     * way -- this only changes the default for one who hasn't.
     */
    function reconcileWorkspacePanel(saved) {
        var rootBounds = root.getBoundingClientRect();
        var defaultWidth = Math.min(620, Math.max(320, rootBounds.width));
        var width = clamp(Number(saved.width || defaultWidth), 320, Math.max(320, rootBounds.width));
        var defaultHeight = rootBounds.height;
        var height = clamp(Number(saved.height || defaultHeight), 160, Math.max(160, rootBounds.height));
        var defaultX = (rootBounds.width - width) / 2;
        var x = clamp(saved.x != null ? Number(saved.x) : defaultX, 0, Math.max(0, rootBounds.width - width));
        var y = clamp(Number(saved.y != null ? saved.y : 0), 0, Math.max(0, rootBounds.height - height));
        return {
            id: 'workspace-results',
            x: x,
            y: y,
            width: width,
            height: height,
            z: Number(saved.z || 10),
            collapsed: saved.collapsed === true
        };
    }

    /*
     * The id of the opened Object a node sits inside -- the [data-origin-object] the renderer
     * stamped on that Object's panel content from its Placement -- or '' when the node is not
     * inside an opened Object (the Results pane, a client-only Finding box). Sent verbatim on
     * the Call: World decides whether it means navigate-in-place, and never does for a
     * Dashboard (world.elonn Composer::isDashboardObject). The runtime reads the one stamped
     * attribute; it does not walk the panel tree or branch on Object type.
     */
    function originObjectFor(node) {
        var host = node && node.closest ? node.closest('[data-origin-object]') : null;
        return host && host.dataset.originObject ? String(host.dataset.originObject) : '';
    }

    function openActionForObject(objectId) {
        var match = null;
        var object = (state && state.indexes && state.indexes.objects[String(objectId || '')]) || null;
        ((object && Array.isArray(object.actions)) ? object.actions : []).some(function (action) {
            var invocation = action.operation_invocation && typeof action.operation_invocation === 'object' ? action.operation_invocation : null;
            if ((action.type === 'open' || action.type === 'open_object') && invocation) {
                // dataset-parser.js already resolved this action's real label (content.label,
                // falling back through content.name/action.label/action.name); carry it through
                // so the Turn this invocation produces is labeled with it too, not dropped here.
                match = {invocation: invocation, label: String(action.label || '')};
                return true;
            }
            return false;
        });
        return match;
    }

    /*
     * Focusing a card that opens an Object: with an open action, invoke it -- the Service places
     * the Object on Carry and World opens it (or, fired from inside an opened Object, navigates
     * that Object in place). With no open action, ask World to focus it (world.focus) -- World
     * places it on Carry.
     */
    function openObject(objectId, originObject) {
        var open = openActionForObject(objectId);
        if (!open) {
            dispatchWorldNavigation('world.focus', objectId);
            return;
        }
        var opts = originObject !== '' ? {originObject: originObject} : {};
        opts.label = open.label;
        dispatchOperationInvocation(open.invocation, opts);
    }

    function dispatchWorldNavigation(operation, objectId, extra) {
        if (String(objectId || '') === '') {
            return;
        }
        extra = extra && typeof extra === 'object' ? extra : {};
        renderer.status('Requesting World Dataset.', 'loading');
        loadDataset(Object.assign({
            operation: operation,
            originObject: String(objectId),
            runtimeSessionId: state ? state.runtimeSessionId : '',
            threadId: state ? state.threadId : '',
            selectedObjectId: state ? state.selectedObjectId : '',
            inputText: operation
        }, extra));
    }

    function restoreLocalUiState() {
        var saved = loadLocalUiState();
        if (queryInput && typeof saved.query === 'string') {
            queryInput.value = saved.query;
        }
        workspaceResultsCleared = saved.workspace && saved.workspace.cleared === true;
    }

    function persistLocalUiState() {
        var next = {
            query: queryInput ? String(queryInput.value || '') : '',
            workspace: {
                cleared: workspaceResultsCleared
            }
        };
        try {
            if (window.localStorage) {
                window.localStorage.setItem(uiStorageKey, JSON.stringify(next));
            }
        } catch (error) {
            renderer.status('Runtime UI state could not be saved locally.', 'error');
        }
    }

    function loadLocalUiState() {
        var stored = '';
        var decoded = null;
        try {
            stored = window.localStorage ? window.localStorage.getItem(uiStorageKey) : '';
            decoded = stored ? JSON.parse(stored) : {};
            return decoded && typeof decoded === 'object' && !Array.isArray(decoded) ? decoded : {};
        } catch (error) {
            return {};
        }
    }

    function endDrag(event) {
        if (resize && resize.pointerId === event.pointerId) {
            persistCarryPanels();
            resize = null;
            return;
        }
        if (!drag || drag.pointerId !== event.pointerId) {
            return;
        }
        if (drag.moved !== true) {
            recordTitleTap(drag.id);
        }
        persistCarryPanels();
        drag = null;
    }

    function recordTitleTap(panelId) {
        var now = Date.now();
        if (lastCarryTitleTap
            && lastCarryTitleTap.id === panelId
            && now - lastCarryTitleTap.time <= 420
        ) {
            lastCarryTitleTap = null;
            togglePanel(panelId);
            return;
        }
        lastCarryTitleTap = {
            id: panelId,
            time: now
        };
    }

    function togglePanel(panelId) {
        toggleCarryPanel(panelId);
    }

    function carryBounds(panel) {
        var width = panel ? panel.offsetWidth : 320;
        var height = panel ? panel.offsetHeight : 160;
        var rootBounds = root.getBoundingClientRect();
        return {
            minX: 0,
            minY: 0,
            maxX: Math.max(0, rootBounds.width - width),
            maxY: Math.max(0, rootBounds.height - height)
        };
    }

    function resizeBounds(panel, panelState) {
        var rootBounds = root.getBoundingClientRect();
        var x = Number(panelState.x || 0);
        var y = Number(panelState.y || 0);
        return {
            minWidth: 220,
            minHeight: 120,
            maxWidth: Math.max(220, rootBounds.width - x),
            maxHeight: Math.max(120, rootBounds.height - y)
        };
    }


    function domainFromUrl(value) {
        try {
            return value ? (new URL(value, window.location.origin)).hostname : '';
        } catch (error) {
            return '';
        }
    }

    function clamp(value, min, max) {
        return Math.min(Math.max(value, min), max);
    }

    function collectionContainingObject(currentState, objectId) {
        var selected = currentState.indexes.collections[currentState.selectedCollectionId] || null;
        if (selected && collectionContains(selected, objectId)) {
            return String(selected.id || '');
        }
        var collectionIds = currentState.orderedCollectionIds || [];
        var match = '';
        collectionIds.some(function (collectionId) {
            var collection = currentState.indexes.collections[collectionId] || null;
            if (collection && collectionContains(collection, objectId)) {
                match = collectionId;
                return true;
            }
            return false;
        });
        return match;
    }

    function collectionContains(collection, objectId) {
        return runtime.Common.sectionItems({items: collection.items}).some(function (item) {
            return runtime.Common.itemIds(collection.items).indexOf(objectId) !== -1;
        }) || runtime.Common.itemIds(collection.items).indexOf(objectId) !== -1;
    }

    /*
     * The status line for a World Dataset comes from World: context.status carries the one
     * severity it resolved for this response and the member-facing message for it (see
     * world.elonn StatusResolver). The runtime renders that message and maps the severity to
     * a display state; it does not inspect the error list to decide severity or author copy.
     * A Dataset with no World-resolved status (an api.elonn auth form) reports only whether
     * it carries errors.
     */
    function datasetStatus(payload) {
        var context = payload && typeof payload.context === 'object' ? payload.context : null;
        var status = context && typeof context.status === 'object' ? context.status : null;
        if (status) {
            var severity = String(status.severity || 'ok');
            return {
                message: String(status.message || ''),
                state: severity === 'error' ? 'error' : (severity === 'notice' ? 'notice' : 'ready')
            };
        }
        var errors = payload && Array.isArray(payload.errors) ? payload.errors : [];
        return {message: '', state: errors.length > 0 ? 'error' : 'ready'};
    }

    /**
     * Applies the member's effective theme (context.theme) as CSS custom properties on the
     * document root, same one-per-response treatment as datasetStatus() above. Absent on an
     * unauthenticated Dataset (the auth form never goes through World, so it has no theme to
     * apply) -- ThemeApplier.apply() is a safe no-op when theme is missing.
     */
    function applyTheme(payload) {
        var context = payload && typeof payload.context === 'object' ? payload.context : null;
        var theme = context && typeof context.theme === 'object' ? context.theme : null;
        runtime.ThemeApplier.apply(document.documentElement, theme);
    }

    function speechRecognition() {
        var SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition || null;
        var instance = null;
        if (!SpeechRecognition) {
            return null;
        }
        instance = new SpeechRecognition();
        instance.continuous = false;
        instance.interimResults = false;
        instance.lang = String(navigator.language || 'en-US');
        instance.onstart = function () {
            renderer.status('Listening.', 'loading');
        };
        instance.onerror = function () {
            renderer.status('Voice input failed.', 'error');
        };
        instance.onresult = function (event) {
            var result = event.results && event.results[0] && event.results[0][0]
                ? String(event.results[0][0].transcript || '').trim()
                : '';
            if (result !== '' && queryInput) {
                queryInput.value = result;
                queryInput.focus();
            }
            renderer.status('Voice input ready.', 'ready');
        };

        return instance;
    }

    /*
     * Wraps the browser's native Web Speech API (window.speechSynthesis): narration is spoken
     * through whatever voice the browser/OS already provides, not pre-recorded audio. A generic
     * Runtime primitive -- any Object's own content.narration gets spoken when it appears
     * (speakNarrationFor(), above), not something keyed to any one Service. speak() does no
     * text manipulation of its own -- any pronunciation fix (e.g. "Elonn" read as "Ellen" by a
     * common English voice) is World's job (world.elonn's Composer::withSpokenNarration()),
     * already applied to whatever text speakNarrationFor() passes in.
     *
     * Whether a given browser/OS actually ships a working voice is not this Runtime's to
     * guess at -- speechSynthesis.speak() on an engine with no voices installed fails silently
     * (no error, no sound), the same real, expected possible outcome documented for Android XR's
     * own Narrator.kt/TextToSpeech. Some browsers also require an initial member gesture before
     * allowing speech; the first dispatch the member makes (a search, an Action) satisfies that
     * on its own, same as this function needs no gesture tracking of its own.
     */
    function speechSynthesizer() {
        if (!window.speechSynthesis || typeof SpeechSynthesisUtterance === 'undefined') {
            return null;
        }
        return {
            speak: function (text, language) {
                if (text === '') {
                    return;
                }
                var lang = language !== '' ? language : 'en-US';
                var utterance = new SpeechSynthesisUtterance(text);
                utterance.lang = lang;
                window.speechSynthesis.cancel();
                window.speechSynthesis.speak(utterance);
            }
        };
    }
}());
