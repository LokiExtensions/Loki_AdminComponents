define(['uiLayout', 'uiRegistry', 'ko', 'Magento_Ui/js/lib/knockout/bootstrap'], function (layout, registry, ko) {
    'use strict';

    return function (options) {
        const providerName = options.name + '_provider';
        layout([{
            name: providerName,
            component: 'Magento_Ui/js/form/provider',
            data: {content: options.value}
        }]);

        return new Promise(function (resolve) {
            registry.get(providerName, function (provider) {
                layout([Object.assign({}, options.config, {
                    name: options.name,
                    ns: options.name,
                    provider: providerName,
                    dataScope: 'content',
                    value: options.value
                })]);
                registry.get(options.name, function (component) {
                    const subscription = component.value.subscribe(options.onChange);
                    options.element.innerHTML = '<div data-bind="scope: \'' + options.name + '\'">' +
                        '<!-- ko template: getTemplate() --><!-- /ko --></div>';
                    ko.applyBindings({}, options.element.firstChild);
                    resolve({
                        flush: function () {
                            const instances = provider.get('pageBuilderInstances') || [];
                            return Promise.all(instances.map(function (instance) {
                                const locks = instance.stage && instance.stage.renderingLocks;
                                return locks && locks[locks.length - 1];
                            })).then(function () {
                                options.onChange(component.value());
                                if (!component.validate().valid) {
                                    throw new Error('Native editor validation failed.');
                                }
                            });
                        },
                        destroy: function () {
                            subscription.dispose();
                            ko.cleanNode(options.element);
                            component.destroy();
                            provider.destroy();
                            registry.remove(options.name);
                            registry.remove(providerName);
                        }
                    });
                });
            });
        });
    };
});
