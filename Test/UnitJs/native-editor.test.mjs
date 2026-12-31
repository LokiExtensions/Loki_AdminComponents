import assert from 'node:assert/strict';
import {readFileSync, existsSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const path = new URL('../../view/adminhtml/web/js/form/native-editor.js', import.meta.url);

function eventBus() {
    const listeners = [];
    return {
        on: (name, callback, namespace) => { listeners.push({name, callback, namespace}); },
        off: namespace => {
            for (let index = listeners.length - 1; index >= 0; index--) {
                if (listeners[index].namespace === namespace) {
                    listeners.splice(index, 1);
                }
            }
        },
        trigger: (name, args) => {
            for (const listener of [...listeners]) {
                if (listener.name === name) {
                    listener.callback(args);
                }
            }
        },
        listenerCount: () => listeners.length,
        listenerNames: () => listeners.map(listener => listener.name)
    };
}

function sharedEventBus() {
    const handlers = new Map();
    return {
        attachEventHandler: (name, handler) => {
            if (!handlers.has(name)) {
                handlers.set(name, []);
            }
            handlers.get(name).push(handler);
        },
        removeEventHandler: (name, handler) => {
            const registered = handlers.get(name) || [];
            handlers.set(name, registered.filter(candidate => candidate !== handler));
        },
        fireEvent: (name, args) => {
            for (const handler of [...(handlers.get(name) || [])]) {
                handler(args);
            }
        },
        handlerCount: () => Array.from(handlers.values()).reduce((count, items) => count + items.length, 0)
    };
}

function createContentType(id, stageId, events) {
    const children = [];
    const childSubscriptions = [];
    const dataSubscriptions = [];
    const state = {};
    const observable = () => children;
    observable.subscribe = callback => {
        childSubscriptions.push(callback);
        return {dispose() {
            const index = childSubscriptions.indexOf(callback);
            if (index !== -1) {
                childSubscriptions.splice(index, 1);
            }
        }};
    };
    const contentType = {
        id,
        stageId,
        config: {name: id},
        preview: null,
        dataStore: {
            subscribe: callback => { dataSubscriptions.push(callback); },
            get: (key, defaultValue) => Object.prototype.hasOwnProperty.call(state, key) ? state[key] : defaultValue,
            set: (key, value) => {
                state[key] = value;
                dataSubscriptions.forEach(callback => callback(state));
                events.trigger('stage:updateAfter', {stageId});
            },
            setState: next => {
                Object.keys(state).forEach(key => delete state[key]);
                Object.assign(state, next);
                dataSubscriptions.forEach(callback => callback(state));
                events.trigger('stage:updateAfter', {stageId});
            },
            getState: () => state
        },
        getChildren: () => observable,
        addChild: child => {
            child.parentContentType = contentType;
            children.push(child);
            childSubscriptions.forEach(callback => callback(children));
            events.trigger('stage:updateAfter', {stageId});
            Promise.resolve().then(() => {
                events.trigger('contentType:mountAfter', {id: child.id, contentType: child});
            });
        },
        subscriptionCount: () => childSubscriptions.length
    };
    return contentType;
}

function createPageBuilder(id, events) {
    const rootContainer = createContentType(id + '_root', id, events);
    const child = createContentType(id + '_child', id, events);
    rootContainer.addChild(child);
    return {
        id,
        child,
        rootContainer,
        stage: {id, loading: () => false, rootContainer, renderingLocks: []}
    };
}

function deferred() {
    let resolve;
    const promise = new Promise(next => { resolve = next; });
    return {promise, resolve};
}

function afterMutations() {
    return Promise.resolve().then(() => new Promise(resolve => { setTimeout(resolve, 0); }));
}

function harness(value, options = {}) {
    const name = options.name || 'editor_one';
    const providerName = name + '_provider';
    const events = options.events || eventBus();
    const sharedEvents = options.sharedEvents || sharedEventBus();
    const pageBuilder = options.pageBuilder || null;
    const config = Object.assign({
        component: pageBuilder || options.events ? 'Magento_PageBuilder/js/form/element/wysiwyg' : 'native/editor',
        wysiwygId: name + '_native'
    }, options.config || {});
    let adapter;
    let dependencies = [];
    let providerInstances = pageBuilder ? [pageBuilder] : [];
    const nodes = [];
    const deferredRequires = [];
    const instances = new Map();
    const ko = {applyBindings: () => {}, cleanNode: () => {}};
    const elementHandlers = new Map();
    const element = {
        innerHTML: '',
        querySelector: () => options.source || null,
        firstChild: {},
        addEventListener: (name, handler) => {
            if (!elementHandlers.has(name)) {
                elementHandlers.set(name, []);
            }
            elementHandlers.get(name).push(handler);
        },
        removeEventListener: (name, handler) => {
            elementHandlers.set(name, (elementHandlers.get(name) || []).filter(candidate => candidate !== handler));
        }
    };
    const registry = {
        get: (instanceName, callback) => callback ? callback(instances.get(instanceName)) : instances.get(instanceName),
        remove: instanceName => instances.delete(instanceName)
    };

    function layout(configs) {
        nodes.push(...configs);
        for (const node of configs) {
            const subscriptions = [];
            let current = node.value;
            const observable = next => {
                if (next !== undefined) {
                    current = next;
                    subscriptions.forEach(callback => callback(next));
                }
                return current;
            };
            observable.subscribe = callback => {
                subscriptions.push(callback);
                return {dispose() {
                    const index = subscriptions.indexOf(callback);
                    if (index !== -1) {
                        subscriptions.splice(index, 1);
                    }
                }};
            };
            const instance = {
                value: observable,
                initialValue: node.value,
                ns: node.ns,
                validate: () => ({valid: true}),
                get: key => key === 'pageBuilderInstances' ? providerInstances : [],
                destroy() { instances.delete(node.name); }
            };
            if (node.name === name && pageBuilder) {
                instance.pageBuilder = pageBuilder;
            }
            instances.set(node.name, instance);
        }
    }

    if (existsSync(path)) {
        vm.runInNewContext(readFileSync(path, 'utf8'), {
            define: (deps, factory) => {
                dependencies = deps;
                adapter = factory(layout, registry, ko, {});
            },
            require: (deps, callback, errback) => {
                dependencies.push(...deps);
                const run = () => {
                    if (options.failRequire) {
                        errback(new Error('Page Builder events failed to load.'));
                        return;
                    }
                    callback(...deps.map(dependency => {
                        if (dependency === 'Magento_PageBuilder/js/events') {
                            return events;
                        }
                        if (dependency === 'mage/adminhtml/events') {
                            return sharedEvents;
                        }
                        throw new Error('Unexpected dependency: ' + dependency);
                    }));
                };
                if (options.deferRequire) {
                    deferredRequires.push(run);
                } else {
                    run();
                }
            },
            Promise,
            setTimeout
        });
    }
    assert.equal(typeof adapter, 'function', 'native editor bridge exists');
    let stored = value;
    const changes = [];
    const component = () => instances.get(name);
    return {
        name,
        nodes,
        instances,
        events,
        sharedEvents,
        component,
        provider: () => instances.get(providerName),
        mount: () => adapter({
            name,
            config,
            element,
            value,
            onChange: next => {
                stored = next;
                changes.push(next);
            }
        }),
        stored: () => stored,
        changes: () => changes,
        releaseRequires: async () => {
            deferredRequires.splice(0).forEach(run => run());
            await afterMutations();
        },
        trigger: async (eventName, args) => {
            events.trigger(eventName, args);
            await afterMutations();
        },
        fireShared: async (eventName, args) => {
            sharedEvents.fireEvent(eventName, args);
            await afterMutations();
        },
        fireInput: async value => {
            for (const handler of [...(elementHandlers.get('input') || [])]) {
                handler({target: value === undefined ? {} : {value}});
            }
            await afterMutations();
        },
        fireClick: async () => {
            for (const handler of [...(elementHandlers.get('click') || [])]) {
                handler({target: {closest: () => ({})}});
            }
            await afterMutations();
        },
        elementHandlerCount: () => Array.from(elementHandlers.values()).reduce((count, handlers) => count + handlers.length, 0),
        setProviderInstances: instances => { providerInstances = instances; },
        listenerCount: () => events.listenerCount(),
        listenerNames: () => events.listenerNames(),
        sharedHandlerCount: () => sharedEvents.handlerCount(),
        dependencies: () => dependencies
    };
}

function attachTinyMCE(fixture, pageBuilder, contentType = pageBuilder.child, initialContent = 'before') {
    const editor = {
        id: contentType.id + '-editor',
        content: initialContent,
        getContent() { return this.content; }
    };
    const body = {nodeType: 1, id: editor.id};
    editor.getBody = () => body;
    const state = {saveCount: 0, cancelCount: 0};
    const wysiwyg = {
        fieldName: 'content',
        dataStore: contentType.dataStore,
        getAdapter: () => editor,
        saveContentFromWysiwygToDataStore: () => {
            state.saveCount++;
            contentType.dataStore.set('content', editor.getContent());
        },
        saveContentDebounce: {
            cancel: () => { state.cancelCount++; }
        }
    };
    contentType.preview = {wysiwyg};
    fixture.sharedEvents.fireEvent('wysiwygEditorInitialized', {target: editor});
    return {
        editor,
        wysiwyg,
        state,
        type(next) {
            editor.content = next;
            fixture.sharedEvents.fireEvent('tinymceChange', {target: editor});
        },
        typeKey(next, target = body) {
            editor.content = next;
            fixture.sharedEvents.fireEvent('tinymceChange', {type: 'keyup', target});
        },
        naturalSave() {
            wysiwyg.saveContentFromWysiwygToDataStore();
        }
    };
}

async function render(fixture, pageBuilder, value) {
    fixture.component().value(value);
    await fixture.trigger('stage:' + pageBuilder.id + ':masterFormatRenderAfter', {value});
}

function pageBuilderConfig() {
    return {
        component: 'Magento_PageBuilder/js/form/element/wysiwyg',
        wysiwygConfigData: {pagebuilder_button: true, pagebuilder_content_snapshot: false}
    };
}

test('native provider receives exact saved directives and Page Builder markup', async () => {
    const value = '<div data-content-type="row">{{widget type="Example"}}{{media url="a.jpg"}}</div>';
    const fixture = harness(value);
    await fixture.mount();
    assert.equal(fixture.nodes[0].data.content, value);
    assert.equal(fixture.nodes[1].value, value);
    assert.equal(fixture.stored(), value);
});

test('plain observable changes propagate and teardown unregisters owned components', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    fixture.component().value('{{var store.frontend_name}}');
    assert.equal(fixture.stored(), '{{var store.frontend_name}}');
    editor.destroy();
    assert.equal(fixture.instances.size, 0);
});

test('a save takes the text of a visible source textarea when no change event reached the field', async () => {
    const source = {value: '<p>Before</p>', offsetParent: {}};
    const fixture = harness('<p>Before</p>', {source});
    const bridge = await fixture.mount();

    source.value = '<p>Before</p>{{config path="web/unsecure/base_url"}}';
    await bridge.flush();

    assert.equal(fixture.stored(), source.value);
    assert.equal(fixture.component().value(), source.value);
});

test('a save keeps the stored line endings of an untouched source textarea', async () => {
    const fixture = harness('<p>One</p>\r\n<p>Two</p>', {source: {value: '<p>One</p>\n<p>Two</p>', offsetParent: {}}});
    const bridge = await fixture.mount();

    await bridge.flush();

    assert.deepEqual(fixture.changes(), []);
});

test('a save ignores the textarea hidden behind a visual editor', async () => {
    const fixture = harness('<p>Before</p>', {source: {value: '<p>Stale</p>', offsetParent: null}});
    const bridge = await fixture.mount();

    await bridge.flush();

    assert.deepEqual(fixture.changes(), []);
});

test('a save takes the source text of an unopened Page Builder field', async () => {
    const source = {value: '<p>Before</p>', offsetParent: {}};
    const fixture = harness('<p>Before</p>', {source, events: eventBus()});
    const bridge = await fixture.mount();

    await fixture.fireInput('<p>Typed</p>');
    source.value = '<p>Typed</p>{{config path="web/unsecure/base_url"}}';
    await bridge.flush();

    assert.equal(fixture.stored(), source.value);
});

test('save waits for native rendering locks', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    const lock = deferred();
    fixture.setProviderInstances([{stage: {renderingLocks: [lock.promise]}}]);
    let completed = false;
    const saving = editor.flush().then(() => { completed = true; });
    await Promise.resolve();
    assert.equal(completed, false);
    lock.resolve();
    await saving;
    assert.equal(completed, true);
});

test('native validation prevents submitting an invalid editor', async () => {
    const fixture = harness('');
    const editor = await fixture.mount();
    fixture.component().validate = () => ({valid: false});
    await assert.rejects(editor.flush(), /validation/);
});

test('stored template syntax is only passed to properties that are never evaluated', async () => {
    const value = '<p>${ window.alert(1) }</p>';
    const fixture = harness(value);
    await fixture.mount();
    const evaluated = Object.keys(fixture.nodes[1]).filter(key => key !== 'value' && fixture.nodes[1][key] === value);
    assert.deepEqual(evaluated, []);
});

test('saving while Page Builder is still initializing does not fail', async () => {
    const fixture = harness('before', {config: pageBuilderConfig()});
    const editor = await fixture.mount();
    fixture.setProviderInstances([{}]);
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
});

test('a flush queued before the Page Builder bridge is wired waits for the existing instance', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events, deferRequire: true});
    const outcome = fixture.mount().then(editor => editor.flush()).then(() => 'saved', error => error.message);
    await afterMutations();
    await afterMutations();
    await fixture.releaseRequires();
    assert.equal(await outcome, 'saved');
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
});

test('a flush queued before the Page Builder bridge is wired still blocks an unclassified change', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events, deferRequire: true});
    const mounted = fixture.mount();
    await afterMutations();
    await fixture.releaseRequires();
    const editor = await mounted;
    fixture.component().value('normalized');
    await assert.rejects(() => editor.flush(), /unclassified changes/);
    assert.equal(fixture.stored(), 'before');
});

test('the bridge fails closed when the Page Builder events cannot be loaded', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events, deferRequire: true, failRequire: true});
    const outcome = fixture.mount().then(() => 'mounted', error => error.message);
    await fixture.releaseRequires();
    assert.match(await outcome, /failed to load/);
    assert.equal(fixture.instances.size, 0);
    assert.equal(fixture.stored(), 'before');
});

test('plain flush keeps the stored value when normalization has no change event', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    fixture.component().value = () => 'normalized';
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
});

test('Page Builder initialization normalization preserves stored bytes and rebases cleanly', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await render(fixture, pageBuilder, 'normalized');
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
    await editor.flush();
    assert.equal(fixture.changes().length, 0);
});

test('a lifecycle event without a scoped render does not approve raw byte changes', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    await fixture.trigger('stage:stage_one:viewportChangeAfter', {viewport: 'mobile', previousViewport: 'desktop'});
    fixture.component().value('unrelated custom bytes');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('a no-diff render does not lend lifecycle provenance to a later custom render', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    await fixture.trigger('stage:stage_one:viewportChangeAfter', {viewport: 'mobile', previousViewport: 'desktop'});
    await render(fixture, pageBuilder, 'before');
    pageBuilder.child.dataStore.set('content', 'custom');
    await render(fixture, pageBuilder, 'custom normalized');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('a scoped form commit saves the latest rendered value', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    pageBuilder.child.dataStore.set('content', 'author edit');
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {content: 'author edit'});
    fixture.component().value('author edit');
    await editor.flush();
    assert.equal(fixture.stored(), 'author edit');
});

test('contentType createAfter tracks a pre-render form commit without a render ordinal', async () => {
    const events = eventBus();
    const fixture = harness('before', {events, config: pageBuilderConfig()});
    const editor = await fixture.mount();
    const pageBuilder = createPageBuilder('stage_one', events);
    fixture.component().pageBuilder = pageBuilder;
    await fixture.trigger('pagebuilder:register', {ns: fixture.name, instance: pageBuilder});
    const child = createContentType('pre_render_child', pageBuilder.id, events);
    await fixture.trigger('contentType:createAfter', {id: child.id, contentType: child});
    await fixture.trigger('form:' + child.id + ':saveAfter', {content: 'pre-render edit'});
    fixture.component().value('pre-render edit');
    await editor.flush();
    assert.equal(fixture.stored(), 'pre-render edit');
});

test('lazy registration and readyAfter preserve normalization then allow a scoped commit', async () => {
    const events = eventBus();
    const fixture = harness('before', {events, config: pageBuilderConfig()});
    const editor = await fixture.mount();
    const pageBuilder = createPageBuilder('stage_one', events);
    fixture.component().pageBuilder = pageBuilder;
    await fixture.trigger('pagebuilder:register', {ns: fixture.name, instance: pageBuilder});
    await fixture.trigger('stage:stage_one:readyAfter', {stage: pageBuilder.stage});
    await render(fixture, pageBuilder, 'normalized');
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {});
    await render(fixture, pageBuilder, 'edited');
    await editor.flush();
    assert.equal(fixture.stored(), 'edited');
});

test('registration requires the expected namespace and instance identity', async () => {
    const events = eventBus();
    const fixture = harness('before', {events, config: pageBuilderConfig()});
    await fixture.mount();
    const expected = createPageBuilder('stage_expected', events);
    const other = createPageBuilder('stage_other', events);
    fixture.component().pageBuilder = expected;
    await fixture.trigger('pagebuilder:register', {ns: 'other_editor', instance: expected});
    await fixture.trigger('pagebuilder:register', {ns: fixture.name, instance: other});
    assert.equal(fixture.listenerNames().some(name => name.includes('stage_expected') || name.includes('stage_other')), false);
    await fixture.trigger('pagebuilder:register', {ns: fixture.name, instance: expected});
    assert.equal(fixture.listenerNames().includes('stage:stage_expected:readyAfter'), true);
    assert.equal(fixture.listenerNames().includes('stage:stage_other:readyAfter'), false);
});

test('bridge-first viewport synchronization rebases without saving normalization', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    events.on('stage:stage_one:viewportChangeAfter', () => {
        pageBuilder.child.dataStore.set('content', 'mobile');
    });
    await editor.flush();
    await fixture.trigger('stage:stage_one:viewportChangeAfter', {viewport: 'mobile', previousViewport: 'desktop'});
    await render(fixture, pageBuilder, 'normalized mobile');
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {});
    await render(fixture, pageBuilder, 'author after viewport');
    await editor.flush();
    assert.equal(fixture.stored(), 'author after viewport');
});

test('core-first viewport listeners rebase without blocking a clean save', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    events.on('stage:stage_one:viewportChangeAfter', () => {
        pageBuilder.child.dataStore.set('content', 'mobile');
    });
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    await fixture.trigger('stage:stage_one:viewportChangeAfter', {viewport: 'mobile', previousViewport: 'desktop'});
    await render(fixture, pageBuilder, 'normalized mobile');
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
});

test('known ready-time collection migration does not save normalization', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    await fixture.trigger('stage:stage_one:readyAfter', {stage: pageBuilder.stage});
    pageBuilder.rootContainer.addChild(createContentType('migrated_child', pageBuilder.id, events));
    await render(fixture, pageBuilder, 'normalized migration');
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
});

test('an ambiguous custom data change blocks save without changing stored bytes', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    pageBuilder.child.dataStore.set('content', 'custom');
    fixture.component().value('custom normalized');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
});

test('a known commit does not launder an earlier ambiguous render', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    pageBuilder.child.dataStore.set('content', 'mystery');
    await render(fixture, pageBuilder, 'mystery normalized');
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {});
    await render(fixture, pageBuilder, 'author plus mystery');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('a commit in one content type does not approve an earlier custom change in another', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const other = createContentType('other_child', pageBuilder.id, events);
    pageBuilder.rootContainer.addChild(other);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    other.dataStore.set('content', 'custom B');
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {content: 'author A'});
    await render(fixture, pageBuilder, 'author A + custom B');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('a column-group form commit confirms its cascading child mutations', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const column = createContentType('column_child', pageBuilder.id, events);
    pageBuilder.child.addChild(column);
    events.on('form:' + pageBuilder.child.id + ':saveAfter', () => {
        column.dataStore.set('width', '50%');
    });
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {grid_size: 2});
    await render(fixture, pageBuilder, 'grid edited');
    await editor.flush();
    assert.equal(fixture.stored(), 'grid edited');
});

test('a scoped drop confirms its collection mutation and parent', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    const child = createContentType('dropped_child', pageBuilder.id, events);
    pageBuilder.rootContainer.addChild(child);
    await fixture.trigger('contentType:dropAfter', {contentType: child});
    await render(fixture, pageBuilder, 'added');
    await editor.flush();
    assert.equal(fixture.stored(), 'added');
});

test('a column-group drop confirms its asynchronous column-line completion', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    const group = createContentType('group', pageBuilder.id, events);
    group.config.name = 'column-group';
    pageBuilder.rootContainer.addChild(group);
    await fixture.trigger('contentType:dropAfter', {contentType: group});
    group.dataStore.set('grid_size', '12');
    await fixture.trigger('column-group:dropAfter', {id: group.id, columnGroup: group});
    const line = createContentType('line', pageBuilder.id, events);
    line.config.name = 'column-line';
    group.addChild(line);
    await fixture.trigger('column-line:dropAfter', {id: line.id, columnLine: line});
    line.addChild(createContentType('column_a', pageBuilder.id, events));
    line.addChild(createContentType('column_b', pageBuilder.id, events));
    await afterMutations();
    await render(fixture, pageBuilder, 'dropped with columns');
    await editor.flush();
    assert.equal(fixture.stored(), 'dropped with columns');
});

test('a tabs drop confirms the type-specific mount parent mutation', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    const tabs = createContentType('tabs', pageBuilder.id, events);
    tabs.config.name = 'tabs';
    pageBuilder.rootContainer.addChild(tabs);
    await fixture.trigger('contentType:dropAfter', {contentType: tabs});
    const tab = createContentType('tab', pageBuilder.id, events);
    tab.config.name = 'tab-item';
    events.on('tab-item:mountAfter', args => {
        if (args.id === tab.id) {
            tabs.dataStore.set('_default_active_options', '{"active":1}');
        }
    });
    tabs.addChild(tab);
    await fixture.trigger('contentType:mountAfter', {id: tab.id, contentType: tab});
    await fixture.trigger('tab-item:mountAfter', {id: tab.id, contentType: tab});
    await render(fixture, pageBuilder, 'tab dropped');
    await editor.flush();
    assert.equal(fixture.stored(), 'tab dropped');
});

test('a tab form commit confirms core-driven parent mutations', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const tabs = createContentType('tabs', pageBuilder.id, events);
    const tab = createContentType('tab', pageBuilder.id, events);
    tabs.addChild(tab);
    pageBuilder.rootContainer.addChild(tabs);
    tab.dataStore.subscribe(() => {
        tabs.dataStore.set('_default_active_options', '{"active":1}');
    });
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    tab.dataStore.set('content', 'tab edited');
    await fixture.trigger('form:' + tab.id + ':saveAfter', {content: 'tab edited'});
    await render(fixture, pageBuilder, 'tab edited');
    await editor.flush();
    assert.equal(fixture.stored(), 'tab edited');
});

test('known scoped structural commits save their own editor', async () => {
    const scenarios = [
        ['contentType:moveAfter', (pageBuilder, child) => ({contentType: child, stageId: pageBuilder.id})],
        ['contentType:dropAfter', (pageBuilder, child) => ({contentType: child})],
        ['contentType:duplicateAfter', (pageBuilder, child) => ({originalContentType: child, duplicateContentType: child})],
        ['contentType:visibilityAfter', (pageBuilder, child) => ({contentType: child, visibility: false})],
        ['contentType:removeAfter', (pageBuilder, child) => ({contentType: child, stageId: pageBuilder.id})]
    ];
    for (const [eventName, payload] of scenarios) {
        const events = eventBus();
        const pageBuilder = createPageBuilder('stage_one', events);
        const fixture = harness('before', {pageBuilder, events});
        const editor = await fixture.mount();
        await fixture.trigger(eventName, payload(pageBuilder, pageBuilder.child));
        fixture.component().value('edited ' + eventName);
        await editor.flush();
        assert.equal(fixture.stored(), 'edited ' + eventName, eventName);
    }
});

test('a structural event for an unowned content type does not confirm a change', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const outside = createContentType('outside', 'stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    await fixture.trigger('contentType:moveAfter', {contentType: outside, stageId: pageBuilder.id});
    fixture.component().value('ambiguous');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('payload-less global interaction cannot confirm another editor internal update', async () => {
    const events = eventBus();
    const pageBuilderA = createPageBuilder('stage_a', events);
    const pageBuilderB = createPageBuilder('stage_b', events);
    const fixtureA = harness('before A', {name: 'editor_a', pageBuilder: pageBuilderA, events});
    const fixtureB = harness('before B', {name: 'editor_b', pageBuilder: pageBuilderB, events});
    const editorA = await fixtureA.mount();
    const editorB = await fixtureB.mount();
    await editorA.flush();
    await editorB.flush();
    await fixtureA.trigger('stage:interactionStart');
    pageBuilderB.child.dataStore.set('content', 'internal');
    fixtureB.component().value('normalized B');
    await assert.rejects(editorB.flush(), /unclassified|blocked/);
    assert.equal(fixtureB.stored(), 'before B');
    assert.equal(fixtureB.changes().length, 0);
});

test('TinyMCE initialization captures one consistent content snapshot', async () => {
    const events = eventBus();
    const sharedEvents = sharedEventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events, sharedEvents});
    await fixture.mount();
    let reads = 0;
    const editor = {
        id: pageBuilder.child.id + '-editor',
        getContent: () => {
            reads++;
            return reads === 1 ? 'first' : 'second';
        }
    };
    pageBuilder.child.preview = {
        wysiwyg: {
            getAdapter: () => editor,
            dataStore: pageBuilder.child.dataStore,
            fieldName: 'content'
        }
    };
    await fixture.fireShared('wysiwygEditorInitialized', {target: editor});
    assert.equal(reads, 1);
});

test('raw TinyMCE initialization and adapter identity save a real editor change', async () => {
    const events = eventBus();
    const sharedEvents = sharedEventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events, sharedEvents});
    const editor = await fixture.mount();
    const raw = {
        id: pageBuilder.child.id + '-editor',
        content: 'before',
        getContent() { return this.content; }
    };
    const adapter = {
        id: raw.id,
        getContent: () => raw.getContent(),
        getId: () => raw.id,
        get: () => raw
    };
    const state = {saveCount: 0, cancelCount: 0};
    const wrapper = {
        fieldName: 'content',
        dataStore: pageBuilder.child.dataStore,
        getAdapter: () => adapter,
        saveContentFromWysiwygToDataStore: () => {
            state.saveCount++;
            pageBuilder.child.dataStore.set('content', raw.getContent());
        },
        saveContentDebounce: {cancel: () => { state.cancelCount++; }}
    };
    pageBuilder.child.preview = {wysiwyg: wrapper};
    await fixture.fireShared('wysiwygEditorInitialized', raw);
    raw.content = 'edited';
    await fixture.fireShared('tinymceChange', {target: raw});
    wrapper.saveContentFromWysiwygToDataStore();
    await render(fixture, pageBuilder, 'edited');
    await editor.flush();
    assert.equal(fixture.stored(), 'edited');
});

test('raw initialization before wrapper assignment keeps a clean data-store baseline', async () => {
    const events = eventBus();
    const sharedEvents = sharedEventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    pageBuilder.child.dataStore.set('content', 'before');
    const fixture = harness('before', {pageBuilder, events, sharedEvents});
    const editor = await fixture.mount();
    const raw = {
        id: pageBuilder.child.id + '-editor',
        content: 'before',
        getContent() { return this.content; }
    };
    await fixture.fireShared('wysiwygEditorInitialized', raw);
    const state = {saveCount: 0, cancelCount: 0};
    pageBuilder.child.preview = {
        wysiwyg: {
            fieldName: 'content',
            dataStore: pageBuilder.child.dataStore,
            getAdapter: () => raw,
            saveContentFromWysiwygToDataStore: () => {
                state.saveCount++;
                pageBuilder.child.dataStore.set('content', raw.getContent());
            },
            saveContentDebounce: {cancel: () => { state.cancelCount++; }}
        }
    };
    await fixture.fireShared('tinymceChange', {target: raw});
    await editor.flush();
    assert.equal(state.saveCount, 0);
    assert.equal(fixture.changes().length, 0);
});

test('banner initialization before wrapper assignment uses the message baseline', async () => {
    const events = eventBus();
    const sharedEvents = sharedEventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    pageBuilder.child.dataStore.set('message', 'before');
    const fixture = harness('before', {pageBuilder, events, sharedEvents});
    const editor = await fixture.mount();
    const raw = {
        id: pageBuilder.child.id + '-editor',
        content: 'before',
        getContent() { return this.content; }
    };
    await fixture.fireShared('wysiwygEditorInitialized', raw);
    const state = {saveCount: 0, cancelCount: 0};
    pageBuilder.child.preview = {
        wysiwyg: {
            fieldName: 'message',
            dataStore: pageBuilder.child.dataStore,
            getAdapter: () => raw,
            saveContentFromWysiwygToDataStore: () => {
                state.saveCount++;
                pageBuilder.child.dataStore.set('message', raw.getContent());
            },
            saveContentDebounce: {cancel: () => { state.cancelCount++; }}
        }
    };
    await fixture.fireShared('tinymceChange', {target: raw});
    await editor.flush();
    assert.equal(state.saveCount, 0);
    assert.equal(fixture.changes().length, 0);
});

test('quick TinyMCE type-blur-save forces one write before capturing rendering locks', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.type('edited after blur');
    await fixture.trigger('stage:interactionStop');
    let release;
    tiny.wysiwyg.saveContentFromWysiwygToDataStore = () => {
        tiny.state.saveCount++;
        pageBuilder.child.dataStore.set('content', tiny.editor.getContent());
        const lock = deferred();
        release = lock.resolve;
        pageBuilder.stage.renderingLocks.push(lock.promise);
        fixture.component().value('edited after blur');
    };
    let completed = false;
    const saving = editor.flush().then(() => { completed = true; });
    await Promise.resolve();
    await Promise.resolve();
    assert.equal(tiny.state.saveCount, 1);
    assert.equal(completed, false);
    release();
    await saving;
    assert.equal(fixture.stored(), 'edited after blur');
    assert.equal(tiny.state.cancelCount, 1);
});

test('a keystroke event targeting the editable element is the intent of its own editor', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.typeKey('edited by keys');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'edited by keys');
    await editor.flush();
    assert.equal(fixture.stored(), 'edited by keys');
});

test('a keystroke event targeting an unrelated element does not approve a data change', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.typeKey('edited by keys', {nodeType: 1, id: tiny.editor.id});
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'edited by keys');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('natural TinyMCE debounce saves without a duplicate forced write', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.type('natural edit');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'natural edit');
    await editor.flush();
    assert.equal(fixture.stored(), 'natural edit');
    assert.equal(tiny.state.saveCount, 1);
    assert.equal(tiny.state.cancelCount, 1);
});

test('overlapping natural TinyMCE writes save both editors', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const other = createContentType('other_child', pageBuilder.id, events);
    pageBuilder.rootContainer.addChild(other);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tinyA = attachTinyMCE(fixture, pageBuilder, pageBuilder.child, 'before');
    const tinyB = attachTinyMCE(fixture, pageBuilder, other, 'before');
    await editor.flush();
    tinyA.type('A edit');
    tinyB.type('B edit');
    tinyA.naturalSave();
    tinyB.naturalSave();
    await render(fixture, pageBuilder, 'A + B');
    await editor.flush();
    assert.equal(fixture.stored(), 'A + B');
    assert.equal(tinyA.state.saveCount, 1);
    assert.equal(tinyB.state.saveCount, 1);
});

test('overlapping pending TinyMCE editors flush independently', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const other = createContentType('other_child', pageBuilder.id, events);
    pageBuilder.rootContainer.addChild(other);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tinyA = attachTinyMCE(fixture, pageBuilder, pageBuilder.child, 'before');
    const tinyB = attachTinyMCE(fixture, pageBuilder, other, 'before');
    await editor.flush();
    tinyA.type('A edit');
    tinyB.type('B edit');
    tinyA.wysiwyg.saveContentFromWysiwygToDataStore = () => {
        tinyA.state.saveCount++;
        pageBuilder.child.dataStore.set('content', 'A edit');
        fixture.component().value('A + B');
    };
    tinyB.wysiwyg.saveContentFromWysiwygToDataStore = () => {
        tinyB.state.saveCount++;
        other.dataStore.set('content', 'B edit');
        fixture.component().value('A + B');
    };
    await editor.flush();
    assert.equal(fixture.stored(), 'A + B');
    assert.equal(tinyA.state.saveCount, 1);
    assert.equal(tinyB.state.saveCount, 1);
});

test('TinyMCE no-op input and undo to the exact baseline do not save', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.type('before');
    await editor.flush();
    assert.equal(fixture.changes().length, 0);
    tiny.type('edited');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'edited');
    tiny.type('before');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'before');
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
});

test('source edits before lazy Page Builder registration are saved', async () => {
    const events = eventBus();
    const fixture = harness('before', {events, config: pageBuilderConfig()});
    const editor = await fixture.mount();
    fixture.component().value('source edit');
    await editor.flush();
    assert.equal(fixture.stored(), 'source edit');
});

test('source input preserves the component original initialValue baseline', async () => {
    const events = eventBus();
    const fixture = harness('before', {events, config: pageBuilderConfig()});
    await fixture.mount();
    await fixture.fireInput('source edit');
    assert.equal(fixture.component().initialValue, 'before');
});

test('source input carried through lazy registration saves the latest value', async () => {
    const events = eventBus();
    const fixture = harness('before', {events, config: pageBuilderConfig()});
    const editor = await fixture.mount();
    fixture.component().value('source edit');
    await fixture.fireInput('source edit');
    const pageBuilder = createPageBuilder('stage_one', events);
    await fixture.fireClick();
    pageBuilder.initialValue = fixture.component().initialValue;
    fixture.component().pageBuilder = pageBuilder;
    await fixture.trigger('pagebuilder:register', {ns: fixture.name, instance: pageBuilder});
    await render(fixture, pageBuilder, 'source edit');
    await editor.flush();
    assert.equal(fixture.component().initialValue, 'before');
    assert.equal(pageBuilder.initialValue, 'source edit');
    assert.equal(fixture.stored(), 'source edit');
});

test('scoped source input after Page Builder initialization is saved', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    fixture.component().value('source edit');
    await fixture.fireInput();
    await editor.flush();
    assert.equal(fixture.stored(), 'source edit');
});

test('quick undo before its own render does not save the old edit', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.type('edited');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'edited');
    tiny.type('before');
    tiny.wysiwyg.saveContentFromWysiwygToDataStore = () => {
        tiny.state.saveCount++;
        pageBuilder.child.dataStore.set('content', tiny.editor.getContent());
        fixture.component().value(tiny.editor.getContent());
    };
    await editor.flush();
    assert.equal(fixture.stored(), 'before');
    assert.equal(fixture.changes().length, 0);
    assert.equal(tiny.state.saveCount, 2);
});

test('a TinyMCE write does not clear an earlier unclassified mutation', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    pageBuilder.child.dataStore.set('content', 'custom');
    await afterMutations();
    tiny.type('edited');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'custom + edited');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('a no-op TinyMCE intent does not approve a later custom mutation', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.type('before');
    pageBuilder.child.dataStore.set('content', 'custom');
    await afterMutations();
    await fixture.trigger('form:' + pageBuilder.child.id + ':saveAfter', {});
    await render(fixture, pageBuilder, 'custom');
    await assert.rejects(editor.flush(), /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('target-bearing TinyMCE events cannot confirm another editor', async () => {
    const events = eventBus();
    const sharedEvents = sharedEventBus();
    const pageBuilderA = createPageBuilder('stage_a', events);
    const pageBuilderB = createPageBuilder('stage_b', events);
    const fixtureA = harness('before A', {name: 'editor_a', pageBuilder: pageBuilderA, events, sharedEvents});
    const fixtureB = harness('before B', {name: 'editor_b', pageBuilder: pageBuilderB, events, sharedEvents});
    const editorA = await fixtureA.mount();
    const editorB = await fixtureB.mount();
    const tinyA = attachTinyMCE(fixtureA, pageBuilderA, pageBuilderA.child, 'before A');
    attachTinyMCE(fixtureB, pageBuilderB, pageBuilderB.child, 'before B');
    await editorA.flush();
    await editorB.flush();
    tinyA.type('edited A');
    pageBuilderB.child.dataStore.set('content', 'internal B');
    fixtureB.component().value('normalized B');
    await assert.rejects(editorB.flush(), /unclassified|blocked/);
    assert.equal(fixtureB.stored(), 'before B');
    tinyA.naturalSave();
    await render(fixtureA, pageBuilderA, 'edited A');
    await editorA.flush();
    assert.equal(fixtureA.stored(), 'edited A');
});

test('known internal synchronization rebases TinyMCE only after pending writes resolve', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    await editor.flush();
    tiny.type('edited');
    tiny.naturalSave();
    await render(fixture, pageBuilder, 'edited');
    await editor.flush();
    assert.equal(fixture.stored(), 'edited');
    events.on('stage:stage_one:viewportChangeAfter', () => {
        tiny.editor.content = 'normalized internal';
        pageBuilder.child.dataStore.set('content', 'normalized internal');
    });
    await fixture.trigger('stage:stage_one:viewportChangeAfter', {viewport: 'mobile', previousViewport: 'desktop'});
    await render(fixture, pageBuilder, 'normalized internal');
    await editor.flush();
    assert.equal(fixture.stored(), 'edited');
    const changes = fixture.changes().length;
    tiny.type('normalized internal');
    await editor.flush();
    assert.equal(fixture.changes().length, changes);
});

test('destroy detaches exact handlers, cancels owned debounces, and disposes subscriptions', async () => {
    const events = eventBus();
    const sharedEvents = sharedEventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const fixture = harness('before', {pageBuilder, events, sharedEvents});
    const editor = await fixture.mount();
    const tiny = attachTinyMCE(fixture, pageBuilder);
    tiny.type('pending');
    editor.destroy();
    assert.equal(tiny.state.cancelCount, 1);
    assert.equal(fixture.sharedHandlerCount(), 0);
    assert.equal(fixture.elementHandlerCount(), 0);
    assert.equal(fixture.listenerCount(), 0);
    assert.equal(pageBuilder.child.subscriptionCount(), 0);
    await editor.flush();
    assert.equal(fixture.changes().length, 0);
});

test('a mutation arriving during a lock wait is not cleared by a no-diff flush', async () => {
    const events = eventBus();
    const pageBuilder = createPageBuilder('stage_one', events);
    const other = createContentType('other_child', pageBuilder.id, events);
    pageBuilder.rootContainer.addChild(other);
    const fixture = harness('before', {pageBuilder, events});
    const editor = await fixture.mount();
    await editor.flush();
    const lock = deferred();
    pageBuilder.stage.renderingLocks.push(lock.promise);
    const saving = editor.flush();
    await Promise.resolve();
    other.dataStore.set('content', 'custom during wait');
    lock.resolve();
    await assert.rejects(saving, /unclassified|blocked/);
    assert.equal(fixture.stored(), 'before');
});

test('destroy cancels a pending flush before synchronization or validation', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    const lock = deferred();
    fixture.setProviderInstances([{stage: {renderingLocks: [lock.promise]}}]);
    let validations = 0;
    fixture.component().validate = () => {
        validations++;
        return {valid: true};
    };
    const saving = editor.flush();
    editor.destroy();
    lock.resolve();
    await saving;
    assert.equal(fixture.stored(), 'before');
    assert.equal(validations, 0);
});

test('plain editors do not depend on optional Page Builder modules', async () => {
    const fixture = harness('before');
    await fixture.mount();
    assert.equal(fixture.dependencies().includes('Magento_PageBuilder/js/events'), false);
    assert.equal(fixture.dependencies().includes('mage/adminhtml/events'), false);
});
