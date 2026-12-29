define(['uiLayout', 'uiRegistry', 'ko'], function (layout, registry, ko) {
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
                    value: options.value,
                    initialValue: options.value
                })]);
                registry.get(options.name, function (component) {
                    const subscription = component.value.subscribe(options.onChange);
                    ko.applyBindings(component, options.element);
                    ko.renderTemplate(component.template, component, {}, options.element);
                    resolve({
                        flush: function () {
                            const instances = provider.get('pageBuilderInstances') || [];
                            return Promise.all(instances.map(function (instance) {
                                const locks = instance.stage.renderingLocks;
                                return locks[locks.length - 1];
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
