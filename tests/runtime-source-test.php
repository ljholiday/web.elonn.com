<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$template = read_file($root . '/templates/runtime.php');
$index = read_file($root . '/public/index.php');
$authClient = read_file($root . '/public/assets/js/runtime-kit/auth-client.js');
$config = read_file($root . '/config/config.php');
$envExample = read_file($root . '/.env.example');
$readme = read_file($root . '/README.md');
$scripts = '';
foreach (runtime_scripts($template) as $script) {
    $scripts .= "\n/* " . $script . " */\n" . read_file($root . '/public/assets/js/runtime-kit/' . $script);
}
$webRuntime = read_file($root . '/public/assets/js/runtime-kit/web-runtime.js');
$webRenderer = read_file($root . '/public/assets/js/runtime-kit/web-renderer.js');
$runtimeCss = read_file($root . '/public/assets/css/runtime.css');
$sceneModel = read_file($root . '/public/assets/js/runtime-kit/scene-model.js');
$oldWorkspaceTerms = [
    'Find' . 'ings Layer',
    'find' . 'ing-overlay',
    'find' . 'ings:find' . 'ings',
    // 'findings' as a bare quoted string is no longer legacy: it is the canonical
    // Dataset field (dev.elonn canonical/finding.md, dataset.md) the runtime kit reads.
];

$checks = [
    'Home and runtime-dataset both serve the canonical World Dataset runtime' => str_contains($index, "\$path !== '/' && \$path !== '/runtime-dataset'")
        && str_contains($template, 'data-world-runtime')
        && str_contains($template, 'canonical World Datasets'),
    'Web configuration exposes API for login and World for runtime data' => str_contains($config, "'api'")
        && str_contains($config, "'auth'")
        && str_contains($config, 'ELONN_API_BASE_URL')
        && str_contains($config, 'ELONN_COOKIE_DOMAIN')
        && str_contains($envExample, 'ELONN_API_BASE_URL')
        && str_contains($envExample, 'ELONN_COOKIE_DOMAIN')
        && str_contains($config, "'world'")
        && str_contains($config, 'ELONN_WORLD_BASE_URL')
        && !str_contains($config, 'ELONN_FIND_BASE_URL')
        && !str_contains($config, 'ELONN_SOCIAL_BASE_URL')
        && !str_contains($config, 'ELONN_TIME_BASE_URL')
        && !str_contains($envExample, 'ELONN_FIND_BASE_URL')
        && !str_contains($envExample, 'ELONN_SOCIAL_BASE_URL')
        && !str_contains($envExample, 'ELONN_TIME_BASE_URL'),
    // api.elonn owns the login / register screen; the runtime only renders it. There is no
    // login markup, no /login route, and no credential-handling code in Web -- when there is
    // no auth cookie the shell fetches api.elonn's auth-form Dataset and renders it with the
    // same generic renderer used for the member's world (decision.member_surface_consolidation).
    'The login screen is api-owned data the runtime only renders' => str_contains($index, 'web_runtime_auth_token')
        && !str_contains($index, "\$path === '/login'")
        && !str_contains($index, 'web_runtime_api_login')
        && !str_contains($index, 'templates/login.php')
        && !file_exists($root . '/templates/login.php')
        && str_contains($index, "\$authMode = \$token === null")
        && str_contains($template, "'auth-client.js'")
        && str_contains($template, 'data-api-base-url')
        && str_contains($template, 'data-auth-mode="login"')
        && str_contains($index, "\$path === '/logout'")
        && str_contains($index, "web_runtime_api_request(\$api, 'POST', '/identity/logout'")
        && str_contains($authClient, "'/identity/auth-form?mode='")
        && str_contains($authClient, "'X-Elonn-Runtime': 'web'")
        && str_contains($authClient, "'/identity/logout'")
        && str_contains($webRuntime, 'authMode')
        && str_contains($webRuntime, 'renderAuthForm')
        && str_contains($webRuntime, "=== 'identity.logout'")
        && !str_contains($index . $template . $authClient, 'elonn.local/account/login')
        && !str_contains($index . $template . $authClient, 'elonn.com/account/login'),
    'The workspace/Find panel is not emitted at all in authMode, not present and silently inert' => str_contains($template, '<?php if (!$authMode): ?><div data-workspace-panel-mount></div><?php endif; ?>')
        && str_contains($webRuntime, "if (authMode) {\n            return;\n        }"),
    'Web sends runtime calls directly to World with the access token cookie' => !str_contains($index, "\$path === '/world/call'")
        && !str_contains($index, 'web_runtime_world_call')
        && str_contains($template, 'data-world-base-url="<?= htmlspecialchars($world')
        && str_contains($scripts, "credentials: 'include'")
        && !str_contains($scripts, 'Authorization: Bearer'),
    'Runtime requests only the canonical World Call endpoint' => str_contains($scripts, "postJson('/world/call'")
        && str_contains($scripts, "id: 'call:runtime:web:'")
        && str_contains($scripts, "operation: String(state.operation || 'world.compose')")
        && str_contains($webRuntime, "loadDataset({operation: 'world.restore'})")
        && str_contains($scripts, "type: 'text'")
        && str_contains($scripts, "text: String(state.inputText || 'Open my world.')")
        && str_contains($scripts, 'content:')
        && str_contains($scripts, 'context:')
        && str_contains($index, "'id' => 'call:runtime:web:fallback'")
        && str_contains($index, "'operation' => 'world.restore'")
        && str_contains($index, "/world/call")
        && !str_contains($scripts . $index, '/world/session')
        && !str_contains($scripts . $index, 'elonn.world.session_request')
        && !str_contains($scripts, '/world/runtime')
        && !str_contains($scripts, '/world/translated')
        && !str_contains($scripts, 'provider_source_profile'),
    'Runtime exposes query composer input and voice control' => str_contains($webRenderer, "form.setAttribute('data-runtime-query-form'")
        && str_contains($webRenderer, "input.setAttribute('data-runtime-query-input'")
        && str_contains($webRenderer, "voice.setAttribute('data-runtime-voice'")
        && str_contains($webRenderer, "input.type = 'search'")
        && str_contains($scripts, "queryForm.addEventListener('submit'")
        && str_contains($scripts, 'submitQuery')
        && str_contains($scripts, 'speechRecognition')
        && str_contains($scripts, 'webkitSpeechRecognition'),
    'Runtime queries include browser origin for World when available' => str_contains($scripts, 'browserOrigin')
        && str_contains($scripts, 'navigator.geolocation.getCurrentPosition')
        && str_contains($scripts, 'call.content.origin')
        && str_contains($scripts, 'call.content.radius_meters')
        && str_contains($scripts, 'radiusMeters')
        && str_contains($scripts, 'Location is required for nearby requests.')
        && str_contains($scripts, 'loadDataset(request)')
        && !str_contains($scripts, 'needsBrowserOrigin')
        && !str_contains($scripts, 'near me|nearby|around me|close to me|in my area')
        && !str_contains($scripts, 'right now|today')
        && !str_contains($scripts, 'get|buy|find|go|visit|eat|drink|shop|available|open')
        && !str_contains($scripts, '/maps/call'),
    'Runtime capabilities advertise keyboard voice pointer and operation action dispatch' => str_contains($scripts, 'keyboard: true')
        && str_contains($scripts, 'voice: true')
        && str_contains($scripts, 'pointer: true')
        && str_contains($scripts, 'touch: false')
        && str_contains($scripts, 'action_dispatch: true'),
    'Contract-formatted Markdown arguments render as multiline editors without Docs-specific logic' =>
        str_contains($webRenderer, "format === 'markdown'")
        && str_contains($webRenderer, "document.createElement('textarea')")
        && str_contains($webRenderer, "input.rows = 18")
        && str_contains($runtimeCss, '.operation-form__field textarea')
        && str_contains($scripts, "submit_label: common.text(content.submit_label || action.submit_label, '')")
        && str_contains($scripts, "submitLabel: common.text(action.submit_label, '')")
        && str_contains($scripts, 'common.text(action.submitLabel, action.label)')
        && !str_contains($webRenderer, 'docs.elonn')
        && !str_contains($webRenderer, 'docs.document'),
    'Operation forms preserve Contract action payload values such as optimistic versions' =>
        str_contains($webRuntime, 'payload = Object.assign({}, base.payload)')
        && strpos($webRuntime, 'payload = Object.assign({}, base.payload)') < strpos($webRuntime, 'new FormData(form)'),
    'Runtime does not dispatch unsupported remote actions as World Calls' => str_contains($scripts, "postJson('/world/call'")
        && !str_contains($scripts, 'dispatchWorldAction')
        && !str_contains($scripts, 'ActionDispatcher')
        && !str_contains($scripts, 'Dispatching World action')
        && !str_contains($scripts, "inputText: String(action.label")
        && !str_contains($scripts, '/world/actions/')
        && !str_contains($scripts, 'messages.elonn')
        && !str_contains($scripts, 'social.elonn')
        && !str_contains($scripts, 'find.elonn')
        && !str_contains($scripts, 'time.elonn')
        && !str_contains($scripts, 'maps.elonn'),
    // Runtime adapters are retired (dev.elonn canonical/README.md dropped its "Service-owned
    // canonical extensions" category; canonical/object.md, Recognized content format:
    // drawing_surface). No Service-matched adapter file, registry, or mount step exists --
    // a drawing_surface Object and a drawing_operation argument render the same way for any
    // Service, never dispatched to code selected by Service name.
    'No runtime adapter registry or per-Service adapter files exist' =>
        !str_contains($template, 'adapter-registry.js')
        && !str_contains($template, 'adapters/paint-editor.js')
        && !file_exists($root . '/public/assets/js/runtime-kit/adapter-registry.js')
        && !file_exists($root . '/public/assets/js/runtime-kit/adapters/paint-editor.js')
        && !str_contains($scripts, 'AdapterRegistry')
        && !str_contains($scripts, 'adapterContext')
        && !str_contains($scripts, 'mountAll')
        && !str_contains($scripts, 'data-hosted-surface'),
    'Contract-typed drawing_operation arguments render as a live drawing surface without Service-specific logic' =>
        str_contains($webRenderer, "type === 'drawing_operation'")
        && str_contains($webRenderer, 'function drawingOperationInput')
        && str_contains($webRenderer, "canvas.getContext('2d')")
        && str_contains($webRuntime, 'data-json-field')
        && str_contains($sceneModel, "format: common.text(content.format, '')")
        && str_contains($webRenderer, "object.format === 'drawing_surface'")
        && str_contains($webRenderer, "panel.object.format === 'drawing_surface'")
        && !str_contains($webRenderer, "'paint'")
        && !str_contains($webRenderer, 'paint.document')
        && !str_contains($webRenderer, 'paint.draw')
        && !str_contains($webRenderer, 'paint.rename')
        && !str_contains($webRuntime, "'paint'")
        && !str_contains($webRuntime, 'paint.draw')
        && !str_contains($webRuntime, 'paint.rename')
        && !str_contains($sceneModel, "'paint'")
        && !str_contains($scripts, 'object.surface')
        && !str_contains($scripts, 'content.surface'),
    'A generically-detected not_found error closes the stale panel, not a Paint-specific error code' =>
        str_contains($webRuntime, "item.class === 'not_found'")
        && str_contains($webRuntime, 'removeObjectSurface(String(base.object_id))')
        && !str_contains($webRuntime, 'paint_document_not_found')
        && !str_contains($webRuntime, 'document_not_found'),
    'Shared runtime kit has the required ABI boundaries' => str_contains($scripts, 'WorldClient')
        && str_contains($scripts, 'DatasetParser')
        && str_contains($scripts, 'StateIndexer')
        && str_contains($scripts, 'SceneModel'),
    'Runtime validates the canonical Dataset fields directly' => str_contains($scripts, "datasetFields")
        && str_contains($scripts, "'context'")
        && str_contains($scripts, "'objects'")
        && str_contains($scripts, "'relationships'")
        && str_contains($scripts, "'collections'")
        && str_contains($scripts, "'resources'")
        && str_contains($scripts, "'placements'")
        && str_contains($scripts, "'errors'")
        && !str_contains($scripts, "contract.name !== 'elonn.world.dataset'")
        && !str_contains($scripts, "'layout'"),
    // An Action is contained within the one Object, Collection, or Resource it applies to
    // (dev.elonn canonical/action.md, Containment) -- there is no separate Dataset-level
    // actions field for a Runtime to validate or index.
    'Runtime never reads a Dataset-level actions field or matches an Action by target id' =>
        !str_contains($scripts, 'dataset.actions')
        && !str_contains($scripts, 'target_id')
        && !str_contains($scripts, 'targetId')
        && str_contains($scripts, 'parseActionList'),
    'Runtime reads the Dataset status from World, never derives severity itself' => str_contains($scripts, 'context.status')
        && str_contains($scripts, "severity === 'error' ? 'error'")
        && str_contains($scripts, "severity === 'notice' ? 'notice'")
        && !str_contains($scripts, 'datasetStatusState')
        && !str_contains($scripts, "error.class === 'dependency'")
        && !str_contains($scripts, "return 'World Dataset returned errors.'")
        && !str_contains($scripts, 'Some results could not be loaded.'),
    'Runtime does not author a status line from the raw provider error' =>
        !str_contains($webRuntime, 'errors[0].message')
        && !str_contains($webRuntime, "return String(errors[0]"),
    'Collections and resources are first-class scene inputs' => str_contains($scripts, 'state.indexes.collections[collectionId]')
        && str_contains($scripts, 'resourcesForObject')
        && str_contains($scripts, 'resourceIds'),
    'Runtime expands contained objects through the canonical contains Relationship' => str_contains($scripts, 'containedObjects')
        && str_contains($webRenderer, 'containedObjectNodes')
        && str_contains($webRenderer, 'object-decomposition')
        && str_contains($runtimeCss, '.object-decomposition'),
    'Runtime renders empty collection notices where results appear' => str_contains($scripts, 'emptyCollectionNotice')
        && str_contains($scripts, "collection.summary || 'No results.'"),
    'Runtime keeps notification areas at the bottom of the viewport' => str_contains($template, 'runtime-notifications')
        && str_contains($runtimeCss, '.runtime-notifications')
        && str_contains($runtimeCss, '.runtime-session')
        && str_contains($runtimeCss, 'grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);')
        && str_contains($runtimeCss, 'grid-template-columns: minmax(0, 1fr);')
        && str_contains($runtimeCss, 'overflow-wrap: anywhere;')
        && str_contains($runtimeCss, 'user-select: text;')
        && str_contains($runtimeCss, 'pointer-events: auto;')
        && str_contains($runtimeCss, '@media (max-width: 920px)')
        && str_contains($runtimeCss, 'justify-items: start;')
        && !str_contains($runtimeCss, "field-projection__status {\n    left: 22px;\n    top:")
        && !str_contains($runtimeCss, "runtime-session {\n    right: 20px;\n    top:"),
    'Workspace results panel is built through the same floatingPanel() function every carry panel uses' => str_contains($template, 'data-workspace-panel-mount')
        && !str_contains($template, 'workspace-layer')
        && !str_contains($template, 'data-runtime-query-form')
        && str_contains($webRenderer, 'function floatingPanel(config)')
        && str_contains($webRenderer, 'function updateFloatingPanelChrome(article, options)')
        && str_contains($webRenderer, 'function workspacePanelNode(options)')
        && str_contains($webRenderer, 'function queryFormNode(content)')
        && str_contains($webRenderer, "id: 'workspace-results'")
        && str_contains($webRenderer, 'closable: false')
        && str_contains($webRenderer, "return floatingPanel({\n                    id: panel.id,")
        && str_contains($webRenderer, 'function panelHeader(config)')
        && str_contains($webRenderer, 'function panelButton(config)')
        && str_contains($webRenderer, "config.closable === false ? null : panelButton(")
        && str_contains($webRenderer, 'carry-object-panel__title')
        && str_contains($webRenderer, 'carry-object-panel__actions')
        && str_contains($webRenderer, "dataset: 'workspaceResultsToggle'")
        && str_contains($webRenderer, "dataset: 'workspaceResultsClear'")
        && !str_contains($webRenderer, "node.closest('[data-workspace-results-panel]')")
        && str_contains($webRuntime, "function carryPanel(panelId)")
        && str_contains($webRuntime, "panelId === 'workspace-results'")
        && str_contains($webRuntime, 'function reconcileWorkspacePanel(saved)')
        && str_contains($webRuntime, 'function persistWorkspacePanel()')
        && str_contains($webRuntime, 'function loadWorkspacePanel()')
        && str_contains($webRuntime, "toggleCarryPanel('workspace-results')")
        && str_contains($webRuntime, 'function toggleWorkspaceResults()')
        && str_contains($webRuntime, 'workspaceResultsCleared')
        && !str_contains($webRuntime, 'workspaceResultsCollapsed')
        && str_contains($webRuntime, 'clearResults')
        && str_contains($webRuntime, 'workspaceResultsCleared = true;')
        && str_contains($webRuntime, "renderer.status('Results cleared.', 'neutral')")
        // The clear control clears the Results pane (dev.elonn canonical/layout.md): it fires
        // world.clear, which drops the Findings from saved state and touches nothing else. The
        // local flag hides the list first so there is no round-trip flicker.
        && str_contains(substr($webRuntime, strpos($webRuntime, 'function clearResults()'), 900), "operation: 'world.clear'")
        && !str_contains($webRuntime, 'function openObjectIds()')
        && str_contains($webRuntime, 'workspaceToggle')
        && !str_contains($webRuntime, 'replaceResults')
        // Clear lives in the panel header (with Hide), not the query composer.
        && str_contains($webRenderer, 'headerActions: [clearButton, toggleButton]')
        && !str_contains($webRenderer, 'actions.appendChild(clear);')
        && !str_contains(read_file($root . '/public/assets/js/runtime-kit/world-client.js'), 'replace_results')
        && !str_contains($webRuntime, 'runtimeState.replaceResults')
        && str_contains($webRenderer, "collection.objects.length > 0")
        && str_contains($webRenderer, 'options.emptyVisible === true')
        && !str_contains($webRuntime, 'function clearWorkspaceResults')
        && !str_contains(substr($webRuntime, strpos($webRuntime, 'function clearResults()'), 500), "loadDataset({operation: 'world.restore'})")
        && str_contains($runtimeCss, '.workspace-results-panel[data-collapsed="true"] .workspace-results-panel__content')
        && str_contains($runtimeCss, '.carry-object-panel__resize')
        && !str_contains($runtimeCss, '.workspace-layer {'),
    'Action availability is rendered from World, never synthesised from the action shape' =>
        // The authored "unavailable" copy and the shape synthesis are gone from scene-model.
        !str_contains($sceneModel = read_file($root . '/public/assets/js/runtime-kit/scene-model.js'), 'Action execution is not available yet.')
        && !str_contains($sceneModel, "enabled ? 'enabled' : 'unavailable'")
        && !str_contains($sceneModel, "requiredCapability: enabled ?")
        // scene-model passes World's {state, reason} straight through (Composer::withNormalisedAvailability).
        && str_contains($sceneModel, "state: common.text(source.state, 'enabled')")
        && str_contains($sceneModel, "reason: common.text(source.reason, '')")
        // A non-enabled action is shown disabled with World's reason, not dropped or re-enabled.
        && str_contains($webRenderer, 'function disabledActionNode(action)')
        && str_contains($webRenderer, "action.availability.state !== 'enabled'")
        && str_contains($webRenderer, "action.availability.state === 'enabled'")
        && !str_contains($template, 'data-runtime-actions')
        && !str_contains($scripts, 'world-action')
        && !str_contains($scripts, 'button.disabled = true')
        && !str_contains($scripts, "button.setAttribute('aria-disabled', 'true')"),
    'Runtime renders operation invocation actions only -- there is no href on an Action (dev.elonn canonical/action.md)' =>
        str_contains($scripts, 'actionLinks')
        && str_contains($scripts, "operationLine('Action'")
        && str_contains($scripts, 'dispatchOperationAction')
        && !str_contains($scripts, 'dispatchWorldAction')
        && !str_contains($webRenderer, "linkLine('Action'")
        && !str_contains($webRenderer, 'action.href')
        && !str_contains($scripts, 'action.href'),
    'An operation invocation Turn records the clicked action\'s own label as its input_text, not one generic literal duplicated for every action' =>
        str_contains($webRuntime, "opts.label = String(control.textContent || '').trim()")
        && str_contains($webRuntime, "dispatchOperationInvocation(base, {label: label})")
        && str_contains($webRuntime, "inputText: String(command && command.input_text || label || 'Action')")
        && !str_contains($webRuntime, "inputText: String(command && command.input_text || 'operation invocation')"),
    'Opening an Object through its own open action also carries that action\'s real label through, not just the button-click and form-submit paths' =>
        str_contains($webRuntime, "match = {invocation: invocation, label: String(action.label || '')}")
        && str_contains($webRuntime, 'opts.label = open.label')
        && str_contains($webRuntime, 'dispatchOperationInvocation(open.invocation, opts)'),
    'An opened panel\'s own heading falls back to summary, never a generic word, when an Object\'s title is legitimately blank (e.g. a Time calendar event/task)' =>
        str_contains($webRenderer, 'common.text(panel.title, common.text(panel.object.title, panel.object.summary))')
        && str_contains($webRenderer, "'Close ' + panelHeading"),
    'Grouped Dashboard actions lay out one row per group, in the Dataset order -- no runtime group vocabulary' =>
        !str_contains($webRenderer, "ACTION_GROUP_ORDER")
        && !str_contains($webRenderer, "['view', 'circle', 'create']")
        && str_contains($webRenderer, "common.text(action.group, '') !== ''")
        && str_contains($webRenderer, 'order.push(key)')
        && str_contains($webRenderer, "row.className = 'dashboard-action-row'")
        && str_contains($webRenderer, "row.dataset.actionGroup = key")
        && str_contains($runtimeCss, '.dashboard-action-row')
        && str_contains($runtimeCss, '.dashboard-action'),
    'Runtime shows source links on result entries' => str_contains($scripts, 'cardLinks')
        && str_contains($scripts, 'world-object-link')
        && str_contains($runtimeCss, '.world-object-link')
        && str_contains($scripts, "wrapper.appendChild(button)")
        && str_contains($webRenderer, "firstHref(object.resources, links, object.id)")
        && !str_contains($webRenderer, "label + ': '"),
    'Results-pane finding cards show source link and thumbnail, not just title and summary' =>
        str_contains($webRenderer, 'main.appendChild(link)')
        && str_contains($webRenderer, "resource.kind || '') !== 'image'"),
    // decision.thumbnail_is_a_media_node_not_a_canonical_field_20261024: a compact card's
    // preview comes from the first eligible image media node in content.body, never a
    // Service-specific content.thumbnail/content.thumbnail_url field or a blind scan of an
    // Object's Resources for one that merely looks like an image.
    "A compact card's preview image comes from content.body's media node, never content.thumbnail" =>
        str_contains($webRenderer, 'function firstEligibleImageMediaResource(object)')
        && str_contains($webRenderer, 'function firstImageMediaNode(nodes)')
        && str_contains($webRenderer, 'firstEligibleImageMediaResource(object)')
        && !str_contains($webRenderer, 'function thumbnailPreview(')
        && !str_contains($webRenderer, 'content.thumbnail ||')
        && !str_contains($webRenderer, "resource.kind || '') === 'image'"),
    "A drawing_surface Object's compact grid-card preview reuses its own preview_resource lookup, not content.body" =>
        str_contains($webRenderer, "object.format === 'drawing_surface' ? drawingSurfacePreviewImage(object) : imagePreview(object)")
        && str_contains($webRenderer, 'function drawingSurfacePreviewImage(object)')
        && str_contains($webRenderer, "drawingResource(object, 'drawing.preview')"),
    // Regression: sequenceEntryNode() used to read content.body via common.text(content.body,
    // ...), which coerces a canonical content-node array to the literal string
    // "[object Object]" -- it stringified the moment ANY producer populated content.body as
    // the canonical node array object.md requires, which broke Find's sequence-rendered web
    // results the instant they gained a content.body thumbnail media node (suppressed the
    // title, replaced the summary line with "[object Object]"). firstBodyText() must extract
    // real text from the node array (or passthrough a bare string) instead of stringifying it.
    'sequenceEntryNode never stringifies content.body directly; it reads real text through firstBodyText()' =>
        str_contains($webRenderer, 'function firstBodyText(body)')
        && str_contains($webRenderer, "var hasOwnBody = firstBodyText(content.body) !== '';")
        && str_contains($webRenderer, 'body.textContent = compactBodyText(object);')
        && !str_contains($webRenderer, "common.text(content.body, '')")
        && !str_contains($webRenderer, 'common.text(content.body, object.summary)'),
    // Architectural follow-up from the same regression: content.body's own node-walking logic
    // must not be reimplemented independently per "find the first X" need (that drift -- an
    // image walker that handled `list`, a text walker that silently didn't -- is exactly what
    // let the symptom go unnoticed), and a compact card's text/preview contract must be one
    // shared rule every compact-card renderer (grid, sequence, roster) uses, not three
    // independent partial reimplementations of the same canonical presentation contract
    // (collection.md: sequence/roster only assert order/membership, never a different
    // interpretation of a member Object's own content).
    "firstImageMediaNode and firstBodyText share one body-node traversal, not two independent ones" =>
        str_contains($webRenderer, 'function firstMatchingBodyNode(nodes, predicate)')
        && str_contains($webRenderer, 'return firstMatchingBodyNode(nodes, function (node) {')
        && str_contains($webRenderer, 'var node = firstMatchingBodyNode(Array.isArray(body) ? body : [], function (candidate) {'),
    'objectButton, sequenceEntryNode, rosterEntryNode, and containedObjectButton all use the one shared compactBodyText() contract' =>
        substr_count($webRenderer, 'compactBodyText(object)') >= 5,
    "rosterEntryNode shows the same preview image a grid/sequence card would, not a silently narrower roster-only contract" =>
        str_contains($webRenderer, "var preview = object.format === 'drawing_surface' ? drawingSurfacePreviewImage(object) : imagePreview(object);\n            entry.type = 'button';\n            entry.className = 'world-roster-entry';"),
    "containedObjectButton (a decomposed contained Object) also shows the same preview image a grid/sequence card would" =>
        str_contains($webRenderer, 'var preview = object.format === \'drawing_surface\' ? drawingSurfacePreviewImage(object) : imagePreview(object);')
        && substr_count($webRenderer, 'imagePreview(object)') >= 3,
    // A carry panel without a current carry Placement must not render at all (see the
    // dedicated SceneModel/carryPanelSeed invariant checks below) -- there is no second,
    // reduced rendering for an Object merely remembered locally, so carryFindingBody (the
    // body such a panel once used) no longer exists.
    'carryFindingBody no longer exists: a carry panel is always its Object fully opened' =>
        !str_contains($webRenderer, 'carryFindingBody')
        && !str_contains($webRenderer, 'panel.opened'),
    'Runtime never fabricates an Object from a URL string or navigates out of the app' =>
        // The whole URL-fabrication machinery is gone (runtime-edict record 268, #4).
        !str_contains($webRuntime, 'openRuntimeUrl')
        && !str_contains($webRuntime, 'objectIdForRuntimeUrl')
        && !str_contains($webRuntime, 'ensureRuntimeUrlObject')
        && !str_contains($webRuntime, 'objectOwnsRuntimeUrl')
        && !str_contains($webRuntime, 'resourceOwnsRuntimeUrl')
        && !str_contains($webRuntime, 'normalizeRuntimeUrl')
        && !str_contains($webRuntime, "type: 'website.link'")
        && !str_contains($scripts, 'data-runtime-url')
        && !str_contains($scripts, 'dataset.runtimeUrl')
        && !str_contains($runtimeCss, '.world-object-link--runtime')
        // A bare external URL renders as an inert reference; the runtime never opens it.
        && str_contains($webRenderer, 'function externalRef(href, text)')
        && str_contains($webRenderer, 'world-object-link--external')
        && str_contains($runtimeCss, '.world-object-link--external')
        && !str_contains($webRenderer, "target = '_blank'")
        // In-document links stay the reference implementation: a real <a> whose click
        // dispatches the Service-authored operation_invocation (find.open), never a URL parse.
        && str_contains($webRenderer, 'function documentAnchor(link, label)')
        && str_contains($webRenderer, 'anchor.dataset.operationInvocation = JSON.stringify(invocation)'),
    'Runtime does not treat carry panel content as an object selection button' => str_contains($webRuntime, "closest('button[data-object-id]')")
        && !str_contains($webRuntime, "closest('[data-object-id]')"),
    'Carry panels are runtime-local floating objects controlled by title text' => str_contains($template, 'data-runtime-carry-panels')
        && str_contains($scripts, 'carryStorageKey')
        && str_contains($scripts, 'uiStorageKey')
        && str_contains($scripts, 'localStorage')
        && str_contains($scripts, "root.addEventListener('pointerdown'")
        && str_contains($scripts, "window.addEventListener('pointermove'")
        && str_contains($scripts, "window.addEventListener('pointerup'")
        && str_contains($scripts, 'event.preventDefault()')
        && str_contains($template . $scripts . read_file($root . '/public/assets/css/runtime.css'), 'touch-action: none')
        && str_contains($scripts, 'data-carry-panel-resize')
        && str_contains($scripts, 'resizeBounds')
        && str_contains($scripts, 'panelState.width')
        && str_contains($scripts, 'panelState.height')
        && str_contains($scripts, 'resizeHandle')
        && str_contains($scripts, 'root.getBoundingClientRect()')
        && str_contains($scripts, 'lastCarryTitleTap')
        && str_contains($scripts, 'recordTitleTap')
        && str_contains($scripts, 'togglePanel')
        && str_contains($scripts, 'drag.moved')
        && str_contains($scripts, 'carryPanelTitle')
        && str_contains($scripts, 'carryPanelNodes')
        && str_contains($scripts, 'carry-object-panel__title')
        && str_contains($scripts, 'carry-object-panel__content')
        && str_contains($scripts, 'data-carry-panel-close')
        && str_contains($scripts, 'closeCarryPanel'),
    'Runtime restores browser-local UI state without caching World Datasets' => str_contains($webRuntime, 'restoreLocalUiState')
        && str_contains($webRuntime, 'persistLocalUiState')
        && str_contains($webRuntime, "loadDataset({operation: 'world.restore'})")
        && str_contains($webRuntime, "queryInput.addEventListener('input'")
        && !str_contains($webRuntime, 'restoreFallbackPayload')
        && !str_contains($webRuntime, 'isEmptyRestorePayload')
        && !str_contains($webRuntime, 'clearLocalRuntimeDataset')
        && !str_contains($webRuntime, 'dataset: datasetPayload || saved.dataset || null')
        && !str_contains($webRuntime, 'runtimeStorageKey'),
    'Runtime does not revive stale local carry panel Object snapshots' => str_contains($webRuntime, 'state.indexes.objects[String(panel.objectId || \'\')] || null')
        && str_contains($webRuntime, 'reconcileCarryPanels(carryPanelSeed())')
        && str_contains($webRuntime, 'object: carrySnapshot(object)')
        && str_contains($webRenderer, 'carryPanelNodes')
        && str_contains(read_file($root . '/tests/canonical-runtime-kit-test.php'), 'stale local carry panel snapshot')
        && !str_contains($webRuntime, '|| panel.object || null')
        && !str_contains(read_file($root . '/public/assets/js/runtime-kit/scene-model.js'), '|| panel.object || null'),
    // REGRESSION, found live: closing an opened Demo beat panel (world.close) removes only
    // the server's carry Placement, keeping the Object itself when it is also a Finding
    // (World's Composer::close()) -- a locally-remembered panel entry for that same Object,
    // whose placement is now gone, otherwise still passed carryPanelSeed()'s old
    // object-exists-only filter and rendered again, as a plain carried-Finding card, right
    // where the just-closed panel had been -- a second, confusing close required for the
    // same result.
    'carryPanelSeed takes which panels exist from state.openedObjects alone, never from local storage' =>
        str_contains($webRuntime, 'return openedList.map(function (opened, listIndex) {')
        && str_contains($webRuntime, 'var remembered = geometryByObject[objectId];')
        && !str_contains($webRuntime, 'return !!(state && state.indexes && state.indexes.objects[objectId]);')
        && !str_contains($webRuntime, 'byObject[objectId].opened = true;'),
    'Runtime projects canonical Placement without World layout' => str_contains($scripts, 'dataset.placements')
        && str_contains($scripts, "['carry', 'space']")
        && !str_contains($scripts, "'workspace'")
        && !str_contains($scripts, "type: 'window'")
        && str_contains($scripts, 'objectIds')
        && !str_contains($template, 'data-layer-zone="carry:main_content"')
        && !str_contains($template, 'data-layer-zone="carry:bottom_dock"')
        && str_contains($webRenderer, 'scene.findings')
        && str_contains($scripts, 'state: objectState(object.state)')
        && str_contains($template, 'data-layer-zone="space:space"'),
    'Runtime carries continuity through local Dataset state' => str_contains($scripts, 'runtimeSessionId')
        && str_contains($scripts, 'dataset_id')
        && str_contains($scripts, 'selected_collection_id')
        && str_contains($scripts, 'selectedObjectId')
        && str_contains($scripts, 'focus.object_id'),
    'Runtime hosts service-provided drawing surfaces generically' => str_contains($scripts, "object.format === 'drawing_surface'")
        && str_contains($scripts, 'hostedSurface(object)')
        && str_contains($scripts, 'drawingResource(object')
        && str_contains($scripts, 'content.width')
        && str_contains(read_file($root . '/public/assets/css/runtime.css'), 'hosted-object-surface__preview')
        && !str_contains($scripts, "object.type === 'paint.document'")
        && !str_contains($scripts, 'surfaceService')
        && !str_contains($scripts, 'surface.resources'),
    'Runtime renders Resource image previews generically' => str_contains($webRenderer, 'imagePreview(object)')
        && str_contains($webRenderer, 'data:image/')
        && str_contains($webRenderer, 'object-preview')
        && str_contains(read_file($root . '/public/assets/css/runtime.css'), '.object-preview')
        && !str_contains($webRenderer, 'paint.preview'),
    'Runtime projects Carry Workspace and Space as environment anchors' => str_contains($template, 'data-space-projection')
        && str_contains($webRenderer, 'query-composer')
        && str_contains($template, 'data-runtime-carry-panels')
        && str_contains($template, 'data-workspace-panel-mount')
        && str_contains($scripts, 'spaceMarker')
        && str_contains($scripts, 'carryPanelNodes')
        && !str_contains($scripts, 'focusNode')
        && !str_contains($scripts, 'resourceNodes')
        && !str_contains($scripts, 'relatedNodes'),
    'Runtime avoids page-section rendering of environment layers' => !str_contains($template, '<h2 id="find' . 'ings-heading"')
        && !str_contains($template, '<h2 id="field-heading"')
        && !str_contains($template, 'world-layers')
        && !str_contains($template, 'carry-center'),
    'Runtime keeps provider and contract diagnostics out of the main experience' => !str_contains($template, 'data-runtime-contract')
        && !str_contains($template, 'data-runtime-system')
        && !str_contains($scripts, 'Provider dependencies'),
    'Runtime has a server-rendered no-JS World Dataset fallback' => str_contains($index, 'web_runtime_fallback_dataset')
        && str_contains($index, "'scope' => 'server_fallback'")
        && str_contains($index, "array_key_exists('errors', \$payload)")
        && str_contains($template, 'web_runtime_fallback_collections')
        && str_contains($template, '<noscript>'),
    // decision.world_dataset_per_runtime_environment_approved_20261207: every World Call needs
    // a runtime.hostname, including this server-rendered fallback, which runs before any
    // browser JS and so before the real per-browser persisted hostname (world-client.js's
    // runtimeHostname()) can be read -- it declares its own small, honestly-named, distinct
    // environment instead of guessing at the real one.
    'The server-rendered fallback and the real browser client both declare a runtime.hostname' => str_contains($index, "'hostname' => 'server-fallback'")
        && str_contains($scripts, 'function runtimeHostname()')
        && str_contains($scripts, 'HOSTNAME_STORAGE_KEY')
        && str_contains($scripts, 'hostname: hostname'),
    // The noscript fallback once guessed a Collection's title/summary from content-nested
    // name/description, and aliased an Object's blank title from name -- both read the wrong
    // field (dev.elonn canonical/object.md, Canonical text fields: no field substitutes for
    // another). Fixed to read each structure's own real top-level title/summary directly, the
    // same as the JS path (dataset-parser.js) already does.
    'web_runtime_fallback_collections reads the real top-level title/summary directly, never a Collection\'s content-nested name/description nor an Object\'s name aliased over title' =>
        str_contains($template, "\$title = (string) (\$object['title'] ?? '');")
        && str_contains($template, "\$title = (string) (\$collection['title'] ?? '');")
        && str_contains($template, "'summary' => (string) (\$collection['summary'] ?? ''),")
        && !str_contains($template, "\$object['name'] ?? \$object['title']")
        && !str_contains($template, "\$content['name'] ?? 'Collection'")
        && !str_contains($template, "\$content['description'] ?? ''"),
    'Query panel title, placeholder, and clear label come from World content, not literals' => str_contains($webRenderer, "common.text(find.title, 'Find')")
        && str_contains($webRenderer, "common.text(find.placeholder, 'Ask or search')")
        && str_contains($webRenderer, "common.text(find.clear_label, 'Clear')")
        && str_contains($webRenderer, 'function updateWorkspaceContent(content)')
        && str_contains($scene = read_file($root . '/public/assets/js/runtime-kit/scene-model.js'), 'function worldContent(state)')
        && str_contains($scene, 'context.content')
        && !str_contains($webRenderer, "title: 'Workspace'")
        && !str_contains($webRenderer, "input.placeholder = 'Ask or search'")
        && !str_contains($webRenderer, "label: 'Clear',"),
    // An opened Object's Action buttons (e.g. Maps' 'Save to field') must never count as
    // 'real content' when deciding whether to fall back to the Object's own summary text --
    // that regression (an actionable Object with nothing else to show rendering as a bare
    // button, its summary silently dropped) is exactly what this pins against. Summary
    // precedes Actions in the returned body.
    'Opened Object body shows its summary even when it has an Action but no other content' => str_contains($webRenderer, 'var bodyNodes = mediaNodes.concat(contentNodes);')
        && str_contains($webRenderer, 'return bodyNodes.concat(actionNodes);')
        && !str_contains($webRenderer, 'var bodyNodes = mediaNodes.concat(contentNodes, actionNodes);'),
    // World dataset refactor step 4 (Mind pilot): any Object's own canonical content.body
    // renders generically through the same content-node vocabulary documentNode() uses for
    // an interpreted document's region, before the runtime ever falls back to its bare
    // summary text. Pins both that the helper exists and that it is actually consulted in
    // the fallback path, not merely defined and unused.
    'Opened Object body renders its own canonical content.body generically before falling back to summary' => str_contains($webRenderer, 'function canonicalBodyNodes(object, panelId)')
        && str_contains($webRenderer, 'var ownBody = canonicalBodyNodes(bodyObject, panel.id);')
        && str_contains($webRenderer, 'bodyNodes = bodyNodes.concat(ownBody);'),
    // decision.summary_is_descriptive_not_a_content_excerpt_20261024: summary and body are
    // independent canonical fields (object.md, Content body) and always both render when both
    // are present -- a Runtime never suppresses either based solely on the presence of the
    // other, even when body carries its own real text. (An earlier version of this code
    // suppressed summary whenever body had real text, worked around a since-fixed producer
    // bug in mind.elonn.local; that suppression was removed as a general rule, not kept as
    // permanent Runtime logic.)
    "An opened Object's summary always renders alongside its own content.body, never suppressed by body's mere presence or its own real text" =>
        !str_contains($webRenderer, 'ownBodyHasText')
        && str_contains($webRenderer, 'var ownBody = canonicalBodyNodes(bodyObject, panel.id);')
        && str_contains($webRenderer, "if (summaryText !== '') {\n                    var summaryNode = document.createElement('p');"),
    // World dataset refactor step 9 (Runtime completion): contentTreeNodes() covers the
    // full canonical content-node vocabulary (object.md, Content body) -- group and list
    // were the two kinds missing, leaving a group silently dropped and a list's items
    // flattened to nothing. A list item recurses the same vocabulary for its own content,
    // so a nested list stays nested rather than collapsing into its parent item.
    'contentTreeNodes renders group and list content nodes, not just heading/paragraph/section/media' => str_contains($webRenderer, "kind === 'group'")
        && str_contains($webRenderer, "kind === 'list'")
        && str_contains($webRenderer, 'function documentList(node, object, panelId)')
        && str_contains($webRenderer, "document.createElement(node.ordered ? 'ol' : 'ul')")
        && str_contains($webRenderer, 'contentTreeNodes(Array.isArray(item && item.content) ? item.content : [], object, panelId)'),
    // Any Object's own content.narration gets spoken through the browser's native Web Speech
    // API, the same generic Runtime primitive androidxr.elonn.app's Narrator.kt speaks through
    // the platform TextToSpeech -- not a Demo-specific feature. Pins that the hook actually runs
    // on every fresh Dataset (replaceDataset(), not merely defined and unused), that it resolves
    // a container's current subject the same way openedObjectBody() does rather than the
    // container's own unchanging content, and that this Runtime does no text manipulation of its
    // own (world.elonn's Composer::withSpokenNarration() already finishes the text for speech --
    // speech_text preferred, text only as a fallback for narration predating that field).
    'Any Object with its own content.narration is spoken aloud once, via the current subject, through the Web Speech API' => str_contains($webRuntime, 'function speechSynthesizer()')
        && str_contains($webRuntime, 'window.speechSynthesis.speak(utterance)')
        && str_contains($webRuntime, 'speakNarrationFor(state)')
        && str_contains($webRuntime, "var subject = String(opened.subject || '');")
        && str_contains($webRuntime, 'id === lastNarratedObjectId')
        && str_contains($webRuntime, 'narration.speech_text || narration.text')
        && !str_contains($webRuntime, 'Eh-lohn')
        && !str_contains($webRuntime, 'Ee-lohn'),
    // A content.body node's own behavior.speech (dev.elonn canonical/object.md, Behavior) --
    // distinct from content.narration above: a node-level request any Service may make, not
    // one Object-level narration. Pins that it reuses the same narrator/speechSynthesis
    // wrapper rather than a second one, resolves the same current-subject object narration
    // already does, and fires on transition (keyed by object id + node text) rather than on
    // every redelivery of an unchanged resolved Dataset.
    "A content.body node's own behavior.speech is spoken once per (Object, text), on transition, through the same Web Speech API wrapper content.narration uses" =>
        str_contains($webRuntime, 'function speakContentBehaviorsFor(nextState)')
        && str_contains($webRuntime, 'speakContentBehaviorsFor(state)')
        && str_contains($webRuntime, 'function speakBehaviorNodesIn(nodes, objectId)')
        && str_contains($webRuntime, "behavior.speech === true")
        && str_contains($webRuntime, "var key = objectId + '#speech#' + text;")
        && str_contains($webRuntime, 'if (!spokenBehaviorKeys[key]) {'),
    // A media content node's own behavior.autoplay/loop (dev.elonn canonical/object.md,
    // Behavior). Pins that autoplay is tracked per referenced Resource/Object id so a fresh
    // render of the same still-true request never restarts playback, and that loop is simply
    // reapplied every render with no such tracking (idempotent, no retrigger risk).
    'A media node\'s own behavior.autoplay fires once per referenced media context on transition; behavior.loop is reapplied every render with no tracking needed' =>
        str_contains($webRenderer, 'function applyMediaBehavior(element, node, contextSource)')
        && str_contains($webRenderer, 'element.loop = behavior.loop === true;')
        && str_contains($webRenderer, 'if (key === \'\' || autoplayedMediaKeys[key]) {')
        && str_contains($webRenderer, 'autoplayedMediaKeys[key] = true;')
        && str_contains($webRenderer, 'applyMediaBehavior(element, node, resource.protectedDelivery ? source :'),
    'Legacy runtime vocabulary is quarantined outside the new app' => !contains_any($template . $scripts . $readme, [
        'surface_runtime',
        'field_runtime',
        'service_binding',
        'runtime_panel',
        'loadMessages',
        'loadSocial',
        'loadTime',
        ...$oldWorkspaceTerms,
    ]),
];

$failed = 0;
foreach ($checks as $label => $passed) {
    echo ($passed ? 'PASS' : 'FAIL') . ': ' . $label . PHP_EOL;
    $failed += $passed ? 0 : 1;
}

exit($failed === 0 ? 0 : 1);

function read_file(string $path): string
{
    $contents = file_get_contents($path);
    return is_string($contents) ? $contents : '';
}

/**
 * @return array<int, string>
 */
function runtime_scripts(string $template): array
{
    if (preg_match('/\\$scripts\\s*=\\s*\\[(.*?)\\];/s', $template, $matches) !== 1) {
        return [];
    }

    preg_match_all("/'([^']+\\.js)'/", $matches[1], $scriptMatches);
    return $scriptMatches[1] ?? [];
}

/**
 * @param array<int, string> $needles
 */
function contains_any(string $haystack, array $needles): bool
{
    foreach ($needles as $needle) {
        if (str_contains($haystack, $needle)) {
            return true;
        }
    }

    return false;
}
