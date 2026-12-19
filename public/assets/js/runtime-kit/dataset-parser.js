/*
 * Parses canonical World Datasets into Web-owned runtime state.
 */
(function () {
    'use strict';

    var common = window.ElonnWorldRuntime.Common;
    var datasetFields = [
        'id',
        'type',
        'scope',
        'mode',
        'created',
        'objects',
        'relationships',
        'collections',
        'resources',
        'placements',
        'findings',
        'errors',
        'context'
    ];

    window.ElonnWorldRuntime.DatasetParser = {
        datasetFields: datasetFields.slice(),

        parse: function (payload) {
            var dataset = payload && typeof payload === 'object' ? common.clone(payload) : {};
            this.validateDataset(dataset);
            return {
                id: String(dataset.id),
                type: 'world',
                scope: String(dataset.scope),
                mode: String(dataset.mode),
                created: String(dataset.created),
                objects: this.objects(dataset),
                relationships: this.relationships(dataset),
                collections: this.collections(dataset),
                resources: this.resources(dataset),
                placements: this.placements(dataset),
                findings: this.findings(dataset),
                errors: this.errors(dataset),
                focus: this.focus(dataset),
                context: dataset.context && typeof dataset.context === 'object' ? dataset.context : {}
            };
        },

        /*
         * context.focus: the one Object World considers focused for this response (see
         * dev.elonn canonical/dataset.md). '' means nothing is focused -- a bare search, a
         * restore, a close. The runtime highlights this Object; it never picks one itself.
         */
        focus: function (dataset) {
            var context = dataset.context && typeof dataset.context === 'object' ? dataset.context : {};
            var focus = context.focus && typeof context.focus === 'object' && !Array.isArray(context.focus) ? context.focus : {};
            return {object_id: String(focus.object_id || '')};
        },

        validateDataset: function (dataset) {
            if (!dataset || typeof dataset !== 'object' || dataset.type !== 'world') {
                throw new Error('Unsupported World Dataset.');
            }
            ['id', 'scope', 'mode', 'created'].forEach(function (field) {
                if (String(dataset[field] || '') === '') {
                    throw new Error('World Dataset is missing ' + field + '.');
                }
            });
            ['objects', 'relationships', 'collections', 'resources', 'placements', 'errors'].forEach(function (field) {
                if (!Array.isArray(dataset[field])) {
                    throw new Error('World Dataset ' + field + ' must be an array.');
                }
            });
            if (!dataset.context || typeof dataset.context !== 'object' || Array.isArray(dataset.context)) {
                throw new Error('World Dataset context must be an object.');
            }
        },

        objects: function (dataset) {
            return dataset.objects.filter(isObject).map(function (object) {
                var content = object.content && typeof object.content === 'object' ? object.content : {};
                var metadata = object.metadata && typeof object.metadata === 'object' ? object.metadata : {};
                var permissions = object.permissions && typeof object.permissions === 'object'
                    ? object.permissions
                    : (object.domain_permissions && typeof object.domain_permissions === 'object' ? object.domain_permissions : {});
                return {
                    id: String(object.id || ''),
                    type: String(object.type || 'object'),
                    // Producer-declared canonical text, passed through World without substitution.
                    title: common.text(object.title, ''),
                    summary: common.text(object.summary, ''),
                    content: content,
                    visibility: object.visibility && typeof object.visibility === 'object' ? object.visibility : {},
                    permissions: permissions,
                    availability: availability(object.availability || content.availability),
                    resourceIds: idsFrom(object.resources || content.resources || []),
                    metadata: Object.assign({}, metadata, content),
                    state: objectState(object.state),
                    actions: parseActionList(object.actions)
                };
            }).filter(hasId);
        },

        relationships: function (dataset) {
            return dataset.relationships.filter(isObject).map(function (relationship) {
                var content = relationship.content && typeof relationship.content === 'object' ? relationship.content : {};
                return {
                    id: String(relationship.id || ''),
                    type: String(relationship.type || 'relationship'),
                    from_id: String(relationship.source || content.source || ''),
                    to_id: String(relationship.target || content.target || ''),
                    deliverySource: relationship.type === 'resource.delivery_authority' ? common.text(content.source, '') : ''
                };
            }).filter(function (relationship) {
                return relationship.id !== '' && relationship.from_id !== '' && relationship.to_id !== '';
            });
        },

        collections: function (dataset) {
            return dataset.collections.filter(isObject).map(function (collection) {
                var content = collection.content && typeof collection.content === 'object' ? collection.content : {};
                return {
                    id: String(collection.id || ''),
                    type: String(collection.type || 'collection'),
                    // Canonical, set by World (Composer::withCanonicalFields).
                    title: common.text(collection.title, ''),
                    summary: common.text(collection.summary, ''),
                    availability: availability(collection.availability || content.availability),
                    items: idsFrom(collection.items || content.items || []),
                    actions: parseActionList(collection.actions)
                };
            }).filter(hasId);
        },

        resources: function (dataset) {
            return dataset.resources.filter(isObject).map(function (resource) {
                var content = resource.content && typeof resource.content === 'object' ? resource.content : {};
                // dev.elonn canonical/resource.md's own field is content.source (a URI); a
                // Resource this Runtime's own dispatch layer authored may still use href/url.
                // Named `source`, not `href`: unlike an Action (canonical/action.md: "there is
                // no href on an Action"), a Resource legitimately carries one -- but not every
                // Resource's content.source IS one (Paint's carries a nested operations
                // structure there). Calling this field `source` costs nothing when it isn't a
                // URI; calling it `href` would assert something false.
                var uriSource = typeof content.source === 'string' ? content.source : '';
                return {
                    id: String(resource.id || content.id || ''),
                    kind: String(content.kind || resource.type || 'resource'),
                    media_type: String(content.media_type || content.mediaType || ''),
                    source: String(content.href || content.url || uriSource || ''),
                    label: common.text(content.label || content.name || resource.label || resource.id, 'Resource'),
                    content: content,
                    availability: availability(resource.availability || content.availability),
                    actions: parseActionList(resource.actions)
                };
            }).filter(hasId);
        },

        /*
         * dev.elonn canonical/placement.md, Placement identity: a Placement names exactly one
         * Object, never a Collection. World never emits a placement whose content names a
         * Collection (Contract/DatasetValidator rejects it), so this reads only `content.object`.
         *
         * A `space` Placement's own anchor (placement.md, Space position) is independent of
         * anything the placed Object itself carries for descriptive purposes -- World never
         * emits one without both WGS84 coordinates present, so a malformed/partial position
         * here means a non-conformant producer, not a shape this Runtime should patch over with
         * a guess; it is read as absent (null) rather than fabricated.
         */
        placements: function (dataset) {
            return dataset.placements.filter(isObject).map(function (placement) {
                var content = placement.content && typeof placement.content === 'object' ? placement.content : {};
                var rawPosition = content.position && typeof content.position === 'object' ? content.position : null;
                var position = rawPosition && String(rawPosition.type || '') === 'geographic'
                    && typeof rawPosition.latitude === 'number' && typeof rawPosition.longitude === 'number'
                    ? {latitude: rawPosition.latitude, longitude: rawPosition.longitude}
                    : null;
                return {
                    id: String(placement.id || ''),
                    type: String(placement.type || ''),
                    object_id: String(content.object || ''),
                    position: position
                };
            }).filter(function (placement) {
                return placement.id !== '' && ['carry', 'space'].indexOf(placement.type) !== -1;
            });
        },

        /*
         * dataset.findings: the Results-pane results, composed explicitly by World (see
         * dev.elonn canonical/finding.md). Each entry references one Object or one Collection.
         * The runtime reads this list; it does not decide what is a Finding.
         */
        findings: function (dataset) {
            var list = Array.isArray(dataset.findings) ? dataset.findings : [];
            return list.filter(isObject).map(function (finding) {
                var content = finding.content && typeof finding.content === 'object' ? finding.content : {};
                return {
                    id: String(finding.id || ''),
                    object_id: String(content.object || ''),
                    collection_id: String(content.collection || '')
                };
            }).filter(function (finding) {
                return finding.id !== '' && (finding.object_id !== '' || finding.collection_id !== '');
            });
        },

        errors: function (dataset) {
            return dataset.errors.filter(isObject).map(function (error) {
                return {
                    code: String(error.code || ''),
                    class: String(error.class || ''),
                    message: String(error.message || '')
                };
            }).filter(function (error) {
                return error.code !== '' && error.class !== '' && error.message !== '';
            });
        }
    };

    /*
     * An Object's own `state` (dev.elonn canonical/object.md, Structure): present once World
     * has opened this Object on Carry, null until then. depth drives the panel's back control;
     * members lists the ids of the content currently shown inside this Object's container;
     * subject is the one member the container has navigated into (or ''); region is the
     * semantic region (canonical/html.md) currently focused within an interpreted document
     * member, or '' for its region list (canonical/context.md, Recognized detail: region
     * focus). Both subject and region are World's own state -- the runtime reads them.
     */
    function objectState(value) {
        if (!value || typeof value !== 'object' || Array.isArray(value)) {
            return null;
        }
        return {
            depth: Math.max(0, parseInt(value.depth, 10) || 0),
            members: (Array.isArray(value.members) ? value.members : []).map(String).filter(Boolean),
            subject: common.text(value.subject, ''),
            region: common.text(value.region, '')
        };
    }

    function isOperationInvocation(value) {
        return !!value && typeof value === 'object' && !Array.isArray(value);
    }

    /*
     * An Object's/Collection's/Resource's own contained Actions (dev.elonn canonical/
     * action.md, Containment): an Action is carried in the one entity's own `actions` array
     * it applies to, never in a separate Dataset-level list matched by a `target` field -- a
     * Runtime always receives an Action already contained within its subject and never
     * resolves an id-based reference to find one.
     */
    function parseActionList(list) {
        return (Array.isArray(list) ? list : []).filter(isObject).map(function (action) {
            var content = action.content && typeof action.content === 'object' ? action.content : {};
            return {
                id: String(action.id || ''),
                type: String(action.type || 'action'),
                label: common.text(content.label || content.name || action.label || action.name, 'Action'),
                submit_label: common.text(content.submit_label || action.submit_label, ''),
                group: common.text(content.group || action.group, ''),
                // There is no href on an Action (dev.elonn canonical/action.md, "Invocation and availability"; glossary.xml,
                // "link, action, resource, href"). World's ServiceDatasetValidator rejects any
                // Action with no operation_invocation, so this is the only field an Action ever
                // carries for a Runtime to dispatch.
                // action.json: operation_invocation is a flat, top-level field on the Action --
                // there is no content wrapper in the canonical shape. content.operation_invocation
                // is read only as a fallback, for a Service still folding onto content.
                operation_invocation: isOperationInvocation(action.operation_invocation)
                    ? action.operation_invocation
                    : (isOperationInvocation(content.operation_invocation) ? content.operation_invocation : null),
                availability: availability(action.availability || content.availability),
                source: action
            };
        }).filter(function (action) {
            return action.id !== '';
        });
    }

    function availability(value) {
        var source = value && typeof value === 'object' ? value : {};
        // Canonical availability is {state, reason} (dev.elonn canonical/action.md).
        return {
            state: common.text(source.state, 'enabled'),
            reason: common.text(source.reason, '')
        };
    }

    function idsFrom(items) {
        return (Array.isArray(items) ? items : []).map(function (item) {
            if (typeof item === 'string') {
                return item;
            }
            if (item && typeof item === 'object') {
                return String(item.object_id || item.object || item.id || item.resource_id || item.resource || '');
            }
            return '';
        }).filter(Boolean);
    }

    function isObject(value) {
        return value && typeof value === 'object' && !Array.isArray(value);
    }

    function hasId(value) {
        return String(value.id || '') !== '';
    }

}());
