/*
 * Flat-screen projection model for the World Dataset.
 */
(function () {
    'use strict';

    var common = window.ElonnWorldRuntime.Common;

    window.ElonnWorldRuntime.SceneModel = {
        loading: function () {
            return {
                layers: [],
                focus: {kind: 'empty', title: 'Requesting World Dataset.', summary: ''},
                carryPanels: [],
                actions: [],
                resources: [],
                resourcesById: {},
                related: [],
                status: [],
                content: {}
            };
        },

        error: function (message) {
            return {
                layers: [],
                focus: {kind: 'empty', title: 'World Dataset unavailable.', summary: message},
                carryPanels: [],
                actions: [],
                resources: [],
                resourcesById: {},
                related: [],
                status: [],
                content: {}
            };
        },

        fromState: function (state) {
            var selectedObject = state.indexes.objects[state.selectedObjectId] || null;
            return {
                layers: layers(state),
                openedObjects: openedObjectViews(state),
                findings: findingsView(state),
                focus: selectedObject ? objectView(state, selectedObject, true, true) : {kind: 'empty', title: 'No object selected.', summary: ''},
                carryPanels: carryPanels(state),
                actions: selectedObject ? actionsForObject(state, selectedObject.id) : [],
                resources: selectedObject ? resourcesForObject(state, selectedObject) : [],
                // Every Dataset Resource, keyed by id -- unlike `resources` above (scoped to
                // the focused Object's own declared refs), this is the flat map a content.body
                // media node's `resource_or_object_ref` resolves against directly (dev.elonn
                // canonical/object.md, Content body), the same resolution Unity/AndroidXR
                // already do against their own flat resource maps. A media reference is never
                // required to also appear in its owning Object's own `resources[]` ref list.
                resourcesById: allResourcesById(state),
                deliveryRelationships: common.sectionItems(state.dataset.relationships).filter(function (edge) {
                    return edge.type === 'resource.delivery_authority';
                }),
                related: selectedObject ? relatedObjects(state, selectedObject.id) : [],
                status: statusRows(state),
                content: worldContent(state)
            };
        }
    };

    function layers(state) {
        return (state.layers || []).map(function (layer) {
            return {
                id: layer.id,
                label: layer.label,
                frame: layer.frame,
                meaning: layer.meaning,
                selected: layerHasObject(state, layer, state.selectedObjectId),
                zones: layer.zones.map(function (zone) {
                    return {
                        id: zone.id,
                        label: zone.label,
                        role: zone.role,
                        selected: zoneHasObject(state, zone, state.selectedObjectId),
                        objects: (zone.objectIds || []).map(function (objectId) {
                            var object = state.indexes.objects[String(objectId || '')] || null;
                            if (!object) {
                                return null;
                            }
                            var view = objectView(state, object, String(object.id || '') === state.selectedObjectId, true);
                            // Present only on the space zone's own objects (placement.md,
                            // Space position) -- never on carry, which has no position.
                            var position = (zone.positions || {})[String(objectId || '')] || null;
                            return position ? Object.assign({}, view, {position: position}) : view;
                        }).filter(Boolean)
                    };
                })
            };
        });
    }

    /*
     * One view per Object opened on Carry (see dev.elonn canonical/layout.md). Its container
     * shows the Object itself plus the content currently navigated into it; depth > 0 means a
     * back step is available. A runtime renders each through the same floating panel.
     */
    function openedObjectViews(state) {
        return (state.openedObjects || []).map(function (opened) {
            var object = state.indexes.objects[String(opened.id || '')] || null;
            if (!object) {
                return null;
            }
            var view = objectView(state, object, String(object.id || '') === state.selectedObjectId, true);
            return {
                id: String(opened.id || ''),
                title: common.text(opened.title, view.title),
                depth: Math.max(0, parseInt(opened.depth, 10) || 0),
                subject: String(opened.subject || ''),
                region: String(opened.region || ''),
                object: view,
                collections: (opened.collectionIds || []).map(function (collectionId) {
                    return collectionView(state, state.indexes.collections[collectionId] || {});
                }).filter(function (collection) {
                    return collection.id !== '';
                }),
                objects: (opened.objectIds || []).map(function (objectId) {
                    var member = state.indexes.objects[String(objectId || '')] || null;
                    return member ? objectView(state, member, String(member.id || '') === state.selectedObjectId, true) : null;
                }).filter(Boolean)
            };
        }).filter(Boolean);
    }

    /*
     * The Findings returned for the current Call, for the Results pane. Unplaced content that
     * belongs to no opened Object (see StateIndexer.findings). One ordered list, exactly as
     * World wrote dataset.findings -- collections and objects interleaved, oldest first,
     * newest last (2026-10-14, matches Entry moving to the bottom). Not split or re-grouped by
     * kind; each entry just carries which kind it resolved to so the renderer knows how to
     * build it.
     */
    function findingsView(state) {
        var list = Array.isArray(state.findings) ? state.findings : [];
        return list.map(function (finding) {
            if (finding.kind === 'collection') {
                var collection = collectionView(state, state.indexes.collections[finding.id] || {});
                return collection.id !== '' ? {kind: 'collection', collection: collection} : null;
            }
            var object = state.indexes.objects[String(finding.id || '')] || null;
            return object ? {kind: 'object', object: objectView(state, object, String(object.id || '') === state.selectedObjectId, true)} : null;
        }).filter(Boolean);
    }

    function collectionView(state, collection) {
        return {
            id: String(collection.id || ''),
            title: common.text(collection.title, ''),
            summary: common.text(collection.summary, ''),
            type: common.text(collection.type, 'collection'),
            selected: String(collection.id || '') === state.selectedCollectionId,
            availability: availability(collection.availability),
            objects: common.itemIds(collection.items).map(function (objectId) {
                var object = state.indexes.objects[String(objectId || '')] || null;
                return object ? objectView(state, object, String(object.id || '') === state.selectedObjectId, true) : null;
            }).filter(Boolean)
        };
    }

    function objectView(state, object, selected, includeContained) {
        var content = object.content && typeof object.content === 'object' ? object.content : {};
        var visibility = object.visibility && typeof object.visibility === 'object' ? object.visibility : {};
        var permissions = object.permissions && typeof object.permissions === 'object' ? object.permissions : {};
        return {
            id: String(object.id || ''),
            title: common.text(object.title, ''),
            summary: common.text(object.summary, ''),
            type: common.text(object.type, 'object'),
            content: content,
            // Service-neutral presentation hint (dev.elonn canonical/object.md, Recognized
            // content format: drawing_surface) -- the runtime renders any Object carrying this
            // the same way, regardless of which Service produced it.
            format: common.text(content.format, ''),
            selected: selected,
            availability: availability(object.availability),
            visibility: Array.isArray(visibility.scopes) ? visibility.scopes.join(', ') : '',
            permissions: {
                canView: permissions.can_view === true,
                canAct: permissions.can_act === true,
                canShare: permissions.can_share === true,
                reason: common.text(permissions.reason, '')
            },
            resources: resourcesForObject(state, object),
            actions: actionsForObject(state, object.id),
            containedObjects: includeContained === true ? containedObjects(state, object.id) : []
        };
    }

    /*
     * An Object's own contained Actions (dev.elonn canonical/action.md, Containment) -- read
     * directly off the Object itself (dataset-parser.js already parsed them onto it), never
     * matched against a separate Dataset-level list by a target id.
     */
    function actionsForObject(state, objectId) {
        var object = state.indexes.objects[String(objectId || '')] || {};
        return common.sectionItems(object.actions).map(function (action) {
            var source = action.availability && typeof action.availability === 'object' ? action.availability : {};
            return {
                id: String(action.id || ''),
                label: common.text(action.label, 'Action'),
                submitLabel: common.text(action.submit_label, ''),
                type: common.text(action.type, 'action'),
                group: common.text(action.group, ''),
                endpoint: String(action.endpoint || ''),
                // There is no URL on an Action (dev.elonn canonical/action.md, "Invocation and availability") -- dispatch is
                // always through operation_invocation.
                operationInvocation: action.operation_invocation && typeof action.operation_invocation === 'object' ? action.operation_invocation : null,
                // World owns availability (Composer::withNormalisedAvailability): {state, reason},
                // rendered verbatim. The runtime never derives it from the action's shape.
                availability: {
                    state: common.text(source.state, 'enabled'),
                    reason: common.text(source.reason, '')
                },
                source: action
            };
        });
    }

    function resourcesForObject(state, object) {
        return common.itemIds(object.resourceIds || object.resources || []).map(function (resourceId) {
            var resource = state.indexes.resources[String(resourceId || '')] || {};
            return {
                id: String(resource.id || resourceId || ''),
                label: common.text(resource.label, 'Resource'),
                kind: common.text(resource.kind, 'resource'),
                mediaType: common.text(resource.media_type, ''),
                source: common.text(resource.source, ''),
                content: resource.content && typeof resource.content === 'object' ? resource.content : {},
                availability: availability(resource.availability)
            };
        });
    }

    function allResourcesById(state) {
        var resourcesById = state.indexes && typeof state.indexes.resources === 'object' ? state.indexes.resources : {};
        var projected = {};
        Object.keys(resourcesById).forEach(function (resourceId) {
            var resource = resourcesById[resourceId] || {};
            projected[String(resourceId || '')] = {
                id: String(resource.id || resourceId || ''),
                label: common.text(resource.label, 'Resource'),
                kind: common.text(resource.kind, 'resource'),
                mediaType: common.text(resource.media_type, ''),
                source: common.text(resource.source, ''),
                content: resource.content && typeof resource.content === 'object' ? resource.content : {},
                availability: availability(resource.availability)
            };
        });
        return projected;
    }

    function containedObjects(state, objectId) {
        return common.sectionItems(state.dataset.relationships).filter(function (relationship) {
            return String(relationship.type || '') === 'contains'
                && String(relationship.from_id || '') === String(objectId || '');
        }).map(function (relationship) {
            var object = state.indexes.objects[String(relationship.to_id || '')] || null;
            return object ? objectView(state, object, false, false) : null;
        }).filter(function (object) {
            return object && object.id !== '';
        });
    }

    function relatedObjects(state, objectId) {
        return common.sectionItems(state.dataset.relationships).filter(function (relationship) {
            return String(relationship.from_id || '') === objectId || String(relationship.to_id || '') === objectId;
        }).map(function (relationship) {
            var otherId = String(relationship.from_id || '') === objectId ? String(relationship.to_id || '') : String(relationship.from_id || '');
            var object = state.indexes.objects[otherId] || {};
            return {
                type: common.text(relationship.type, 'related'),
                object: objectView(state, object, String(object.id || '') === state.selectedObjectId, false)
            };
        }).filter(function (entry) {
            return entry.object.id !== '';
        });
    }

    // A carry panel exists for exactly the Objects World currently has a carry Placement for
    // (state.openedObjects -- StateIndexer's own reading of those Placements). state.carryPanels
    // is otherwise only ever Runtime-local presentation state (remembered position/size/z/
    // collapsed for a panel that already exists) -- never a second, independent way for one to
    // exist here, regardless of how an entry reached state.carryPanels. An Object with no current
    // carry Placement has no panel, full stop; this is the single place that enforces it for
    // every caller, not just the one that normally builds state.carryPanels.
    function carryPanels(state) {
        var openedById = {};
        (state.openedObjects || []).forEach(function (opened) {
            openedById[String(opened.id || '')] = opened;
        });
        return (state.carryPanels || []).map(function (panel) {
            var objectId = String(panel.objectId || '');
            var object = state.indexes.objects[objectId] || null;
            var opened = openedById[objectId] || null;
            if (!object || !opened) {
                return null;
            }
            var view = objectView(state, object, objectId === state.selectedObjectId, true);
            return {
                id: String(panel.id || ''),
                object: view,
                title: common.text(opened.title, view.title),
                depth: Math.max(0, parseInt(opened.depth, 10) || 0),
                // The member this container has navigated into (World-owned), or ''.
                subject: String(opened.subject || ''),
                // The semantic region focused within this container's document content
                // (World-owned, canonical/context.md), or '' for its region list.
                region: String(opened.region || ''),
                collections: openedCollections(state, opened),
                memberObjects: openedMemberObjects(state, opened),
                x: Number(panel.x || 0),
                y: Number(panel.y || 0),
                width: Number(panel.width || 320),
                height: Number(panel.height || 180),
                z: Number(panel.z || 1),
                collapsed: panel.collapsed === true
            };
        }).filter(function (panel) {
            return panel && panel.id !== '' && panel.object.id !== '';
        });
    }

    function openedCollections(state, opened) {
        return (opened.collectionIds || []).map(function (collectionId) {
            return collectionView(state, state.indexes.collections[collectionId] || {});
        }).filter(function (collection) {
            return collection.id !== '';
        });
    }

    function openedMemberObjects(state, opened) {
        return (opened.objectIds || []).map(function (objectId) {
            var member = state.indexes.objects[String(objectId || '')] || null;
            return member ? objectView(state, member, false, true) : null;
        }).filter(Boolean);
    }


    function statusRows(state) {
        var rows = [
            {label: 'Dataset', value: common.text(state.runtimeSessionId, 'pending')},
            {label: 'Scope', value: common.text(state.dataset.scope, 'full')},
            {label: 'Mode', value: common.text(state.dataset.mode, 'snapshot')}
        ];
        (state.dataset.errors || []).forEach(function (error) {
            rows.push({label: common.text(error.code, 'error'), value: common.text(error.message, 'World Dataset error.')});
        });
        return rows;
    }

    function layerHasObject(state, layer, objectId) {
        return layer.zones.some(function (zone) {
            return zoneHasObject(state, zone, objectId);
        });
    }

    // A Placement names exactly one Object, never a Collection (dev.elonn canonical/placement.md,
    // Placement identity) -- a zone's objectIds is the whole membership test.
    function zoneHasObject(state, zone, objectId) {
        return (zone.objectIds || []).indexOf(objectId) !== -1;
    }

    function worldContent(state) {
        var dataset = state.dataset || {};
        var context = dataset.context && typeof dataset.context === 'object' ? dataset.context : {};
        return context.content && typeof context.content === 'object' ? context.content : {};
    }

    function availability(value) {
        var availability = value && typeof value === 'object' ? value : {};
        // Canonical availability is {state, reason} (dev.elonn canonical/action.md); a
        // missing availability means available.
        return {
            state: common.text(availability.state, 'enabled'),
            reason: common.text(availability.reason, '')
        };
    }
}());
