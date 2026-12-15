const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

// Exécute le contrôleur réellement inclus dans la vue, sans dépendance de test supplémentaire.
const source = fs.readFileSync(path.join(__dirname, '../../resources/views/filament/pages/partials/document-navigation-state.blade.php'), 'utf8');

function navigator(extra = {}) {
    return vm.runInNewContext(`(${source})`, { Set, Map, CSS: { escape: value => value }, ...extra });
}

function card() {
    const attributes = new Set();
    return {
        attributes,
        toggleAttribute(name, enabled) { enabled ? attributes.add(name) : attributes.delete(name); },
        hasAttribute(name) { return attributes.has(name); },
    };
}

test('search matches tags and descriptions without case or accent sensitivity', () => {
    const state = navigator();
    state.items = [
        { key: 'a', tag: 'XV-101', sectionCode: 'valve', sectionLabel: 'Valves' },
        { key: 'b', tag: 'XV-102', sectionCode: 'valve', sectionLabel: 'Valves' },
        { key: 'c', tag: 'M-201', description: 'Moteur de sécurité', sectionCode: 'motor', sectionLabel: 'Moteurs' },
    ];
    const original = JSON.stringify(state.items);
    state.query = ' xv-10 ';
    assert.deepEqual(Array.from(state.matchingItems, item => item.key), ['a', 'b']);
    assert.equal(state.groups.length, 1);
    state.query = 'securite';
    assert.equal(state.matchingItems[0].key, 'c');
    state.query = 'absent';
    assert.equal(state.matchingItems.length, 0);
    state.query = '';
    assert.equal(state.matchingItems.length, 3);
    assert.equal(state.groups.length, 2);
    assert.equal(JSON.stringify(state.items), original);
});

test('filter hides only unmatched cards and sections, then restores them without rebuilding content', () => {
    const state = navigator();
    state.items = [
        { key: 'a', tag: 'XV-101', sectionCode: 'valve' },
        { key: 'b', tag: 'M-201', sectionCode: 'motor' },
    ];
    const cards = { a: card(), b: card() };
    const sections = { valve: card(), motor: card() };
    const lists = ['valve', 'motor'].map(code => ({ dataset: { documentEquipmentList: code }, closest: () => sections[code] }));
    state.root = { querySelector: selector => cards[selector.replace('#document-equipment-', '')], querySelectorAll: () => lists };
    state.activeKey = 'b';
    state.query = 'xv';
    state.filter();
    assert.equal(cards.a.hasAttribute('data-navigation-hidden'), false);
    assert.equal(cards.b.hasAttribute('data-navigation-hidden'), true);
    assert.equal(sections.motor.hasAttribute('data-navigation-hidden'), true);
    assert.equal(state.activeKey, 'b');
    state.query = '';
    state.filter();
    assert.equal(cards.b.hasAttribute('data-navigation-hidden'), false);
    assert.equal(sections.motor.hasAttribute('data-navigation-hidden'), false);
});

test('the revision filter, position and arrows use the same equipment list', () => {
    const state = navigator();
    state.items = [
        { key: 'a', tag: 'XV-101', status: 'added', sectionCode: 'valve' },
        { key: 'b', tag: 'XV-102', status: '', sectionCode: 'valve' },
        { key: 'c', tag: 'M-201', status: 'modified', sectionCode: 'motor' },
    ];
    state.changesOnly = true;
    state.activeKey = 'a';
    assert.equal(state.activePosition, 0);
    assert.equal(state.adjacentItem(1).key, 'c');
    assert.equal(state.adjacentItem(-1), undefined);
    state.query = 'M-201';
    assert.equal(state.adjacentItem(1).key, 'c');
    state.activeKey = 'c';
    assert.equal(state.activePosition, 0);
    assert.equal(state.adjacentItem(1), undefined);
    state.toggleGroup('motor');
    assert.equal(state.isGroupOpen('motor'), false);
    state.toggleGroup('motor');
    assert.equal(state.isGroupOpen('motor'), true);
});

test('locate reveals an active row hidden by search, change filter and a collapsed group', () => {
    const state = navigator();
    state.items = [{ key: 'a', tag: 'XV-101', status: '', sectionCode: 'valve' }];
    state.activeKey = 'a';
    state.query = 'nonmatching';
    state.changesOnly = true;
    state.toggleGroup('valve');
    let focused = false;
    const target = { offsetHeight: 40, getBoundingClientRect: () => ({ top: 300 }), focus: () => { focused = true; } };
    const list = { querySelector: () => target, clientHeight: 200, scrollTop: 0, getBoundingClientRect: () => ({ top: 0 }) };
    state.$nextTick = callback => callback();
    state.locate({ querySelector: () => list });
    assert.equal(state.query, '');
    assert.equal(state.changesOnly, false);
    assert.equal(state.isGroupOpen('valve'), true);
    assert.equal(list.scrollTop, 220);
    assert.equal(focused, true);
});

test('navigation expands the equipment and its section, scrolls and focuses without opening other cards', () => {
    const events = [];
    const section = { parentElement: null, matches: () => true, dispatchEvent: event => events.push(['section', event.type]) };
    const target = {
        parentElement: section,
        matches: () => true,
        dispatchEvent: event => events.push(['equipment', event.type]),
        scrollIntoView: options => events.push(['scroll', options.behavior]),
        setAttribute() {},
        focus: () => events.push(['focus']),
        classList: { add() {}, remove() {} },
    };
    const state = navigator({
        CustomEvent: class { constructor(type) { this.type = type; } },
        requestAnimationFrame: callback => callback(),
        matchMedia: () => ({ matches: true }),
        clearTimeout() {}, setTimeout() {},
    });
    state.root = { querySelector: () => target, querySelectorAll: () => [] };
    section.parentElement = state.root;
    state.$nextTick = callback => callback();
    state.$dispatch = () => {};
    state.navigate('a');
    assert.equal(state.activeKey, 'a');
    assert.deepEqual(events, [['equipment', 'expand'], ['section', 'expand'], ['scroll', 'instant'], ['focus']]);
});

test('initialization waits for child refs and observers are released when the page is destroyed', () => {
    let tick;
    let mutationDisconnected = false;
    let intersectionDisconnected = false;
    const state = navigator({
        MutationObserver: class { observe(root) { assert.ok(root); } disconnect() { mutationDisconnected = true; } },
        IntersectionObserver: class { observe() {} disconnect() { intersectionDisconnected = true; } },
        clearTimeout() {},
    });
    state.$watch = () => {};
    state.$nextTick = callback => { tick = callback; };
    state.$refs = {};
    state.init();
    assert.equal(state.root, null);
    state.$refs.structure = { querySelectorAll: () => [] };
    tick();
    state.destroy();
    assert.equal(mutationDisconnected, true);
    assert.equal(intersectionDisconnected, true);
});

test('the first visible equipment stays active when a later one enters the viewport', () => {
    let updateVisibility;
    const state = navigator({ IntersectionObserver: class {
        constructor(callback) { updateVisibility = callback; }
        observe() {}
    } });
    const first = { ...card(), id: 'document-equipment-a', getBoundingClientRect: () => ({ top: 100 }) };
    const second = { ...card(), id: 'document-equipment-b', getBoundingClientRect: () => ({ top: 500 }) };
    state.observeVisible();
    updateVisibility([{ target: first, isIntersecting: true }]);
    updateVisibility([{ target: second, isIntersecting: true }]);
    assert.equal(state.activeKey, 'a');
    updateVisibility([{ target: first, isIntersecting: false }]);
    assert.equal(state.activeKey, 'b');
});

test('synchronization follows equipment additions, tag edits and deletions while a filter is active', () => {
    const state = navigator({ IntersectionObserver: class { observe() {} disconnect() {} } });
    const section = card();
    const list = { dataset: { documentEquipmentList: 'valve', documentSectionLabel: 'Valves' }, closest: () => section };
    function marker(key, tag) {
        const item = { ...card(), classList: { add() {} }, querySelector: () => null };
        return {
            dataset: { documentEquipment: key, tag, description: 'Valve' },
            item,
            closest: selector => selector.includes('equipment-list') ? list : item,
        };
    }
    let markers = [marker('a', 'XV-101')];
    state.root = {
        querySelectorAll: selector => selector === '[data-document-equipment]' ? markers : [list],
        querySelector: selector => markers.find(entry => '#' + entry.item.id === selector)?.item,
    };
    state.query = 'xv';
    state.sync();
    assert.equal(state.matchingItems.length, 1);
    // Les deux états coexistent et se mettent à jour après une réponse serveur.
    markers[0].dataset.commentsOpen = '2';
    markers[0].dataset.commentsResolved = '1';
    markers[0].item.querySelector = () => ({});
    state.sync();
    assert.equal(state.items[0].openComments, 2);
    assert.equal(state.items[0].resolvedComments, 1);
    assert.equal(state.items[0].status, 'modified');
    markers.push(marker('b', 'XV-102'));
    state.sync();
    assert.equal(state.matchingItems.length, 2);
    markers[1].dataset.tag = 'M-201';
    state.sync();
    assert.equal(state.matchingItems.length, 1);
    assert.equal(markers[1].item.hasAttribute('data-navigation-hidden'), true);
    markers = [];
    state.sync();
    assert.equal(state.items.length, 0);
    assert.equal(section.hasAttribute('data-navigation-hidden'), true);
});
