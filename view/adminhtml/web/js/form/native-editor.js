define(['uiLayout', 'uiRegistry', 'ko', 'Magento_Ui/js/lib/knockout/bootstrap'], function (layout, registry, ko) {
    'use strict';

    return function (options) {
        const providerName = options.name + '_provider';
        layout([{
            name: providerName,
            component: 'Magento_Ui/js/form/provider',
            data: {content: options.value}
        }]);

        return new Promise(function (resolve, reject) {
            registry.get(providerName, function (provider) {
                layout([Object.assign({}, options.config, {
                    name: options.name,
                    ns: options.name,
                    provider: providerName,
                    dataScope: 'content',
                    value: options.value
                })]);
                registry.get(options.name, function (component) {
                    const pageBuilderConfig = options.config.wysiwygConfigData || {};
                    const configuredModule = [options.config.component, options.config.elementTmpl]
                        .map(function (path) {
                            return String(path || '').split('/')[0];
                        })
                        .filter(function (moduleName) {
                            return /^[A-Za-z0-9]+_PageBuilder$/.test(moduleName);
                        })[0] || '';
                    const usesPageBuilder = configuredModule !== ''
                        && (/\/wysiwyg$/.test(String(options.config.component || ''))
                            || pageBuilderConfig.pagebuilder_button === true
                            || !!component.pageBuilder);
                    const eventNamespace = options.name + '_bridge';
                    const contentTypes = new Map();
                    const editorContentTypes = new Map();
                    const editors = new Map();
                    const childSubscriptions = [];
                    const sharedHandlers = [];
                    let subscription = null;
                    let hasPlainChanges = false;
                    let destroyed = false;
                    let pageBuilderEvents = null;
                    let sharedEvents = null;
                    let pageBuilder = null;
                    const originalInitialValue = component.initialValue;
                    let cleanRenderValue = options.value;
                    let pendingSourceValue = null;
                    let mutationSequence = 0;
                    let authorIntent = false;
                    let authorConfirmed = false;
                    let knownInternalSync = false;
                    let knownInternalSyncVersion = 0;
                    let ambiguous = false;

                    const ambiguousError = function () {
                        return new Error('Native editor content has unclassified changes; save blocked to prevent data loss.');
                    };
                    const clearChangeState = function () {
                        authorIntent = false;
                        authorConfirmed = false;
                        knownInternalSync = false;
                        knownInternalSyncVersion = 0;
                        ambiguous = false;
                        contentTypes.forEach(function (record) {
                            record.intentPending = false;
                            record.confirmedVersion = 0;
                            record.mutationVersion = 0;
                            record.unclassified = false;
                        });
                    };
                    const hasUnclassifiedChanges = function () {
                        let found = false;
                        contentTypes.forEach(function (record) {
                            if (record.unclassified) {
                                found = true;
                            }
                        });
                        return found;
                    };
                    const afterMutations = function () {
                        return Promise.resolve().then(function () {
                            return new Promise(function (resolve) {
                                setTimeout(resolve, 0);
                            });
                        });
                    };
                    const markMutation = function (record) {
                        const intent = record.intentPending;
                        const version = ++mutationSequence;
                        record.intentPending = false;
                        record.mutationVersion = version;
                        afterMutations().then(function () {
                            if (destroyed || record.unclassified || intent || record.confirmedVersion >= version) {
                                return;
                            }
                            if (knownInternalSync && (knownInternalSyncVersion === Infinity
                                || knownInternalSyncVersion >= version)) {
                                return;
                            }
                            record.unclassified = true;
                        });
                    };
                    const getWrapper = function (record) {
                        const preview = record.contentType.preview;
                        const wrapper = preview && preview.wysiwyg;
                        if (!wrapper || typeof wrapper.getAdapter !== 'function') {
                            return null;
                        }
                        const adapter = wrapper.getAdapter();
                        return adapter === record.editor || (adapter && adapter.id === record.editor.id) ? wrapper : null;
                    };
                    const getDataStoreValue = function (record) {
                        const wrapper = getWrapper(record);
                        return wrapper && wrapper.fieldName && wrapper.dataStore && typeof wrapper.dataStore.get === 'function'
                            ? wrapper.dataStore.get(wrapper.fieldName)
                            : undefined;
                    };
                    const refreshDataStoreBaseline = function (record) {
                        const wrapper = getWrapper(record);
                        if (!wrapper || !wrapper.fieldName || !wrapper.dataStore || typeof wrapper.dataStore.get !== 'function') {
                            record.dataStoreBaselineReady = false;
                            return false;
                        }
                        record.dataStoreBaseline = wrapper.dataStore.get(wrapper.fieldName);
                        record.cleanDataStoreValue = record.dataStoreBaseline;
                        record.dataStoreBaselineReady = true;
                        return true;
                    };
                    const ensureDataStoreBaseline = function (record) {
                        return record.dataStoreBaselineReady || refreshDataStoreBaseline(record);
                    };
                    const hasPendingChanges = function (record, current) {
                        return current !== record.baseline || (record.dataStoreBaselineReady
                            && getDataStoreValue(record) !== record.cleanDataStoreValue);
                    };
                    const registerEditor = function (editor, contentTypeRecord) {
                        if (destroyed || !editor || !editor.id || typeof editor.getContent !== 'function'
                            || !contentTypeRecord || contentTypeRecord.pageBuilder !== pageBuilder) {
                            return;
                        }
                        const existing = editors.get(editor.id);
                        if (existing && existing.editor === editor) {
                            return;
                        }
                        const content = editor.getContent();
                        const record = {
                            contentType: contentTypeRecord.contentType,
                            pageBuilder: pageBuilder,
                            editor: editor,
                            baseline: content,
                            observedContent: content,
                            dataStoreBaseline: undefined,
                            cleanDataStoreValue: undefined,
                            dataStoreBaselineReady: false,
                            intent: false,
                            pending: false,
                            writeObserved: false
                        };
                        refreshDataStoreBaseline(record);
                        editors.set(editor.id, record);
                    };
                    const registerPreviewEditor = function (record) {
                        const preview = record.contentType.preview;
                        const wrapper = preview && preview.wysiwyg;
                        if (wrapper && typeof wrapper.getAdapter === 'function') {
                            const adapter = wrapper.getAdapter();
                            const editor = adapter && typeof adapter.get === 'function' && typeof adapter.getId === 'function'
                                ? adapter.get(adapter.getId())
                                : adapter;
                            registerEditor(editor, record);
                        }
                    };
                    const confirmCommit = function (record, cascade) {
                        if (destroyed || !record || record.pageBuilder !== pageBuilder
                            || contentTypes.get(record.contentType) !== record) {
                            return;
                        }
                        record.confirmedVersion = mutationSequence;
                        if (cascade && record.contentType.parentContentType) {
                            const parentRecord = contentTypes.get(record.contentType.parentContentType);
                            if (parentRecord && parentRecord.mutationVersion > parentRecord.confirmedVersion) {
                                confirmCommit(parentRecord, true);
                            }
                        }
                        if (cascade && typeof record.contentType.getChildren === 'function') {
                            record.contentType.getChildren()().forEach(function (child) {
                                const childRecord = contentTypes.get(child);
                                if (childRecord && childRecord.mutationVersion > childRecord.confirmedVersion) {
                                    confirmCommit(childRecord, true);
                                }
                            });
                        }
                        authorIntent = true;
                        authorConfirmed = true;
                    };
                    const trackContentType = function (contentType, owner) {
                        if (destroyed || !contentType || !owner || owner !== pageBuilder
                            || (contentType.stageId && contentType.stageId !== owner.id)) {
                            return;
                        }
                        let record = contentTypes.get(contentType);
                        if (!record) {
                            record = {
                                contentType: contentType,
                                pageBuilder: owner,
                                intentPending: false,
                                confirmedVersion: 0,
                                mutationVersion: 0,
                                unclassified: false,
                                dataTracked: false
                            };
                            contentTypes.set(contentType, record);
                            editorContentTypes.set(contentType.id + '-editor', record);
                            pageBuilderEvents.on('form:' + contentType.id + ':saveAfter', function () {
                                confirmCommit(record, true);
                            }, eventNamespace);
                            if (contentType.config && contentType.config.name) {
                                pageBuilderEvents.on(contentType.config.name + ':dropAfter', onStructuralCommit, eventNamespace);
                                pageBuilderEvents.on(contentType.config.name + ':mountAfter', function (args) {
                                    if (knownInternalSync) {
                                        return;
                                    }
                                    setTimeout(function () {
                                        if (!destroyed && !knownInternalSync) {
                                            onStructuralCommit(args);
                                        }
                                    }, 0);
                                }, eventNamespace);
                            }
                        }
                        if (contentType.dataStore && typeof contentType.dataStore.subscribe === 'function' && !record.dataTracked) {
                            record.dataTracked = true;
                            contentType.dataStore.subscribe(function () {
                                if (!destroyed) {
                                    markMutation(record);
                                }
                            });
                        }
                        registerPreviewEditor(record);
                        if (typeof contentType.getChildren === 'function') {
                            const children = contentType.getChildren();
                            if (!record.childrenSubscription) {
                                record.childrenSubscription = children.subscribe(function (items) {
                                    if (destroyed) {
                                        return;
                                    }
                                    markMutation(record);
                                    items.forEach(function (item) {
                                        trackContentType(item, owner);
                                    });
                                });
                                childSubscriptions.push(record.childrenSubscription);
                            }
                            children().forEach(function (item) {
                                trackContentType(item, owner);
                            });
                        }
                    };
                    const trackStage = function (stage, owner) {
                        if (destroyed || !stage || stage !== owner.stage || stage.id !== owner.id || !stage.rootContainer) {
                            return;
                        }
                        trackContentType(stage.rootContainer, owner);
                    };
                    const onRender = function (instance, args) {
                        afterMutations().then(function () {
                            if (destroyed || instance !== pageBuilder || !args
                                || !Object.prototype.hasOwnProperty.call(args, 'value')
                                || ambiguous || authorIntent || authorConfirmed) {
                                return;
                            }
                            if (knownInternalSync) {
                                cleanRenderValue = args.value;
                                knownInternalSync = false;
                                knownInternalSyncVersion = 0;
                                return;
                            }
                            if (args.value !== cleanRenderValue) {
                                ambiguous = true;
                            }
                        });
                    };
                    const trackPageBuilder = function (instance) {
                        if (destroyed || !instance || pageBuilder === instance
                            || (pageBuilder && pageBuilder !== instance)
                            || (component.pageBuilder && component.pageBuilder !== instance)) {
                            return;
                        }
                        if (pendingSourceValue !== null) {
                            const initializedValue = instance.initialValue;
                            instance.initialValue = pendingSourceValue;
                            component.initialValue = originalInitialValue;
                            if (initializedValue !== pendingSourceValue) {
                                ambiguous = true;
                            }
                            if (!ambiguous && pendingSourceValue !== cleanRenderValue) {
                                cleanRenderValue = pendingSourceValue;
                                options.onChange(cleanRenderValue);
                            }
                            pendingSourceValue = null;
                            authorIntent = false;
                            authorConfirmed = false;
                        }
                        pageBuilder = instance;
                        knownInternalSync = true;
                        knownInternalSyncVersion = Infinity;
                        pageBuilderEvents.on('stage:' + instance.id + ':readyAfter', function (args) {
                            if (destroyed || !args || args.stage !== instance.stage || args.stage.id !== instance.id) {
                                return;
                            }
                            knownInternalSync = true;
                            knownInternalSyncVersion = Infinity;
                            trackStage(args.stage, instance);
                        }, eventNamespace);
                        pageBuilderEvents.on('stage:' + instance.id + ':masterFormatRenderAfter', function (args) {
                            onRender(instance, args);
                        }, eventNamespace);
                        pageBuilderEvents.on('stage:' + instance.id + ':viewportChangeAfter', function () {
                            if (!destroyed && instance === pageBuilder) {
                                knownInternalSync = true;
                                knownInternalSyncVersion = Infinity;
                                Promise.resolve().then(function () {
                                    if (!destroyed && knownInternalSync) {
                                        knownInternalSyncVersion = mutationSequence;
                                    }
                                });
                            }
                        }, eventNamespace);
                        if (instance.stage) {
                            trackStage(instance.stage, instance);
                        }
                    };
                    const onRegister = function (args) {
                        if (destroyed || !args || args.ns !== component.ns
                            || (component.pageBuilder && args.instance !== component.pageBuilder)) {
                            return;
                        }
                        trackPageBuilder(args.instance);
                    };
                    const onCreateAfter = function (args) {
                        if (destroyed || !args || !args.contentType || !pageBuilder
                            || args.contentType.stageId !== pageBuilder.id) {
                            return;
                        }
                        trackContentType(args.contentType, pageBuilder);
                    };
                    const onStageUpdate = function (args) {
                        if (destroyed || !args || !pageBuilder || args.stageId !== pageBuilder.id) {
                            return;
                        }
                        editors.forEach(function (record) {
                            if (record.pageBuilder !== pageBuilder || !record.pending || record.writeObserved) {
                                return;
                            }
                            const value = getDataStoreValue(record);
                            if (value !== record.dataStoreBaseline) {
                                record.writeObserved = true;
                                record.observedContent = record.editor.getContent();
                                record.dataStoreBaseline = value;
                                authorConfirmed = true;
                            }
                        });
                    };
                    const onStructuralCommit = function (args) {
                        if (destroyed || !args || !pageBuilder) {
                            return;
                        }
                        const related = [];
                        [
                            args.contentType,
                            args.originalContentType,
                            args.duplicateContentType,
                            args.sourceParent,
                            args.targetParent,
                            args.columnGroup,
                            args.columnLine
                        ].filter(Boolean).forEach(function (contentType) {
                            related.push(contentType);
                            if (contentType.parentContentType) {
                                related.push(contentType.parentContentType);
                            }
                        });
                        const idRecord = args.id ? editorContentTypes.get(args.id + '-editor') : null;
                        if (idRecord) {
                            related.push(idRecord.contentType);
                            if (idRecord.contentType.parentContentType) {
                                related.push(idRecord.contentType.parentContentType);
                            }
                        }
                        const records = related.map(function (contentType) {
                            return contentTypes.get(contentType);
                        }).filter(Boolean);
                        if (!records.length || records.some(function (record) {
                            return record.pageBuilder !== pageBuilder;
                        }) || (args.stageId && args.stageId !== pageBuilder.id)) {
                            return;
                        }
                        records.forEach(function (record) {
                            confirmCommit(record, false);
                        });
                    };
                    const onEditorInitialized = function (args) {
                        const editor = args && typeof args.getContent === 'function' ? args : args && args.target;
                        if (destroyed || !editor || !editor.id) {
                            return;
                        }
                        const record = editorContentTypes.get(editor.id);
                        if (record && record.pageBuilder === pageBuilder) {
                            registerEditor(editor, record);
                        }
                    };
                    const ownsIntentTarget = function (record, target) {
                        if (record.editor === target) {
                            return true;
                        }
                        const isElement = target && target.nodeType === 1;
                        return !!isElement && ((typeof record.editor.getBody === 'function' && record.editor.getBody() === target)
                            || (typeof record.editor.getElement === 'function' && record.editor.getElement() === target));
                    };
                    const onTinyMCEIntent = function (args) {
                        let editor = args && args.target;
                        if (destroyed || !editor || !editor.id) {
                            return;
                        }
                        const record = editors.get(editor.id);
                        if (!record) {
                            const contentTypeRecord = editorContentTypes.get(editor.id);
                            if (contentTypeRecord && contentTypeRecord.pageBuilder === pageBuilder) {
                                ambiguous = true;
                            }
                            return;
                        }
                        if (record.pageBuilder !== pageBuilder || !ownsIntentTarget(record, editor)) {
                            return;
                        }
                        const wrapper = getWrapper(record);
                        if (!wrapper || !ensureDataStoreBaseline(record)) {
                            ambiguous = true;
                            return;
                        }
                        editor = record.editor;
                        const current = editor.getContent();
                        record.intent = true;
                        record.pending = hasPendingChanges(record, current);
                        if (current !== record.observedContent) {
                            record.writeObserved = false;
                        }
                        if (record.pending) {
                            const contentTypeRecord = contentTypes.get(record.contentType);
                            if (contentTypeRecord) {
                                contentTypeRecord.intentPending = true;
                            }
                            authorIntent = true;
                        }
                    };
                    const attachSharedHandler = function (name, handler) {
                        sharedEvents.attachEventHandler(name, handler);
                        sharedHandlers.push({name: name, handler: handler});
                    };
                    const flushPendingEditors = function () {
                        editors.forEach(function (record) {
                            if (destroyed || record.pageBuilder !== pageBuilder || !record.intent) {
                                return;
                            }
                            const wrapper = getWrapper(record);
                            if (!wrapper || !ensureDataStoreBaseline(record)) {
                                throw ambiguousError();
                            }
                            const current = record.editor.getContent();
                            record.pending = hasPendingChanges(record, current);
                            if (record.pending && !record.writeObserved) {
                                if (typeof wrapper.saveContentFromWysiwygToDataStore !== 'function') {
                                    throw ambiguousError();
                                }
                                wrapper.saveContentFromWysiwygToDataStore();
                                if (!record.writeObserved) {
                                    throw ambiguousError();
                                }
                                record.observedContent = current;
                                record.dataStoreBaseline = getDataStoreValue(record);
                                authorConfirmed = true;
                            }
                            if (wrapper.saveContentDebounce && typeof wrapper.saveContentDebounce.cancel === 'function') {
                                wrapper.saveContentDebounce.cancel();
                            }
                        });
                    };
                    const readSource = function () {
                        if (usesPageBuilder && pageBuilder) {
                            return;
                        }
                        // Core Magento can write the textarea without the field noticing, when jQuery is loaded twice
                        const source = options.element.querySelector('textarea');
                        if (source && source.offsetParent !== null
                            && source.value !== String(component.value() || '').replace(/\r\n?/g, '\n')) {
                            pendingSourceValue = null;
                            component.value(source.value);
                        }
                    };
                    const rebaseEditors = function () {
                        editors.forEach(function (record) {
                            if (record.pageBuilder !== pageBuilder) {
                                return;
                            }
                            record.baseline = record.editor.getContent();
                            record.observedContent = record.baseline;
                            record.dataStoreBaseline = undefined;
                            record.cleanDataStoreValue = undefined;
                            record.dataStoreBaselineReady = false;
                            refreshDataStoreBaseline(record);
                            record.intent = false;
                            record.pending = false;
                            record.writeObserved = false;
                        });
                    };
                    const onDomInput = function (args) {
                        if (destroyed || !usesPageBuilder) {
                            return;
                        }
                        if (!pageBuilder) {
                            pendingSourceValue = args && args.target && typeof args.target.value === 'string'
                                ? args.target.value
                                : component.value();
                            authorIntent = true;
                            return;
                        }
                        authorIntent = true;
                        authorConfirmed = true;
                    };
                    const onPageBuilderClick = function (args) {
                        if (destroyed || pageBuilder || pendingSourceValue === null || !args || !args.target
                            || typeof args.target.closest !== 'function'
                            || !args.target.closest('[data-bind*="pageBuilderEditButtonClick"]')) {
                            return;
                        }
                        component.initialValue = pendingSourceValue;
                    };
                    const subscribe = function () {
                        if (destroyed || subscription) {
                            return;
                        }
                        subscription = component.value.subscribe(function () {
                            hasPlainChanges = true;
                            options.onChange(component.value());
                        });
                    };

                    let markWired;
                    let failWiring;
                    const wired = new Promise(function (wiredResolve, wiredReject) {
                        markWired = wiredResolve;
                        failWiring = wiredReject;
                    });
                    if (usesPageBuilder) {
                        require([configuredModule + '/js/events', 'mage/adminhtml/events'], function (events, eventsShared) {
                            if (destroyed) {
                                markWired();
                                return;
                            }
                            pageBuilderEvents = events;
                            sharedEvents = eventsShared;
                            pageBuilderEvents.on('pagebuilder:register', onRegister, eventNamespace);
                            pageBuilderEvents.on('contentType:createAfter', onCreateAfter, eventNamespace);
                            pageBuilderEvents.on('stage:updateAfter', onStageUpdate, eventNamespace);
                            [
                                'contentType:moveAfter',
                                'contentType:dropAfter',
                                'contentType:duplicateAfter',
                                'contentType:visibilityAfter',
                                'contentType:removeAfter'
                            ].forEach(function (name) {
                                pageBuilderEvents.on(name, onStructuralCommit, eventNamespace);
                            });
                            pageBuilderEvents.on('contentType:mountAfter', function (args) {
                                if (!knownInternalSync) {
                                    onStructuralCommit(args);
                                }
                            }, eventNamespace);
                            attachSharedHandler('wysiwygEditorInitialized', onEditorInitialized);
                            attachSharedHandler('tinymceChange', onTinyMCEIntent);
                            attachSharedHandler('tinymcePaste', onTinyMCEIntent);
                            attachSharedHandler('tinymceUndo', onTinyMCEIntent);
                            attachSharedHandler('tinymceExecCommand', onTinyMCEIntent);
                            if (component.pageBuilder) {
                                trackPageBuilder(component.pageBuilder);
                            }
                            markWired();
                        }, failWiring);
                    } else {
                        subscribe();
                        markWired();
                    }
                    options.element.innerHTML = '<div data-bind="scope: \'' + options.name + '\'">' +
                        '<!-- ko template: getTemplate() --><!-- /ko --></div>';
                    ko.applyBindings({}, options.element.firstChild);
                    if (usesPageBuilder && typeof options.element.addEventListener === 'function') {
                        options.element.addEventListener('input', onDomInput);
                        options.element.addEventListener('click', onPageBuilderClick, true);
                    }
                    const bridge = {
                        flush: function () {
                            if (destroyed) {
                                return Promise.resolve();
                            }
                            return Promise.resolve().then(function () {
                                if (destroyed) {
                                    return null;
                                }
                                if (usesPageBuilder && pageBuilder) {
                                    if (ambiguous || hasUnclassifiedChanges()) {
                                        throw ambiguousError();
                                    }
                                    flushPendingEditors();
                                }
                                const instances = (provider.get('pageBuilderInstances') || []).slice();
                                if (pageBuilder && instances.indexOf(pageBuilder) === -1) {
                                    instances.push(pageBuilder);
                                }
                                return Promise.all(instances.map(function (instance) {
                                    const locks = instance.stage && instance.stage.renderingLocks;
                                    return locks && locks[locks.length - 1];
                                })).then(afterMutations);
                            }).then(function () {
                                if (destroyed) {
                                    return;
                                }
                                if (usesPageBuilder && pageBuilder && (ambiguous || hasUnclassifiedChanges())) {
                                    throw ambiguousError();
                                }
                                readSource();
                                if (usesPageBuilder) {
                                    if (!pageBuilder) {
                                        if (component.pageBuilder) {
                                            throw ambiguousError();
                                        }
                                        const candidate = pendingSourceValue !== null ? pendingSourceValue : component.value();
                                        if (candidate !== cleanRenderValue) {
                                            options.onChange(candidate);
                                            cleanRenderValue = candidate;
                                        }
                                        pendingSourceValue = null;
                                        clearChangeState();
                                        if (!component.validate().valid) {
                                            throw new Error('Native editor validation failed.');
                                        }
                                        return;
                                    }
                                    const candidate = component.value();
                                    if (candidate === cleanRenderValue) {
                                        clearChangeState();
                                        rebaseEditors();
                                    } else if (ambiguous || hasUnclassifiedChanges()) {
                                        throw ambiguousError();
                                    } else if (authorConfirmed) {
                                        options.onChange(candidate);
                                        cleanRenderValue = candidate;
                                        clearChangeState();
                                        rebaseEditors();
                                    } else {
                                        throw ambiguousError();
                                    }
                                } else if (hasPlainChanges) {
                                    options.onChange(component.value());
                                }
                                if (!component.validate().valid) {
                                    throw new Error('Native editor validation failed.');
                                }
                            });
                        },
                        destroy: function () {
                            if (destroyed) {
                                return;
                            }
                            destroyed = true;
                            editors.forEach(function (record) {
                                const wrapper = getWrapper(record);
                                if (record.intent && wrapper && wrapper.saveContentDebounce
                                    && typeof wrapper.saveContentDebounce.cancel === 'function') {
                                    wrapper.saveContentDebounce.cancel();
                                }
                            });
                            if (pageBuilderEvents) {
                                pageBuilderEvents.off(eventNamespace);
                            }
                            if (sharedEvents) {
                                sharedHandlers.forEach(function (record) {
                                    sharedEvents.removeEventHandler(record.name, record.handler);
                                });
                            }
                            childSubscriptions.forEach(function (childSubscription) {
                                childSubscription.dispose();
                            });
                            if (subscription) {
                                subscription.dispose();
                            }
                            sharedHandlers.length = 0;
                            childSubscriptions.length = 0;
                            editors.clear();
                            editorContentTypes.clear();
                            contentTypes.clear();
                            if (usesPageBuilder && typeof options.element.removeEventListener === 'function') {
                                options.element.removeEventListener('input', onDomInput);
                                options.element.removeEventListener('click', onPageBuilderClick, true);
                            }
                            ko.cleanNode(options.element);
                            component.destroy();
                            provider.destroy();
                            registry.remove(options.name);
                            registry.remove(providerName);
                        }
                    };
                    wired.then(function () {
                        resolve(bridge);
                    }, function (error) {
                        bridge.destroy();
                        reject(error);
                    });
                });
            });
        });
    };
});
