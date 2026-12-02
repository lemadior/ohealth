const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const { test } = require('node:test');

const settlement = { id: 'settlement-id', name: 'Населений пункт', region: null, districtId: null, area: 'РІВНЕНСЬКА', settlementType: 'CITY' };

function districtForm(template, address = {}, lookup = async () => null) {
    const view = readFileSync(path.join(__dirname, '../../resources/views/components/forms', template), 'utf8');
    const parentExpression = view.match(/<div\s+x-data="([\s\S]*?)"\s+class=/)[1]
        .replace(/\{\{--[\s\S]*?--\}\}/g, '')
        .replace(/\{\{ \$readonly \? 'true' : 'false' \}\}/g, 'false');
    const calls = [];
    const wire = {
        entangle: () => address,
        call: (...args) => { calls.push(args); return lookup(...args); },
    };
    const parent = new Function('$wire', `return (${parentExpression});`)(wire);
    parent.$watch = () => {};
    parent.init();
    const childExpression = view.match(/x-data="(\{\s*showTo: false,\s*districtQuery: null,[\s\S]*?)"\s*>/)[1]
        .replace(/\{\{--[\s\S]*?--\}\}/g, '')
        .replace(/areas: @js\([^\n]+\),/, 'areas: [],');
    const child = new Function('$wire', `return (${childExpression});`)(wire);
    child.districts = [];
    const state = new Proxy(child, {
        get: (target, key, receiver) => Reflect.get(Object.hasOwn(target, key) ? target : parent, key, receiver),
        set: (target, key, value) => Reflect.set(Object.hasOwn(target, key) ? target : parent, key, value),
    });
    return { parent, state, calls };
}

for (const template of ['addresses-search.blade.php', 'addresses-reception.blade.php']) {
    test(`${template} allows a custom district after automatically selecting Kyiv`, async () => {
        const { parent, state, calls } = districtForm(template, { area: 'М.КИЇВ' });
        parent.setKyivSettlement();
        await state.updateDistrictQuery({ value: 'Шевченківський' });
        await state.finishDistrictQuery();
        assert.equal(parent.allowsCustomDistrict, true);
        assert.equal(parent.address.region, 'Шевченківський');
        parent.address.settlementId = '';
        assert.equal(parent.allowsCustomDistrict, true);
        assert.deepEqual(calls, []);
    });

    test(`${template} restores custom district mode for a saved Kyiv address`, async () => {
        const { parent, state, calls } = districtForm(template, {
            area: 'м.київ', region: 'Шевченківський', settlementId: 'adaa4abf-f530-461c-bcbf-a0ac210d955b',
        });
        await state.resolveDistrictMode();
        assert.equal(parent.allowsCustomDistrict, true);
        assert.deepEqual(calls, []);
    });

    test(`${template} keeps a custom district after selecting a settlement without a registry district`, async () => {
        const { parent, state, calls } = districtForm(template);
        await parent.selectSettlement(settlement);
        await state.updateDistrictQuery({ value: 'Довільний район' });
        await state.finishDistrictQuery();
        assert.equal(parent.address.region, 'Довільний район');
        assert.equal(parent.address.settlementId, settlement.id);
        assert.equal(parent.allowsCustomDistrict, true);
        parent.address.settlementId = '';
        assert.equal(parent.allowsCustomDistrict, true);
        assert.deepEqual(calls, []);
    });

    test(`${template} clears an unselected district query for a settlement with a registry district`, async () => {
        const { parent, state, calls } = districtForm(template);
        await parent.selectSettlement({ ...settlement, region: 'РІВНЕНСЬКИЙ', districtId: 'district-id' });
        await state.updateDistrictQuery({ value: 'Інший район' });
        await state.finishDistrictQuery();
        assert.equal(parent.address.region, '');
        assert.equal(parent.selectedDistrict, null);
        assert.equal(parent.allowsCustomDistrict, false);
        assert.deepEqual(calls, []);
    });

    test(`${template} preserves a district selected from the search results on blur`, async () => {
        const { parent, state } = districtForm(template);
        await parent.selectSettlement({ ...settlement, region: 'РІВНЕНСЬКИЙ', districtId: 'district-id' });
        await state.updateDistrictQuery({ value: 'Буч' });
        state.districtQuery = null;
        parent.selectDistrict({ id: 'new-district', name: 'БУЧАНСЬКИЙ', area: 'КИЇВСЬКА' });
        await state.finishDistrictQuery();
        assert.equal(parent.address.region, 'БУЧАНСЬКИЙ');
        assert.equal(parent.districtId, 'new-district');
        assert.equal(parent.allowsCustomDistrict, false);
        assert.equal(parent.address.settlementId, '');
    });

    test(`${template} restores manual district mode for an existing address with no district`, async () => {
        for (const region of [null, '', '-']) {
            const { parent, state, calls } = districtForm(template,
                { area: settlement.area, region, settlementId: settlement.id }, async () => settlement);
            await state.updateDistrictQuery({ value: 'Новий район' });
            await state.finishDistrictQuery();
            assert.equal(parent.address.region, 'Новий район');
            assert.equal(calls.length, 1);
        }
    });

    test(`${template} checks the registry even when a saved address has an empty district`, async () => {
        const { parent, state, calls } = districtForm(template,
            { area: settlement.area, region: null, settlementId: settlement.id },
            async () => ({ ...settlement, region: 'РІВНЕНСЬКИЙ' }));
        await state.resolveDistrictMode();
        await state.updateDistrictQuery({ value: 'Невибраний район' });
        await state.finishDistrictQuery();
        assert.equal(parent.address.region, '');
        assert.equal(parent.allowsCustomDistrict, false);
        assert.equal(calls.length, 1);
    });

    test(`${template} shares one pending details request while editing a saved custom district`, async () => {
        let resolve;
        const details = new Promise(complete => { resolve = complete; });
        const { parent, state, calls } = districtForm(template,
            { area: settlement.area, region: 'Збережений район', settlementId: settlement.id }, () => details);
        const focus = state.resolveDistrictMode();
        const input = state.updateDistrictQuery({ value: 'Змінений район' });
        const blur = state.finishDistrictQuery();
        assert.equal(calls.length, 1);
        resolve(settlement);
        await Promise.all([focus, input, blur]);
        assert.equal(parent.address.region, 'Змінений район');
        assert.equal(parent.address.settlementId, settlement.id);
        await state.resolveDistrictMode();
        assert.equal(calls.length, 1);
    });

    test(`${template} uses the registry district from details to require a selection`, async () => {
        const { parent, state, calls } = districtForm(template,
            { area: settlement.area, region: 'РІВНЕНСЬКИЙ', settlementId: settlement.id },
            async () => ({ ...settlement, region: 'РІВНЕНСЬКИЙ' }));
        await state.resolveDistrictMode();
        await state.updateDistrictQuery({ value: 'Невибраний район' });
        await state.finishDistrictQuery();
        assert.equal(parent.address.region, '');
        assert.equal(parent.allowsCustomDistrict, false);
        assert.equal(calls.length, 1);
    });

    test(`${template} ignores settlement details that arrive after selecting another settlement`, async () => {
        let resolve;
        const details = new Promise(complete => { resolve = complete; });
        const { parent, state } = districtForm(template,
            { area: settlement.area, region: 'Збережений район', settlementId: settlement.id }, () => details);
        const pending = state.resolveDistrictMode();
        await parent.selectSettlement({ ...settlement, id: 'other-settlement', region: 'РІВНЕНСЬКИЙ', districtId: 'district-id' });
        resolve(settlement);
        await pending;
        assert.equal(parent.selectedSettlement.id, 'other-settlement');
        assert.equal(parent.allowsCustomDistrict, false);
    });

    test(`${template} resets custom district mode when the area is cleared`, async () => {
        const { parent } = districtForm(template);
        await parent.selectSettlement(settlement);
        parent.clearArea();
        assert.equal(parent.allowsCustomDistrict, false);
        assert.equal(parent.address.settlementId, '');
    });
}
