<?php

declare(strict_types=1);

/*
 * DOM-execution coverage for web-renderer.js -- the exact file every live regression this
 * session happened in. canonical-runtime-kit-test.php proves DatasetParser/StateIndexer/
 * SceneModel project a Dataset correctly, but never loads web-renderer.js at all, since it
 * needs a real DOM (document.createElement, etc.) that its hand-rolled fake `window` doesn't
 * provide. This file runs the real pipeline end to end -- a raw World Dataset, through the
 * real parse/index/scene/render chain, into a real jsdom document -- and asserts on the
 * actual rendered output, not just the intermediate scene data.
 */

$root = dirname(__DIR__);

// Capture the real production markup (templates/runtime.php), the same way the app itself
// renders it, rather than hand-copying its structure into a fixture that could drift from
// reality unnoticed.
$world = ['base_url' => 'https://world.elonn.local'];
$api = ['base_url' => 'https://api.elonn.local'];
$app = ['environment' => 'test', 'debug' => false, 'url' => 'https://web.elonn.local'];
$design = ['base_url' => 'https://elonn.local/design'];
$title = 'Elonn Web';
$authMode = false;
$fallbackDataset = null;
define('BASE_PATH', $root);
ob_start();
require $root . '/templates/runtime.php';
$html = (string) ob_get_clean();

$script = <<<'JS'
const fs = require('fs');
const vm = require('vm');
const { JSDOM } = require('jsdom');

const root = process.argv[2];
const html = fs.readFileSync(process.argv[3], 'utf8');

const dom = new JSDOM(html, {runScripts: 'outside-only', url: 'https://web.elonn.local/'});
const context = dom.getInternalVMContext();
context.window.ElonnWorldRuntime = {};
context.navigator = context.navigator || {language: 'en-US'};
context.Intl = {
  DateTimeFormat: function () {
    return {resolvedOptions: function () { return {timeZone: 'America/Los_Angeles'}; }};
  }
};
// jsdom has no real media pipeline: HTMLMediaElement.prototype.play() reports "not
// implemented" through the virtual console rather than rejecting, unlike a real browser.
// Stubbed here, in the test harness only, so Case 11's behavior.autoplay exercises the exact
// same code path a real browser does (a resolved Promise) instead of this environment gap.
if (context.window.HTMLMediaElement) {
  // Call counts recorded, not just delegated (jsdom's own play()/pause() either reject or
  // throw "not implemented" rather than behaving like a real media pipeline), so a case can
  // prove a specific element's play()/pause() was or wasn't actually invoked again, not just
  // that its resulting .autoplay/.paused attribute happens to look a certain way.
  context.window.HTMLMediaElement.prototype.play = function () {
    this.__testPlayCalls = (this.__testPlayCalls || 0) + 1;
    return Promise.resolve();
  };
  context.window.HTMLMediaElement.prototype.pause = function () {
    this.__testPauseCalls = (this.__testPauseCalls || 0) + 1;
  };
}

['common.js', 'world-client.js', 'dataset-parser.js', 'state-indexer.js', 'scene-model.js', 'web-renderer.js'].forEach((file) => {
  vm.runInContext(fs.readFileSync(`${root}/public/assets/js/runtime-kit/${file}`, 'utf8'), context, {filename: file});
});

const runtime = context.window.ElonnWorldRuntime;
const document = context.window.document;
const rootEl = document.querySelector('[data-world-runtime]');
if (!rootEl) throw new Error('setup: templates/runtime.php did not produce a [data-world-runtime] root');
const renderer = runtime.WebRenderer(rootEl);

const checks = [];
function check(label, condition) {
  checks.push({label, passed: !!condition});
}

function baseDataset(overrides) {
  return Object.assign({
    id: 'dataset:world:test',
    type: 'world',
    scope: 'full',
    mode: 'snapshot',
    created: '2026-10-24T00:00:00Z',
    objects: [],
    relationships: [],
    collections: [],
    resources: [],
    placements: [],
    findings: [],
    errors: [],
    context: {focus: {object_id: ''}}
  }, overrides || {});
}

function sceneFrom(dataset, carryPanels) {
  const state = runtime.StateIndexer.build(runtime.DatasetParser.parse(dataset));
  if (carryPanels) state.carryPanels = carryPanels;
  return runtime.SceneModel.fromState(state);
}

// Case 1: a plain text Object (no media, blank summary -- e.g. mind.reasoning, decision.
// summary_is_descriptive_not_a_content_excerpt_20261024's own motivating case) shows its
// content.body text in a compact card via the shared compactBodyText() contract.
{
  const dataset = baseDataset({
    id: 'dataset:world:plain-text',
    objects: [{
      id: 'object:plain', type: 'mind.reasoning', title: '', name: '', summary: '', description: '',
      content: {body: [{node: 'paragraph', text: 'A real reasoning answer.'}]},
      resources: [], actions: [], relationships: []
    }],
    findings: [{id: 'finding:object:plain', content: {object: 'object:plain'}}]
  });
  renderer.render(sceneFrom(dataset));
  const card = rootEl.querySelector('[data-object-id="object:plain"]');
  check('Case 1 -- a plain text Object renders its content.body text in a compact card',
    !!card && card.textContent.indexOf('A real reasoning answer.') !== -1);
}

// Case 2: a thumbnail Object's media node resolves against the Dataset's flat resources map
// (scene.resourcesById), never only the Object's own narrower resources[] ref list -- the
// Phase 2b fix. The Object below deliberately lists no resources of its own.
{
  const dataset = baseDataset({
    id: 'dataset:world:thumbnail',
    objects: [{
      id: 'object:thumb', type: 'web_result', title: 'A result', name: '', summary: 'A real summary.', description: '',
      content: {body: [{node: 'media', kind: 'image', resource_or_object_ref: 'resource:thumb:1', alt: 'A result'}]},
      resources: [], actions: [], relationships: []
    }],
    resources: [{id: 'resource:thumb:1', type: 'resource', content: {kind: 'image', source: 'https://img.example.com/thumb.jpg'}}],
    findings: [{id: 'finding:object:thumb', content: {object: 'object:thumb'}}]
  });
  renderer.render(sceneFrom(dataset));
  const card = rootEl.querySelector('[data-object-id="object:thumb"]');
  const img = card ? card.querySelector('img') : null;
  check('Case 2 -- a thumbnail Object\'s image resolves against the Dataset\'s flat resources map, not the Object\'s own empty resources[] ref list',
    !!img && img.src === 'https://img.example.com/thumb.jpg');
}

// Case 3: a full multi-node content.body (heading, paragraph, list, media) renders every node
// kind, in document order, when the Object is opened on Carry.
{
  const dataset = baseDataset({
    id: 'dataset:world:document-body',
    objects: [{
      id: 'object:doc', type: 'docs.document', title: 'A document', name: '', summary: '', description: '',
      content: {body: [
        {node: 'heading', level: 1, text: 'A real heading'},
        {node: 'paragraph', text: 'A real paragraph.'},
        {node: 'list', ordered: false, items: [{content: [{node: 'paragraph', text: 'Item one'}]}, {content: [{node: 'paragraph', text: 'Item two'}]}]},
        {node: 'media', kind: 'image', resource_or_object_ref: 'resource:doc:image:1', alt: 'A diagram'}
      ]},
      resources: [], actions: [], relationships: [],
      state: {depth: 0, history: []}
    }],
    resources: [{id: 'resource:doc:image:1', type: 'resource', content: {kind: 'image', source: 'https://img.example.com/diagram.jpg'}}],
    placements: [{id: 'placement:doc:carry', type: 'carry', content: {object: 'object:doc'}}],
    context: {focus: {object_id: 'object:doc'}}
  });
  const scene = sceneFrom(dataset, [{id: 'carry-panel:object:doc', objectId: 'object:doc', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]);
  renderer.render(scene);
  const panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:doc"]');
  const content = panel ? panel.querySelector('.carry-object-panel__content') : null;
  check('Case 3 -- an opened document body renders heading, paragraph, list, and media nodes, in document order',
    !!content
    && /A real heading/.test(content.textContent)
    && /A real paragraph\./.test(content.textContent)
    && content.querySelectorAll('li').length === 2
    && content.querySelector('img') !== null
    && content.textContent.indexOf('A real heading') < content.textContent.indexOf('A real paragraph.')
    && content.textContent.indexOf('A real paragraph.') < content.textContent.indexOf('Item one'));
}

// Case 4: a sequence Collection's entries render via sequenceEntryNode, in Dataset order.
{
  const dataset = baseDataset({
    id: 'dataset:world:sequence',
    objects: [
      {id: 'object:seq:1', type: 'message', title: '', name: '', summary: '', description: '', content: {body: [{node: 'paragraph', text: 'First message.'}]}, resources: [], actions: [], relationships: []},
      {id: 'object:seq:2', type: 'message', title: '', name: '', summary: '', description: '', content: {body: [{node: 'paragraph', text: 'Second message.'}]}, resources: [], actions: [], relationships: []}
    ],
    collections: [{id: 'collection:seq', type: 'sequence', title: 'Messages', name: '', summary: '', description: '', content: {items: ['object:seq:1', 'object:seq:2']}}],
    findings: [{id: 'finding:collection:seq', content: {collection: 'collection:seq'}}]
  });
  renderer.render(sceneFrom(dataset));
  const text = rootEl.textContent;
  check('Case 4 -- a sequence Collection renders each entry\'s own body text, in order',
    text.indexOf('First message.') !== -1
    && text.indexOf('Second message.') !== -1
    && text.indexOf('First message.') < text.indexOf('Second message.'));
}

// Case 5: a roster Collection's entries render via rosterEntryNode, including the same
// preview image a grid/sequence card would show (record 702).
{
  const dataset = baseDataset({
    id: 'dataset:world:roster',
    objects: [{
      id: 'object:roster:1', type: 'social.member', title: 'A member', name: 'A member', summary: 'Member · Inner', description: '',
      content: {body: [{node: 'media', kind: 'image', resource_or_object_ref: 'resource:roster:avatar:1'}]},
      resources: [], actions: [], relationships: []
    }],
    resources: [{id: 'resource:roster:avatar:1', type: 'resource', content: {kind: 'image', source: 'https://img.example.com/avatar.jpg'}}],
    collections: [{id: 'collection:roster', type: 'roster', title: 'Members', name: '', summary: '1 member', description: '', content: {items: ['object:roster:1']}}],
    findings: [{id: 'finding:collection:roster', content: {collection: 'collection:roster'}}]
  });
  renderer.render(sceneFrom(dataset));
  const rosterList = rootEl.querySelector('.world-roster-list');
  const img = rosterList ? rosterList.querySelector('img') : null;
  check('Case 5 -- a roster Collection renders each entry with the same preview image a grid/sequence card would',
    !!rosterList && /A member/.test(rosterList.textContent) && !!img && img.src === 'https://img.example.com/avatar.jpg');
}

// Case 6: an opened panel renders summary AND body additively -- never suppressing either
// based solely on the other's presence (decision.summary_is_descriptive_not_a_content_
// excerpt_20261024, Phase 3j).
{
  const dataset = baseDataset({
    id: 'dataset:world:opened-additive',
    objects: [{
      id: 'object:additive', type: 'test.object', title: 'Additive', name: '', summary: 'A real descriptive summary.', description: '',
      content: {body: [{node: 'paragraph', text: 'Real body text, distinct from the summary.'}]},
      resources: [], actions: [], relationships: [],
      state: {depth: 0, history: []}
    }],
    placements: [{id: 'placement:additive:carry', type: 'carry', content: {object: 'object:additive'}}],
    context: {focus: {object_id: 'object:additive'}}
  });
  const scene = sceneFrom(dataset, [{id: 'carry-panel:object:additive', objectId: 'object:additive', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]);
  renderer.render(scene);
  const panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:additive"]');
  const content = panel ? panel.querySelector('.carry-object-panel__content') : null;
  check('Case 6 -- an opened panel shows summary and body together, never suppressing either',
    !!content
    && content.textContent.indexOf('A real descriptive summary.') !== -1
    && content.textContent.indexOf('Real body text, distinct from the summary.') !== -1);
}

// Case 7: a panel entry with no corresponding carry Placement (no openedObjects entry for
// its Object -- e.g. local presentation state remembering an Object whose Placement World has
// since removed) is not rendered at all. The World Dataset alone determines which Objects are
// placed on Carry; local presentation state never creates, restores, or implies a Placement.
{
  const dataset = baseDataset({
    id: 'dataset:world:carried-not-opened',
    objects: [{
      id: 'object:carried', type: 'web_result', title: 'Carried result', name: '', summary: 'A carried summary.', description: '',
      content: {body: [{node: 'media', kind: 'image', resource_or_object_ref: 'resource:carried:thumb:1', alt: 'Carried result'}]},
      resources: [], actions: [], relationships: []
    }],
    resources: [{id: 'resource:carried:thumb:1', type: 'resource', content: {kind: 'image', source: 'https://img.example.com/carried.jpg'}}]
    // Deliberately no placements / own `state`: this Object has no current carry Placement.
  });
  const scene = sceneFrom(dataset, [{id: 'carry-panel:object:carried', objectId: 'object:carried', x: 0, y: 0, width: 280, height: 160, z: 1, collapsed: false}]);
  renderer.render(scene);
  const panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:carried"]');
  check('Case 7 -- a panel entry for an Object with no current carry Placement renders no panel at all',
    scene.carryPanels.length === 0 && panel === null);
}

// Case 8: an in-place navigation step that REPLACES the container's content (Composer::
// navigateInPlace()'s `$isReplace` -- Demo's demo.advance/demo.back is the canonical example:
// every beat is its own Object id, with its own fresh summary/actions, and the container's own
// summary/actions are the now-superseded content this step replaced, never still shown
// alongside it). REGRESSION, found live on web.elonn.local: the panel kept showing the
// container's original, stale summary and actions forever, with the subject's fresh actions
// merely added alongside -- two Back/Next button sets, one of them permanently stuck on the
// very first beat, and the visible text never advancing past the opening beat either.
{
  const dataset = baseDataset({
    id: 'dataset:world:replace-subject',
    objects: [
      {
        id: 'object:container', type: 'demo.presentation', title: 'Guided Walkthrough', name: '', summary: 'Welcome to Elonn. Stale first beat.', description: '',
        // World's Composer already placed each of this Object's own Actions as an `action`
        // body node (dev.elonn canonical/object.md, Actions not placed in body) by the time
        // any dataset reaches a Runtime -- a hand-built fixture omitting this would not be a
        // dataset World ever actually produces.
        content: {body: [{node: 'action', action_id: 'action:container:back'}, {node: 'action', action_id: 'action:container:next'}]}, resources: [], relationships: [],
        state: {depth: 1, history: [[]], members: ['object:subject'], subject: 'object:subject', region: ''},
        actions: [
          {id: 'action:container:back', type: 'action', availability: {state: 'disabled', reason: 'This is the first beat.'}, content: {label: 'Back (stale)'}},
          {id: 'action:container:next', type: 'action', availability: {state: 'enabled', reason: ''}, content: {label: 'Next (stale)', operation_invocation: {service: 'demo.elonn', operation: 'demo.advance', object_id: 'object:container', payload: {}}}}
        ]
      },
      {
        id: 'object:subject', type: 'demo.beat', title: 'Guided Walkthrough', name: '', summary: 'The second beat -- this should be what shows.', description: '',
        content: {body: [{node: 'action', action_id: 'action:subject:back'}, {node: 'action', action_id: 'action:subject:next'}]}, resources: [], relationships: [],
        actions: [
          {id: 'action:subject:back', type: 'action', availability: {state: 'enabled', reason: ''}, content: {label: 'Back', operation_invocation: {service: 'demo.elonn', operation: 'demo.back', object_id: 'object:subject', payload: {}}}},
          {id: 'action:subject:next', type: 'action', availability: {state: 'enabled', reason: ''}, content: {label: 'Next', operation_invocation: {service: 'demo.elonn', operation: 'demo.advance', object_id: 'object:subject', payload: {}}}}
        ]
      }
    ],
    placements: [{id: 'placement:container:carry', type: 'carry', content: {object: 'object:container'}}],
    context: {focus: {object_id: 'object:container'}}
  });
  const scene = sceneFrom(dataset, [{id: 'carry-panel:object:container', objectId: 'object:container', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]);
  renderer.render(scene);
  const panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:container"]');
  const content = panel ? panel.querySelector('.carry-object-panel__content') : null;
  check('Case 8 -- a content-replacing subject (Demo\'s demo.advance/demo.back) shows the subject\'s own summary and actions, never the container\'s now-superseded ones',
    !!content
    && content.textContent.indexOf('The second beat -- this should be what shows.') !== -1
    && content.textContent.indexOf('Welcome to Elonn. Stale first beat.') === -1
    && /Back(?!\s*\(stale\))/.test(content.textContent)
    && /Next(?!\s*\(stale\))/.test(content.textContent)
    && content.textContent.indexOf('Back (stale)') === -1
    && content.textContent.indexOf('Next (stale)') === -1);
}

// Case 9: a group content node's own presentation.layout (dev.elonn canonical/object.md,
// Content presentation) -- Demo's own Back/Next group is the live case this generalizes
// (demo.elonn.local DemoController::beatDataset()). `row` renders both actions inside one
// flex-row element; a group with no `presentation` at all keeps this Runtime's own column
// default and must not pick up the row modifier.
{
  const dataset = baseDataset({
    id: 'dataset:world:group-presentation-layout',
    objects: [
      {
        id: 'object:beat', type: 'demo.presentation', title: 'Guided Walkthrough', name: '', summary: '', description: '',
        content: {body: [
          {node: 'group', presentation: {layout: 'row'}, content: [
            {node: 'action', action_id: 'action:beat:back'},
            {node: 'action', action_id: 'action:beat:next'}
          ]},
          {node: 'group', content: [
            {node: 'paragraph', text: 'An unrelated column group, unaffected by the row above.'}
          ]},
          {node: 'paragraph', text: 'Welcome to Elonn.'}
        ]}, resources: [], relationships: [],
        actions: [
          {id: 'action:beat:back', type: 'action', availability: {state: 'disabled', reason: 'This is the first beat.'}, content: {label: 'Back'}},
          {id: 'action:beat:next', type: 'action', availability: {state: 'enabled', reason: ''}, content: {label: 'Next', operation_invocation: {service: 'demo.elonn', operation: 'demo.advance', object_id: 'object:beat', payload: {}}}}
        ]
      }
    ],
    placements: [{id: 'placement:beat:carry', type: 'carry', content: {object: 'object:beat'}}],
    context: {focus: {object_id: 'object:beat'}}
  });
  const scene = sceneFrom(dataset, [{id: 'carry-panel:object:beat', objectId: 'object:beat', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]);
  renderer.render(scene);
  const panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:beat"]');
  const content = panel ? panel.querySelector('.carry-object-panel__content') : null;
  const rowGroups = content ? content.querySelectorAll('.web-document__group--row') : [];
  const plainGroups = content ? content.querySelectorAll('.web-document__group:not(.web-document__group--row)') : [];
  check('Case 9 -- a group with presentation.layout "row" renders both actions inside one row-modifier element, and an adjacent group with no presentation keeps the plain default',
    !!content
    && rowGroups.length === 1
    && /Back/.test(rowGroups[0].textContent)
    && /Next/.test(rowGroups[0].textContent)
    && plainGroups.length === 1
    && /unrelated column group/.test(plainGroups[0].textContent));
}

// Case 10: a content node's own presentation.color (dev.elonn canonical/object.md, Content
// presentation) applies as this Runtime's own text color, on any node kind -- a heading here,
// a plain paragraph alongside it with no presentation opinion at all, left untouched.
{
  const dataset = baseDataset({
    id: 'dataset:world:presentation-color',
    objects: [
      {
        id: 'object:colored', type: 'test.object', title: 'Colored', name: '', summary: '', description: '',
        content: {body: [
          {node: 'heading', level: 1, text: 'A colored heading', presentation: {color: '#336699'}},
          {node: 'paragraph', text: 'Plain text with no color opinion.'}
        ]}, resources: [], relationships: [], actions: []
      }
    ],
    placements: [{id: 'placement:colored:carry', type: 'carry', content: {object: 'object:colored'}}],
    context: {focus: {object_id: 'object:colored'}}
  });
  const scene = sceneFrom(dataset, [{id: 'carry-panel:object:colored', objectId: 'object:colored', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]);
  renderer.render(scene);
  const panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:colored"]');
  const content = panel ? panel.querySelector('.carry-object-panel__content') : null;
  const heading = content ? content.querySelector('.web-document__heading') : null;
  const paragraph = content ? content.querySelector('.web-document__p') : null;
  check('Case 10 -- a node\'s presentation.color applies as its own text color, leaving an adjacent node with no presentation opinion unstyled',
    !!heading && !!paragraph
    && heading.style.color !== ''
    && paragraph.style.color === '');
}

// Case 11: a media node's own behavior.autoplay/loop (dev.elonn canonical/object.md,
// Behavior). loop is reapplied every render; autoplay fires once per referenced media -- a
// second render of the identical, still-true request must not restart it (Trigger semantics).
{
  const dataset = baseDataset({
    id: 'dataset:world:media-behavior',
    objects: [
      {
        id: 'object:clip', type: 'test.object', title: 'Clip', name: '', summary: '', description: '',
        content: {body: [
          {node: 'media', kind: 'video', resource_or_object_ref: 'resource:clip:1', playback: 'native', behavior: {autoplay: true, loop: true}}
        ]}, resources: [], relationships: [], actions: []
      }
    ],
    resources: [{id: 'resource:clip:1', type: 'resource', content: {kind: 'video', source: 'https://media.example.com/clip.mp4'}}],
    placements: [{id: 'placement:clip:carry', type: 'carry', content: {object: 'object:clip'}}],
    context: {focus: {object_id: 'object:clip'}}
  });
  const panelScene = () => sceneFrom(dataset, [{id: 'carry-panel:object:clip', objectId: 'object:clip', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]);
  renderer.render(panelScene());
  let panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:clip"]');
  let video = panel ? panel.querySelector('.web-video__native') : null;
  const firstAutoplay = video ? video.autoplay : null;
  const firstLoop = video ? video.loop : null;
  const firstPlayCalls = video ? (video.__testPlayCalls || 0) : -1;
  // Re-render the identical, unchanged Dataset -- documentMedia() reuses this panel's one
  // persistent <video> element rather than recreating it (Case 12 asserts that reuse
  // directly), but still re-query rootEl rather than assume which reference is current.
  renderer.render(panelScene());
  panel = rootEl.querySelector('[data-carry-panel-id="carry-panel:object:clip"]');
  video = panel ? panel.querySelector('.web-video__native') : null;
  const secondLoop = video ? video.loop : null;
  const secondPlayCalls = video ? (video.__testPlayCalls || 0) : -1;
  check('Case 11 -- a media node\'s behavior.loop is true on every render; behavior.autoplay\'s play() fires once per referenced media, not retriggered on an unchanged redraw',
    firstAutoplay === true && firstLoop === true && firstPlayCalls === 1
    && secondLoop === true && secondPlayCalls === 1);
}

// Case 12: a panel's native-playback element is the exact same DOM node across beats, its
// `src` updated rather than the element recreated -- real playback state (and, per README.md,
// at least one real engine's own autoplay permission) depends on this, not just on the
// node's rendered appearance matching.
{
  const panelId = 'carry-panel:object:beat';
  const datasetFor = (resourceId, source) => baseDataset({
    id: 'dataset:world:media-reuse:' + resourceId,
    objects: [
      {
        id: 'object:beat', type: 'test.object', title: 'Beat', name: '', summary: '', description: '',
        content: {body: [
          {node: 'media', kind: 'audio', resource_or_object_ref: resourceId, playback: 'native', behavior: {autoplay: true}}
        ]}, resources: [], relationships: [], actions: []
      }
    ],
    resources: [{id: resourceId, type: 'resource', content: {kind: 'audio', source}}],
    placements: [{id: 'placement:beat:carry', type: 'carry', content: {object: 'object:beat'}}],
    context: {focus: {object_id: 'object:beat'}}
  });
  const panels = [{id: panelId, objectId: 'object:beat', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}];
  renderer.render(sceneFrom(datasetFor('resource:beat:1', 'https://media.example.com/beat-1.wav'), panels));
  let panel = rootEl.querySelector('[data-carry-panel-id="' + panelId + '"]');
  const firstAudio = panel ? panel.querySelector('.web-video__native') : null;
  renderer.render(sceneFrom(datasetFor('resource:beat:2', 'https://media.example.com/beat-2.wav'), panels));
  panel = rootEl.querySelector('[data-carry-panel-id="' + panelId + '"]');
  const secondAudio = panel ? panel.querySelector('.web-video__native') : null;
  check('Case 12 -- a panel\'s native-playback element is reused (same node) across two different beats\' media, with .src updated to the second beat\'s resource',
    !!firstAudio && firstAudio === secondAudio
    && !!secondAudio && secondAudio.src === 'https://media.example.com/beat-2.wav');
}

// Case 13: a panel's media stops when its presentation lifecycle ends -- closed, replaced,
// or otherwise no longer among the panels this Runtime is asked to render -- rather than
// playing on, detached, forever.
{
  const dataset = baseDataset({
    id: 'dataset:world:media-stop',
    objects: [
      {
        id: 'object:ending', type: 'test.object', title: 'Ending', name: '', summary: '', description: '',
        content: {body: [
          {node: 'media', kind: 'audio', resource_or_object_ref: 'resource:ending:1', playback: 'native', behavior: {autoplay: true}}
        ]}, resources: [], relationships: [], actions: []
      }
    ],
    resources: [{id: 'resource:ending:1', type: 'resource', content: {kind: 'audio', source: 'https://media.example.com/ending.wav'}}],
    placements: [{id: 'placement:ending:carry', type: 'carry', content: {object: 'object:ending'}}],
    context: {focus: {object_id: 'object:ending'}}
  });
  const panelId = 'carry-panel:object:ending';
  renderer.render(sceneFrom(dataset, [{id: panelId, objectId: 'object:ending', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]));
  const panel = rootEl.querySelector('[data-carry-panel-id="' + panelId + '"]');
  const audio = panel ? panel.querySelector('.web-video__native') : null;
  // The panel is simply absent from this render's own panel list -- the same shape a close,
  // a completed world.close round trip, or any other removal path all end up in.
  renderer.render(sceneFrom(dataset, []));
  check('Case 13 -- a panel no longer being rendered stops its tracked native-playback element',
    !!audio && audio.__testPauseCalls >= 1);
}

// Canonical text remains independent even when stale nested fields are present.
// Exercise the promoted-media rendering path, which formerly preferred content.title.
for (const title of ['Canonical media title', '']) {
  const dataset = baseDataset({
    objects: [
      {id: 'object:container', type: 'test.object', title: 'Container', name: '', summary: '', description: '', content: {}, state: {depth: 0, history: [], members: ['object:media']}},
      {id: 'object:media', type: 'video', title, name: 'Independent name', summary: '', description: 'Independent description',
       content: {title: 'Stale nested title', summary: 'Stale nested summary', name: 'Stale nested name', description: 'Stale nested description', source: 'https://example.com/movie.mp4', playback: 'native'}}
    ],
    placements: [{id: 'placement:container', type: 'carry', content: {object: 'object:container'}}]
  });
  const parsed = runtime.DatasetParser.parse(dataset);
  const media = parsed.objects.find((object) => object.id === 'object:media');
  check('Canonical text parser preserves title/blank summary without nested or sibling substitution: ' + JSON.stringify(title),
    media.title === title && media.summary === '');
  renderer.render(sceneFrom(dataset, [{id: 'carry-panel:object:container', objectId: 'object:container', x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}]));
  const frame = rootEl.querySelector('.web-video');
  const heading = frame ? frame.querySelector('.web-video__title') : null;
  check('Promoted media renders only its canonical title, including blank: ' + JSON.stringify(title),
    !!frame && (title ? !!heading && heading.textContent === title : heading === null)
    && !frame.textContent.includes('Stale nested title'));
}

// Case 14: Space markers render at positions derived from their Objects' own real geographic
// Placements (dev.elonn canonical/placement.md, Space position), never a hardcoded table.
// REGRESSION, found live: the Space layer's container never even matched this template's own
// markup (a stale "field" selector from an unfinished Field -> Space rename), so no Space
// marker rendered in the DOM at all; separately, had it rendered, every marker's position came
// from a fixed 5-slot array keyed only by list order, discarding World's real coordinates
// entirely. A southwest Object and a northeast Object (real, distinct WGS84 coordinates) must
// land in the southwest and northeast quadrants of the layer respectively, not at two of five
// fixed spots regardless of where they really are.
{
  const dataset = baseDataset({
    id: 'dataset:world:space-markers',
    objects: [
      {id: 'object:southwest', type: 'place', title: 'Southwest place', name: '', summary: '', description: '', content: {}, resources: [], actions: [], relationships: []},
      {id: 'object:northeast', type: 'place', title: 'Northeast place', name: '', summary: '', description: '', content: {}, resources: [], actions: [], relationships: []}
    ],
    placements: [
      {id: 'placement:southwest:space', type: 'space', content: {object: 'object:southwest', position: {type: 'geographic', latitude: 40.0, longitude: -74.0}}},
      {id: 'placement:northeast:space', type: 'space', content: {object: 'object:northeast', position: {type: 'geographic', latitude: 41.0, longitude: -73.0}}}
    ]
  });
  renderer.render(sceneFrom(dataset));
  const markers = Array.from(rootEl.querySelectorAll('.space-marker'));
  const southwest = markers.find((marker) => marker.dataset.objectId === 'object:southwest');
  const northeast = markers.find((marker) => marker.dataset.objectId === 'object:northeast');
  check('Case 14 -- Space markers render at positions derived from real Placement geography, not a hardcoded table',
    markers.length === 2
    && !!southwest && !!northeast
    && southwest.style.left === '15%' && southwest.style.top === '85%'
    && northeast.style.left === '85%' && northeast.style.top === '15%');
}

// Case 15: a compact card's body-fallback text (compactBodyText(), no summary set) truncates a
// long content.body paragraph to a one-line excerpt, word-boundary cut, ending in a single
// ellipsis -- the gap decision.summary_is_descriptive_not_a_content_excerpt_20261024 (record
// 707) already called out as intended ("a compact card preview MAY derive a ONE-LINE excerpt")
// but the original implementation never enforced: a Demo presentation beat's own multi-sentence
// narration (left in content.body, summary deliberately blank) rendered in full in the
// member's Findings list. A real summary, by contrast, is never truncated here -- it is already
// the Service's own condensed account.
{
  const longNarration = 'Welcome to Elonn. Your world, your people, your possibilities. '
    + "Let's start simple -- try asking me to find coffee shops in Seattle, then open one of "
    + 'the results to see more, and keep exploring from there as long as you like.';
  const dataset = baseDataset({
    id: 'dataset:world:long-narration',
    objects: [{
      id: 'object:beat', type: 'demo.presentation', title: 'Guided Walkthrough', name: '', summary: '', description: '',
      content: {body: [{node: 'paragraph', text: longNarration}]},
      resources: [], actions: [], relationships: []
    }],
    findings: [{id: 'finding:object:beat', content: {object: 'object:beat'}}]
  });
  renderer.render(sceneFrom(dataset));
  const card = rootEl.querySelector('[data-object-id="object:beat"]');
  const bodyEl = card ? card.querySelector('.object-summary') : null;
  const bodyText = bodyEl ? bodyEl.textContent : '';
  check('Case 15 -- a compact card truncates a long content.body fallback to a one-line excerpt ending in an ellipsis, not the full text',
    !!bodyEl
    && bodyText.length > 0 && bodyText.length <= 161
    && bodyText.indexOf('\u2026') === bodyText.length - 1
    && longNarration.indexOf(bodyText.slice(0, -1).trim()) === 0
    && bodyText !== longNarration);
  const summaryDataset = baseDataset({
    id: 'dataset:world:long-summary',
    objects: [{
      id: 'object:summary', type: 'mind.reasoning', title: '', name: '',
      summary: 'A'.repeat(200), description: '',
      content: {body: [{node: 'paragraph', text: 'Irrelevant body text.'}]},
      resources: [], actions: [], relationships: []
    }],
    findings: [{id: 'finding:object:summary', content: {object: 'object:summary'}}]
  });
  renderer.render(sceneFrom(summaryDataset));
  const summaryCard = rootEl.querySelector('[data-object-id="object:summary"]');
  const summaryBodyEl = summaryCard ? summaryCard.querySelector('.object-summary') : null;
  check('Case 15b -- a real summary, however long, is shown in full, never truncated -- only the body fallback is',
    !!summaryBodyEl && summaryBodyEl.textContent === 'A'.repeat(200));
}

// Protected shared media starts only after render, using the enclosing Object's URL.
{
  const queue = [];
  context.window.requestAnimationFrame = callback => queue.push(callback);
  const objects = ['a', 'b'].map(id => ({
    id, type: 'test.object', title: id.toUpperCase(), name: '', summary: '', description: '',
    content: {body: [{node: 'media', kind: 'image', resource_or_object_ref: 'shared'}]},
    resources: ['shared'], actions: []
  }));
  const url = id => 'https://world.elonn.local/world/resources/shared/relationships/' + id;
  const dataset = baseDataset({
    objects,
    resources: [{id: 'shared', type: 'image', content: {label: 'Shared image'}}],
    relationships: objects.map(({id}) => ({id: id + '-edge', type: 'resource.delivery_authority', source: id, target: 'shared', content: {source: url(id)}})),
    placements: objects.map(({id}) => ({id: id + '-placement', type: 'carry', content: {object: id}}))
  });
  const panels = objects.map(({id}) => ({id: 'panel-' + id, objectId: id, x: 0, y: 0, width: 320, height: 200, z: 1, collapsed: false}));
  const image = id => rootEl.querySelector('[data-carry-panel-id="panel-' + id + '"] .web-document__image');
  renderer.render(sceneFrom(dataset, panels));
  const a = image('a');
  const b = image('b');
  check('Protected image URLs are unset when the Dataset is first rendered', a && b && !a.hasAttribute('src') && !b.hasAttribute('src'));
  while (queue.length) queue.shift()();
  check('Each Object loads the shared image using its own World URL and session', a && b && a.src === url('a')
    && b.src === url('b') && a.crossOrigin === 'use-credentials' && b.crossOrigin === 'use-credentials');
  renderer.render(sceneFrom(baseDataset({}), []));
  check('Removing protected media cancels its source', !a.hasAttribute('src') && !b.hasAttribute('src'));
}

checks.forEach((c) => console.log((c.passed ? 'PASS' : 'FAIL') + ': ' + c.label));
if (checks.some((c) => !c.passed)) process.exit(1);
JS;

$htmlTemp = tempnam(sys_get_temp_dir(), 'web-runtime-html-');
$scriptTemp = tempnam(sys_get_temp_dir(), 'web-renderer-dom-');
if (!is_string($htmlTemp) || !is_string($scriptTemp)) {
    fwrite(STDERR, "Could not create temp files.\n");
    exit(1);
}

file_put_contents($htmlTemp, $html);
file_put_contents($scriptTemp, $script);
$command = 'NODE_PATH=' . escapeshellarg($root . '/node_modules') . ' node ' . escapeshellarg($scriptTemp) . ' ' . escapeshellarg($root) . ' ' . escapeshellarg($htmlTemp) . ' 2>&1';
exec($command, $output, $status);
unlink($htmlTemp);
unlink($scriptTemp);

echo implode(PHP_EOL, $output) . PHP_EOL;
exit($status === 0 ? 0 : 1);
