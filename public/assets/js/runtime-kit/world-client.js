/*
 * World client boundary.
 *
 * The browser runtime talks only to World.
 */
(function () {
    'use strict';

    window.ElonnWorldRuntime = window.ElonnWorldRuntime || {};

    var HOSTNAME_STORAGE_KEY = 'elonn.web.runtime.hostname.v1';

    /*
     * This browser profile's own locally generated, persisted id for World Call
     * context.runtime.hostname -- never the OS hostname (browsers don't expose one) and never a
     * security credential. Generated once and reused from localStorage on every later Call, so
     * World can tell this browser profile apart from every other environment the same member
     * uses (dev.elonn canonical/context.md, Runtime environment identity;
     * decision.world_dataset_per_runtime_environment_approved_20261207).
     */
    function runtimeHostname() {
        try {
            var existing = window.localStorage ? window.localStorage.getItem(HOSTNAME_STORAGE_KEY) : '';
            if (existing) {
                return existing;
            }
            var generated = (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function')
                ? crypto.randomUUID()
                : 'web-' + Date.now().toString(16) + '-' + Math.random().toString(16).slice(2);
            if (window.localStorage) {
                window.localStorage.setItem(HOSTNAME_STORAGE_KEY, generated);
            }
            return generated;
        } catch (error) {
            // localStorage unavailable / full -- a hostname that only lasts this page load is
            // still a valid, if short-lived, independent environment; never block the Call on it.
            return 'web-' + Date.now().toString(16) + '-' + Math.random().toString(16).slice(2);
        }
    }

    window.ElonnWorldRuntime.WorldClient = function (root) {
        var baseUrl = String(root.dataset.worldBaseUrl || '').replace(/\/+$/, '');
        var runtimeName = String(root.dataset.runtimeName || 'web');
        var hostname = runtimeHostname();

        function endpoint(path) {
            var value = String(path || '');
            if (value.indexOf('/world/') !== 0) {
                throw new Error('Runtime refused a non-World endpoint.');
            }
            return baseUrl + value;
        }

        function runtimeCapabilities() {
            return {
                screen: true,
                pointer: true,
                keyboard: true,
                touch: false,
                spatial_markers: false,
                field_view: true,
                voice: true,
                collections: true,
                resources: true,
                action_dispatch: true,
                // documentMedia()'s kind === 'audio' branch (web-renderer.js) already renders
                // a real, controllable <audio> element with behavior.autoplay/loop honored
                // (dev.elonn canonical/audio.md) -- general-purpose, not added for any one
                // Service. True from the start; nothing here was built to reach this.
                native_audio_playback: true,
                relationship_resource_delivery: true
            };
        }

        function worldCall(runtimeState) {
            var state = runtimeState && typeof runtimeState === 'object' ? runtimeState : {};
            var origin = state.origin && typeof state.origin === 'object' ? state.origin : null;
            var call = {
                id: 'call:runtime:web:' + String(Date.now()),
                content: {
                    operation: String(state.operation || 'world.compose'),
                    input: {
                        type: 'text',
                        text: String(state.inputText || 'Open my world.')
                    }
                },
                context: {
                    runtime: {
                        id: runtimeName,
                        hostname: hostname,
                        locale: String(navigator.language || ''),
                        timezone: typeof Intl !== 'undefined' && Intl.DateTimeFormat
                            ? String(Intl.DateTimeFormat().resolvedOptions().timeZone || '')
                            : '',
                        capabilities: runtimeCapabilities()
                    },
                    scope: String(state.scope || 'default'),
                    runtime_state: {
                        dataset_id: String(state.runtimeSessionId || ''),
                        selected_object_id: String(state.selectedObjectId || ''),
                        selected_collection_id: String(state.selectedCollectionId || '')
                    },
                    focus: {}
                }
            };

            if (origin && isFinite(Number(origin.latitude)) && isFinite(Number(origin.longitude))) {
                call.content.origin = {
                    latitude: Number(origin.latitude),
                    longitude: Number(origin.longitude)
                };
            }
            if (isFinite(Number(state.radiusMeters)) && Number(state.radiusMeters) > 0) {
                call.content.radius_meters = Math.round(Number(state.radiusMeters));
            }
            if (state.operationInvocation && typeof state.operationInvocation === 'object' && !Array.isArray(state.operationInvocation)) {
                call.content.operation_invocation = state.operationInvocation;
            }
            // world.focus_region names which region to focus (dev.elonn canonical/context.md,
            // Recognized detail: region focus) -- a World operation, not a Service invocation.
            if (String(state.region || '') !== '') {
                call.content.region = String(state.region);
            }
            // Following a link inside an Object opened on Carry: World navigates that Object in
            // place (see dev.elonn canonical/layout.md, Object navigation).
            if (String(state.originObject || '') !== '') {
                call.context.runtime_state.origin_object = String(state.originObject);
            }
            if (String(state.selectedObjectId || '') !== '') {
                call.context.focus.object_id = String(state.selectedObjectId);
            }
            if (String(state.selectedCollectionId || '') !== '') {
                call.context.runtime_state.selected_collection_id = String(state.selectedCollectionId);
            }
            if (String(state.runtimeSessionId || '') !== '') {
                call.context.runtime_state.dataset_id = String(state.runtimeSessionId);
            }
            // Carries the Thread this Call continues (dev.elonn canonical/thread.md). Omitted
            // (no key at all, not an empty string) when the runtime has none yet -- an actual
            // search with no thread_id always starts a new, independent Thread; the runtime
            // must never fabricate or guess one.
            if (String(state.threadId || '') !== '') {
                call.context.thread_id = String(state.threadId);
            }

            return call;
        }

        function postJson(path, body) {
            return fetch(endpoint(path), {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(body && typeof body === 'object' ? body : {})
            }).then(function (response) {
                return response.json().catch(function () {
                    return {};
                }).then(function (payload) {
                    if (!response.ok) {
                        var errors = payload && Array.isArray(payload.errors) ? payload.errors : [];
                        var first = errors[0] && typeof errors[0] === 'object' ? errors[0] : {};
                        var message = first.message ? String(first.message) : 'World request failed: ' + String(response.status);
                        var error = new Error(message);
                        error.payload = payload;
                        throw error;
                    }
                    return payload;
                });
            });
        }

        return {
            worldCall: worldCall,

            loadDataset: function (runtimeState) {
                return postJson('/world/call', worldCall(runtimeState));
            }
        };
    };
}());
