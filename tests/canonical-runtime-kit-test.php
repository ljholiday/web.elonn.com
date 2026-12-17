<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$script = <<<'JS'
const fs = require('fs');
const vm = require('vm');

const root = process.argv[2];
const context = {
  window: {},
  navigator: {language: 'en-US'},
  Intl: {
    DateTimeFormat: function () {
      return {
        resolvedOptions: function () {
          return {timeZone: 'America/Los_Angeles'};
        }
      };
    }
  }
};
context.window.ElonnWorldRuntime = {};
// Minimal in-memory localStorage -- lets this test actually exercise world-client.js's
// runtimeHostname() persistence (generated once, reused on every later Call), not just its
// no-localStorage fallback path.
context.window.localStorage = (function () {
  var store = {};
  return {
    getItem: function (key) { return Object.prototype.hasOwnProperty.call(store, key) ? store[key] : null; },
    setItem: function (key, value) { store[key] = String(value); },
    removeItem: function (key) { delete store[key]; }
  };
})();
vm.createContext(context);

['common.js', 'world-client.js', 'dataset-parser.js', 'state-indexer.js', 'scene-model.js'].forEach((file) => {
  vm.runInContext(fs.readFileSync(`${root}/public/assets/js/runtime-kit/${file}`, 'utf8'), context, {filename: file});
});

const runtime = context.window.ElonnWorldRuntime;
const dataset = {
  id: 'dataset:world:test',
  type: 'world',
  scope: 'full',
  mode: 'snapshot',
  created: '2026-07-17T20:00:01Z',
  objects: [{id: 'object:one', type: 'note', content: {name: 'One'}, actions: [{id: 'action:one:open', type: 'open', availability: {state: 'unavailable', reason: 'Reply once you have joined.'}, content: {label: 'Open'}}]}],
  relationships: [],
  collections: [{id: 'collection:one', type: 'collection', content: {items: ['object:one']}}],
  resources: [],
  placements: [{id: 'placement:one:carry', type: 'carry', content: {object: 'object:one'}}],
  errors: [],
  // World names the focused Object; the runtime never picks one (dev.elonn canonical/dataset.md).
  context: {focus: {object_id: 'object:one'}}
};

const paintDataset = Object.assign({}, dataset, {
  id: 'dataset:world:paint',
  objects: [{
    id: 'paint.document:test',
    type: 'paint.document',
    title: 'Sketch',
    summary: 'Paint document',
    content: {
      name: 'Sketch',
      description: 'Paint document',
      width: 1024,
      height: 768,
      source_resource: 'resource:11111111111111111111111111111111',
      preview_resource: 'resource:22222222222222222222222222222222',
      storage_state: 'ready',
      format: 'drawing_surface'
    },
    resources: [
      'resource:11111111111111111111111111111111',
      'resource:22222222222222222222222222222222'
    ]
  }],
  collections: [{id: 'collection:paint', type: 'collection', content: {items: ['paint.document:test']}}],
  context: {focus: {object_id: 'paint.document:test'}},
  resources: [{
    id: 'resource:11111111111111111111111111111111',
    type: 'application/vnd.elonn.drawing+json',
    content: {
      kind: 'drawing.marks',
      label: 'Drawing marks',
      source: {
        type: 'drawing.marks',
        width: 1024,
        height: 768,
        operations: [{
          type: 'stroke',
          tool: 'pencil',
          style: {color: '#000000', width: 4},
          geometry: {points: [{x: 1, y: 2}, {x: 3, y: 4}]}
        }]
      }
    }
  }, {
    id: 'resource:22222222222222222222222222222222',
    type: 'image/png',
    content: {
      kind: 'drawing.preview',
      label: 'Drawing preview',
      data_url: 'data:image/png;base64,iVBORw0KGgo='
    }
  }],
  placements: [{id: 'placement:paint:carry', type: 'carry', content: {object: 'paint.document:test'}}]
});

const parsed = runtime.DatasetParser.parse(dataset);
if (parsed.errors.length !== 0) throw new Error('errors array was not preserved');
if (parsed.collections[0].items[0] !== 'object:one') throw new Error('canonical collection item ids were not preserved');
if (parsed.objects[0].actions[0].id !== 'action:one:open') throw new Error('an Object\'s own contained action was not parsed');

const state = runtime.StateIndexer.build(parsed);
if (state.layers[0].zones[0].objectIds[0] !== 'object:one') throw new Error('carry placement was not projected');
const scene = runtime.SceneModel.fromState(state);
// World owns availability (Composer::withNormalisedAvailability); the runtime renders {state, reason} verbatim.
if (scene.actions[0].availability.state !== 'unavailable') throw new Error('runtime must pass through the World-set availability state, not synthesise one');
if (scene.actions[0].availability.reason !== 'Reply once you have joined.') throw new Error('runtime must pass through the World-set availability reason verbatim');

const operationDataset = Object.assign({}, dataset, {
  id: 'dataset:world:operation-action',
  objects: [{
    id: 'paint.workspace',
    type: 'paint.workspace',
    content: {name: 'Paint', description: 'Create a new Paint drawing document.'},
    actions: [{
      id: 'action:paint.workspace:create',
      type: 'operation',
      content: {
        label: 'Create drawing',
        operation_invocation: {
          service: 'paint',
          operation: 'paint.create',
          object_id: 'paint.workspace',
          payload: {}
        }
      }
    }]
  }],
  collections: [{id: 'collection:paint.workspace', type: 'collection', content: {items: ['paint.workspace']}}],
  placements: [],
  context: {focus: {object_id: 'paint.workspace'}}
});
const operationState = runtime.StateIndexer.build(runtime.DatasetParser.parse(operationDataset));
const operationScene = runtime.SceneModel.fromState(operationState);
if (operationScene.actions[0].availability.state !== 'enabled') throw new Error('operation action was not enabled');
if (operationScene.actions[0].operationInvocation.operation !== 'paint.create') throw new Error('operation invocation was not projected');

const paintState = runtime.StateIndexer.build(runtime.DatasetParser.parse(paintDataset));
const paintScene = runtime.SceneModel.fromState(paintState);
if (paintScene.focus.format !== 'drawing_surface') throw new Error('drawing_surface content format was not projected');
if (paintScene.focus.content.width !== 1024 || paintScene.focus.content.height !== 768) throw new Error('drawing_surface dimensions were not preserved');
if (paintScene.focus.resources.length !== 2) throw new Error('drawing_surface Resources were not projected');
if (paintScene.focus.resources[0].content.source.operations.length !== 1) throw new Error('drawing.marks Resource content was not projected');
if (paintScene.focus.resources[1].content.data_url.indexOf('data:image/png;base64,') !== 0) throw new Error('drawing.preview Resource data URL was not projected');
paintState.carryPanels = [{id: 'carry-panel:paint.document:test', objectId: 'paint.document:test', x: 10, y: 10, width: 360, height: 240, z: 24, collapsed: false}];
const paintCarryScene = runtime.SceneModel.fromState(paintState);
if (paintCarryScene.carryPanels[0].object.format !== 'drawing_surface') throw new Error('drawing_surface format was not available in carry panel');

// dev.elonn canonical/resource.md: a Resource's URI lives at content.source (not content.href/
// url) -- every Resource find.elonn produces (embed/image/source_document) uses this field.
// The Runtime must read it generically so an embed Resource (decision.oembed_provider_table_
// execution_boundary_20260912's Elonn-constructed URL) reaches an iframe without any
// provider-specific code -- and so it never collides with a Resource like Paint's above, whose
// own content.source is a nested object, not a URI.
const embedDataset = Object.assign({}, dataset, {
  id: 'dataset:world:embed',
  objects: [{id: 'video:youtube:abc123', type: 'video', content: {title: 'A Video', resource: 'resource:embed:1', provider: 'YouTube', provider_id: 'abc123'}, resources: ['resource:embed:1']}],
  collections: [{id: 'collection:embed', type: 'collection', content: {items: ['video:youtube:abc123']}}],
  resources: [{id: 'resource:embed:1', type: 'resource', content: {kind: 'embed', media_type: 'text/html', source: 'https://www.youtube-nocookie.com/embed/abc123'}}],
  context: {focus: {object_id: 'video:youtube:abc123'}}
});
const embedScene = runtime.SceneModel.fromState(runtime.StateIndexer.build(runtime.DatasetParser.parse(embedDataset)));
if (embedScene.focus.resources.length !== 1) throw new Error('embed Resource was not projected onto its Object');
if (embedScene.focus.resources[0].kind !== 'embed') throw new Error('embed Resource kind was not preserved');
if (embedScene.focus.resources[0].source !== 'https://www.youtube-nocookie.com/embed/abc123') throw new Error('Resource content.source was not projected onto the view -- the generic embed/image source mapping regressed');

state.carryPanels = [{id: 'carry-panel:object:one', objectId: 'object:one', x: 42, y: 84, width: 280, height: 160, z: 23, collapsed: true}];
const carryScene = runtime.SceneModel.fromState(state);
if (carryScene.carryPanels[0].object.id !== 'object:one') throw new Error('carry panel object was not projected');
if (carryScene.carryPanels[0].collapsed !== true) throw new Error('carry panel collapsed state was not projected');
if (carryScene.carryPanels[0].x !== 42 || carryScene.carryPanels[0].y !== 84) throw new Error('carry panel position was not projected');
if (carryScene.carryPanels[0].width !== 280 || carryScene.carryPanels[0].height !== 160) throw new Error('carry panel size was not projected');
state.carryPanels = [{
  id: 'carry-panel:paint.document:stale',
  objectId: 'paint.document:stale',
  object: {id: 'paint.document:stale', type: 'paint.document', title: 'Stale Paint'}
}];
const staleCarryScene = runtime.SceneModel.fromState(state);
if (staleCarryScene.carryPanels.length !== 0) throw new Error('stale local carry panel snapshot was rendered without a Dataset Object');

// A space Placement's own geographic anchor (dev.elonn canonical/placement.md, Space
// position) survives parse -> index -> scene intact, as real WGS84 coordinates -- never
// replaced with a Runtime-invented position. REGRESSION, found live: this Runtime had been
// positioning every Space marker from a hardcoded array keyed only by list index, discarding
// World's own validated geometry entirely.
const spaceDataset = Object.assign({}, dataset, {
  id: 'dataset:world:space',
  objects: [{id: 'object:placed', type: 'place', content: {name: 'A real place'}}],
  collections: [],
  placements: [{
    id: 'placement:placed:space',
    type: 'space',
    content: {object: 'object:placed', position: {type: 'geographic', latitude: 40.0, longitude: -74.0}}
  }],
  context: {focus: {object_id: ''}}
});
const spaceState = runtime.StateIndexer.build(runtime.DatasetParser.parse(spaceDataset));
const spaceZone = spaceState.layers.find((layer) => layer.id === 'space').zones[0];
if (spaceZone.objectIds[0] !== 'object:placed') throw new Error('the space-placed Object was not indexed onto the space zone');
if (spaceZone.positions['object:placed'].latitude !== 40.0 || spaceZone.positions['object:placed'].longitude !== -74.0) throw new Error('the space Placement\'s own position was not carried onto its zone');
const spaceScene = runtime.SceneModel.fromState(spaceState);
const spaceSceneObject = spaceScene.layers.find((layer) => layer.id === 'space').zones[0].objects[0];
if (!spaceSceneObject || !spaceSceneObject.position) throw new Error('the space Placement\'s position was not projected onto the scene');
if (spaceSceneObject.position.latitude !== 40.0 || spaceSceneObject.position.longitude !== -74.0) throw new Error('the scene carried the wrong position for the space-placed Object');
const carrySceneLayer = spaceScene.layers.find((layer) => layer.id === 'carry');
if (carrySceneLayer.zones[0].objects.some((object) => 'position' in object)) throw new Error('carry objects must never carry a position -- only space Placements have one');

// Unplaced content is Findings, presented in the Results pane -- not on a layer (dev.elonn
// canonical/layout.md). It belongs to no opened Object.
const findingsDataset = Object.assign({}, dataset, {
  id: 'dataset:world:findings',
  collections: [{id: 'collection:findings', type: 'collection', content: {items: ['object:one']}}],
  placements: [],
  findings: [{id: 'finding:collection:findings', content: {collection: 'collection:findings'}}],
  // A bare search focuses nothing (World sends context.focus.object_id "").
  context: {focus: {object_id: ''}}
});
const findingsState = runtime.StateIndexer.build(runtime.DatasetParser.parse(findingsDataset));
if (findingsState.layers.map((layer) => layer.id).join(',') !== 'carry,space') throw new Error('layers are exactly carry and space');
if (findingsState.findings[0].kind !== 'collection' || findingsState.findings[0].id !== 'collection:findings') throw new Error('unplaced collection was not projected as a Finding');
if (findingsState.layers[0].zones[0].objectIds.length !== 0) throw new Error('an unplaced collection leaked onto the carry layer');
if (findingsState.selectedObjectId !== '') throw new Error('a Findings-only Dataset focuses nothing until the member focuses a Finding');
const findingsScene = runtime.SceneModel.fromState(findingsState);
if (findingsScene.findings[0].kind !== 'collection' || findingsScene.findings[0].collection.id !== 'collection:findings') throw new Error('Findings were not projected into the scene');
if (findingsScene.focus.kind !== 'empty') throw new Error('nothing is focused in a Findings-only scene');

// Findings render in exactly the order World wrote dataset.findings -- collections and
// objects interleaved, never bucketed by kind (a runtime regrouping them would silently
// bury a fresh result under older ones of a different kind; see decision recorded against
// state-indexer.js findings() and web-renderer.js renderWorkspace()).
const mixedFindingsDataset = Object.assign({}, dataset, {
  id: 'dataset:world:findings-mixed',
  objects: dataset.objects.concat([{id: 'object:mixed-finding', type: 'note', title: 'Mixed', content: {}, actions: [], resources: [], relationships: []}]),
  collections: [{id: 'collection:findings', type: 'collection', content: {items: ['object:one']}}],
  placements: [],
  findings: [
    {id: 'finding:object:mixed-finding', content: {object: 'object:mixed-finding'}},
    {id: 'finding:collection:findings', content: {collection: 'collection:findings'}}
  ],
  context: {focus: {object_id: ''}}
});
const mixedFindingsScene = runtime.SceneModel.fromState(runtime.StateIndexer.build(runtime.DatasetParser.parse(mixedFindingsDataset)));
if (mixedFindingsScene.findings.length !== 2) throw new Error('both interleaved Findings should be present');
if (mixedFindingsScene.findings[0].kind !== 'object' || mixedFindingsScene.findings[0].object.id !== 'object:mixed-finding') throw new Error('the newer object-type Finding must render first, not be bucketed after collections');
if (mixedFindingsScene.findings[1].kind !== 'collection' || mixedFindingsScene.findings[1].collection.id !== 'collection:findings') throw new Error('the older collection-type Finding must render second, in Dataset order');

// An Object with a carry Placement is opened on Carry: it gets its own `state` and
// world.back/close act on its id.
const openedDataset = Object.assign({}, dataset, {
  id: 'dataset:world:opened',
  objects: [{id: 'object:one', type: 'note', content: {name: 'One'}, state: {depth: 1, history: [{}], members: ['collection:one']}}],
  placements: [{id: 'placement:one:carry', type: 'carry', content: {object: 'object:one'}}],
  context: {
    focus: {object_id: 'object:one'}
  }
});
const openedState = runtime.StateIndexer.build(runtime.DatasetParser.parse(openedDataset));
if (openedState.openedObjects.length !== 1 || openedState.openedObjects[0].id !== 'object:one') throw new Error('carry-placed Object was not registered as opened');
if (openedState.openedObjects[0].depth !== 1) throw new Error('per-Object navigation depth was not projected');
openedState.carryPanels = [{id: 'carry-panel:object:one', objectId: 'object:one', x: 10, y: 10, width: 320, height: 200, z: 21, collapsed: false}];
const openedScene = runtime.SceneModel.fromState(openedState);
if (openedScene.carryPanels.length !== 1) throw new Error('a carry-placed Object with a panel entry was not rendered');
if (openedScene.carryPanels[0].depth !== 1) throw new Error('the opened Object panel did not carry its navigation depth');
if ((openedScene.carryPanels[0].collections[0] || {}).id !== 'collection:one') throw new Error('the opened Object panel did not carry its member Collection');

// The World Dataset alone determines which Objects are placed on Carry; local presentation
// state (the same panel entry, remembered) must never create, restore, or imply a Placement.
// REGRESSION, found live: an Object World closed (its carry Placement removed) but kept as a
// Finding still had a panel rendered for it from a locally-remembered entry, needing a second
// close for the same Object.
const closedDataset = Object.assign({}, openedDataset, {
  id: 'dataset:world:closed-but-kept-finding',
  placements: [],
  findings: [{id: 'finding:object:one', content: {object: 'object:one'}}]
});
const closedState = runtime.StateIndexer.build(runtime.DatasetParser.parse(closedDataset));
closedState.carryPanels = [{id: 'carry-panel:object:one', objectId: 'object:one', x: 10, y: 10, width: 320, height: 200, z: 21, collapsed: false}];
const closedScene = runtime.SceneModel.fromState(closedState);
if (closedScene.carryPanels.length !== 0) throw new Error('a panel was rendered for an Object with no current carry Placement');
if (closedScene.findings.length !== 1 || closedScene.findings[0].object.id !== 'object:one') throw new Error('the closed Object should still appear as a Finding');

let rejected = false;
try {
  runtime.DatasetParser.parse({dataset: {name: 'elonn.world.dataset', version: 1}});
} catch (error) {
  rejected = true;
}
if (!rejected) throw new Error('old wrapper payload was accepted');

const worldClientRoot = {dataset: {worldBaseUrl: 'https://world.elonn.local', runtimeName: 'web'}};
const worldClient = runtime.WorldClient(worldClientRoot);
const worldCall = worldClient.worldCall({
  inputText: 'coffee near me',
  origin: {latitude: 47.6062, longitude: -122.3321},
  radiusMeters: 1000
});
if (worldCall.content.origin.latitude !== 47.6062 || worldCall.content.origin.longitude !== -122.3321) {
  throw new Error('browser origin was not included in the canonical World Call');
}
if (worldCall.content.radius_meters !== 1000) throw new Error('nearby radius was not included in the canonical World Call');
if (worldCall.context.runtime.id !== 'web') throw new Error('runtime identity was not preserved in the World Call');
if (worldCall.context.runtime.capabilities.action_dispatch !== true) throw new Error('operation action dispatch capability was not advertised');
if (typeof worldCall.context.runtime.hostname !== 'string' || worldCall.context.runtime.hostname === '') {
  throw new Error('runtime hostname was missing from the World Call');
}
// A second Call from the SAME WorldClient instance, and a Call from a freshly re-created one
// (e.g. a page reload) against the same persisted localStorage, must both reuse the exact same
// hostname -- it identifies this one browser profile across the member's whole session, not a
// fresh value every Call (decision.world_dataset_per_runtime_environment_approved_20261207).
const secondWorldCall = worldClient.worldCall({inputText: 'again'});
if (secondWorldCall.context.runtime.hostname !== worldCall.context.runtime.hostname) {
  throw new Error('runtime hostname changed between two Calls from the same WorldClient instance');
}
const reloadedWorldClient = runtime.WorldClient(worldClientRoot);
const reloadedWorldCall = reloadedWorldClient.worldCall({inputText: 'after reload'});
if (reloadedWorldCall.context.runtime.hostname !== worldCall.context.runtime.hostname) {
  throw new Error('runtime hostname changed after re-creating WorldClient against the same persisted localStorage');
}
const paintWorldCall = worldClient.worldCall({
  inputText: 'draw stroke',
  selectedObjectId: 'paint.document:test',
  operationInvocation: {
    service: 'paint',
    operation: 'paint.draw',
    object_id: 'paint.document:test',
    payload: {
      stroke: {
        tool: 'pencil',
        style: {color: '#000000', width: 4},
        geometry: {points: [{x: 1, y: 2}, {x: 3, y: 4}]}
      }
    }
  }
});
if (paintWorldCall.content.operation_invocation.operation !== 'paint.draw') throw new Error('operation invocation operation was not preserved');
if (paintWorldCall.content.operation_invocation.payload.stroke.geometry.points.length !== 2) throw new Error('operation invocation stroke was not preserved');
if (paintWorldCall.context.focus.object_id !== 'paint.document:test') throw new Error('operation invocation focus Object was not preserved');

// The Thread a response belongs to (dev.elonn canonical/thread.md) round-trips through the real
// parse -> index -> call-building path, the same way runtimeSessionId/dataset_id already does --
// this is what keeps a follow-up search in the same Results pane instead of starting over.
const threadDataset = Object.assign({}, dataset, {
  id: 'dataset:world:thread',
  context: {focus: {object_id: ''}, thread_id: 'thread:world:abc123'}
});
const threadState = runtime.StateIndexer.build(runtime.DatasetParser.parse(threadDataset));
if (threadState.threadId !== 'thread:world:abc123') throw new Error('threadId was not projected from context.thread_id');

const continuedWorldCall = worldClient.worldCall({inputText: 'slices nearby', threadId: threadState.threadId});
if (continuedWorldCall.context.thread_id !== 'thread:world:abc123') throw new Error('a follow-up Call did not carry its Thread id forward');

const freshWorldCall = worldClient.worldCall({inputText: 'pizza'});
if ('thread_id' in freshWorldCall.context) throw new Error('a Call with no known Thread must omit thread_id entirely, not send an empty one -- it must always read as a genuinely new Thread, never a guess');

// world.clear returns an empty thread_id (that Thread has ended) -- the next Call must also omit
// the key, not resend the id of the Thread that was just cleared.
const clearedDataset = Object.assign({}, dataset, {
  id: 'dataset:world:cleared',
  context: {focus: {object_id: ''}, thread_id: ''}
});
const clearedState = runtime.StateIndexer.build(runtime.DatasetParser.parse(clearedDataset));
if (clearedState.threadId !== '') throw new Error('threadId was not cleared from a cleared response');
const afterClearWorldCall = worldClient.worldCall({inputText: 'tacos', threadId: clearedState.threadId});
if ('thread_id' in afterClearWorldCall.context) throw new Error('a Call built from a cleared Thread state must not resend the old thread_id');

const errorDataset = Object.assign({}, dataset, {id: 'dataset:world:error', errors: [{code: 'contract_violation', class: 'contract', message: 'Bad call.'}]});
const parsedError = runtime.DatasetParser.parse(errorDataset);
if (parsedError.errors[0].code !== 'contract_violation') throw new Error('canonical errors were not parsed');
if (parsedError.errors[0].class !== 'contract') throw new Error('canonical error classes were not parsed');
JS;

$temp = tempnam(sys_get_temp_dir(), 'web-runtime-kit-');
if (!is_string($temp)) {
    fwrite(STDERR, "Could not create temp file.\n");
    exit(1);
}

file_put_contents($temp, $script);
$command = 'node ' . escapeshellarg($temp) . ' ' . escapeshellarg($root) . ' 2>&1';
exec($command, $output, $status);
unlink($temp);

if ($status !== 0) {
    fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    exit(1);
}

echo "PASS: Canonical runtime kit parses and projects Datasets\n";
