import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

function script(path) {
    return readFileSync(new URL(
        `../../view/adminhtml/templates/script/${path}.phtml`,
        import.meta.url
    ), 'utf8').match(/<script>([\s\S]+)<\/script>/)[1];
}

function grid(totalItems = 3) {
    const calls = [];
    const context = {
        LokiAdminPaginationComponentPartial: {},
        LokiAdminLimitComponentPartial: {},
        LokiAdminInlineEditComponentPartial: {},
        LokiAdminColumnsSelectorComponentPartial: {},
        LokiAdminViewSelectorComponentPartial: {},
        LokiAdminFiltersComponentPartial: {},
        LokiComponentType: {},
        LokiAdminFieldVisibilityComponentPartial: {},
        alert: message => calls.push({alert: message}),
        window: {confirm: () => true},
        document: {activeElement: null},
    };
    const methods = runInNewContext([
        script('component-partial/selected-component-partial'),
        script('component-partial/mass-actions-component-partial'),
        script('component-type/grid-component-type'),
        'LokiAdminGridComponentType',
    ].join('\n'), context);
    const component = {
        ...methods,
        totalItems,
        aclResource: 'Magento_Catalog::products',
        $el: {getAttribute: name => name === 'data-url' ? '/catalog/product/massStatus/status/2' : ''},
        $refs: {massActionForm: {dataset: {}, submit: () => calls.push({submitted: true})}},
        $root: {contains: () => false, querySelectorAll: () => []},
        $nextTick() {},
        post(data) {
            calls.push({
                data: JSON.parse(JSON.stringify(data)),
                selected: [...this.getSelectedIds()],
                excluded: [...this.getExcludedIds()],
                allSelected: this.isAllSelected(),
            });
        },
    };
    component.initSelectedIds();
    return {component, calls};
}

for (const update of [
    {filters: {status: '1'}},
    {filters: {}},
    {search: 'sku'},
    {search: ''},
    {clearFilters: true},
    {removeFilter: 'status'},
]) {
    for (const allMatching of [false, true]) {
        test(`matching-set change resets selection and paging: ${JSON.stringify(update)}, all=${allMatching}`, () => {
            const {component, calls} = grid();
            if (allMatching) {
                component.selectAll();
                component.excludedIds.add('2');
            } else {
                component.selectedIds.add('1');
            }
            component.submit(update);
            assert.deepEqual(calls, [{
                data: {...update, page: 1, aclResource: 'Magento_Catalog::products'},
                selected: [],
                excluded: [],
                allSelected: false,
            }]);
            assert.equal(component.hasSelection(), false);
        });
    }
}

for (const action of ['switch', 'delete']) {
    test(`bookmark ${action} clears selection without overriding bookmark paging`, () => {
        const {component, calls} = grid();
        component.selectAll();
        component.excludedIds.add('2');
        const update = {view: {action, identifier: 'saved-view'}};
        component.submit(update);
        assert.deepEqual(calls, [{
            data: {...update, aclResource: 'Magento_Catalog::products'},
            selected: [],
            excluded: [],
            allSelected: false,
        }]);
    });
}

for (const update of [
    {page: 2},
    {limit: 100},
    {sort: {sortBy: 'sku', sortDirection: 'ASC'}},
    {activeColumns: ['sku', 'name']},
    {view: {action: 'save', label: 'My view'}},
]) {
    test(`presentation-only change preserves selection: ${JSON.stringify(update)}`, () => {
        const {component, calls} = grid();
        component.selectAll();
        component.excludedIds.add('2');
        component.submit(update);
        assert.deepEqual(calls, [{
            data: {...update, aclResource: 'Magento_Catalog::products'},
            selected: [],
            excluded: ['2'],
            allSelected: true,
        }]);
    });
}

test('all-matching mass actions are blocked when every matching row is excluded', () => {
    const {component, calls} = grid(2);
    component.selectAll();
    component.excludedIds.add('1');
    component.excludedIds.add('2');
    component.massAction({});
    assert.deepEqual(calls, [{alert: 'Please select some items first'}]);
});

test('selection availability agrees with remaining matching rows for every subset', () => {
    for (let total = 0; total <= 6; total++) {
        for (let mask = 0; mask < 2 ** total; mask++) {
            const {component} = grid(total);
            component.selectAll();
            let excluded = 0;
            for (let index = 0; index < total; index++) {
                if (mask & (1 << index)) {
                    component.excludedIds.add(String(index + 1));
                    excluded++;
                }
            }
            assert.equal(component.getSelectedIdCount(), total - excluded);
            assert.equal(component.hasSelection(), total > excluded);
        }
    }
});

test('explicit selection is preserved across pages and can submit native mass actions', () => {
    const {component, calls} = grid();
    component.selectedIds.add('1');
    component.submit({page: 2});
    assert.deepEqual(calls[0].selected, ['1']);
    component.massAction({});
    assert.deepEqual(calls[1], {submitted: true});
    assert.equal(component.$refs.massActionForm.action, '/catalog/product/massStatus/status/2');
});

test('selection and exclusions survive the component being initialized again after an AJAX refresh', () => {
    const {component} = grid(12);
    component.elementId = 'grid';
    component.initSelectedIds();
    component.selectAll();
    component.excludedIds.add('2');
    const refreshed = {...component, allSelected: false, selectedIds: null, excludedIds: null};
    refreshed.initSelectedIds();
    assert.equal(refreshed.isAllSelected(), true);
    assert.deepEqual([...refreshed.getExcludedIds()], ['2']);
    refreshed.deselectAll();
    const again = {...refreshed};
    again.initSelectedIds();
    assert.equal(again.hasSelection(), false);
});
