import { test } from 'node:test';
import assert from 'node:assert/strict';
import { cardPosition, filterSets, isCommittable, isExternalChange, nextActiveIndex, parseQuery } from '../../assets/dist/iconstype.js';

const viewport = { width: 800, height: 600 };
const card = { width: 300, height: 200 };

test('parseQuery reads a plain search term', () => {
    assert.deepEqual(parseQuery(' arrow-right ', ['lucide']), { prefix: null, query: 'arrow right' });
});

test('parseQuery reads a known prefix and the name', () => {
    assert.deepEqual(parseQuery('lucide:house-plus', ['lucide']), { prefix: 'lucide', query: 'house plus' });
    assert.deepEqual(parseQuery('foo:house', ['lucide']), { prefix: null, query: 'house' });
});

test('isCommittable accepts a full icon name or an empty value only', () => {
    assert.equal(isCommittable('lucide:house'), true);
    assert.equal(isCommittable(''), true);
    assert.equal(isCommittable('house'), false);
    assert.equal(isCommittable('lucide:'), false);
});

test('nextActiveIndex moves through a grid of 4 columns', () => {
    assert.equal(nextActiveIndex('ArrowDown', -1, 10, 4), 0);
    assert.equal(nextActiveIndex('ArrowDown', 1, 10, 4), 5);
    assert.equal(nextActiveIndex('ArrowDown', 8, 10, 4), 8);
    assert.equal(nextActiveIndex('ArrowUp', 2, 10, 4), -1);
    assert.equal(nextActiveIndex('ArrowRight', 9, 10, 4), 9);
    assert.equal(nextActiveIndex('End', 0, 10, 4), 9);
    assert.equal(nextActiveIndex('ArrowLeft', -1, 10, 4), null);
    assert.equal(nextActiveIndex('ArrowDown', -1, 0, 4), null);
    assert.equal(nextActiveIndex('a', 3, 10, 4), null);
});

test('cardPosition opens below the field when there is room', () => {
    assert.deepEqual(cardPosition({ top: 100, bottom: 140, left: 50 }, card, viewport), { top: 144, left: 50 });
});

test('cardPosition flips above the field near the bottom of the viewport', () => {
    assert.deepEqual(cardPosition({ top: 500, bottom: 540, left: 50 }, card, viewport), { top: 296, left: 50 });
});

test('cardPosition stays inside the viewport', () => {
    assert.deepEqual(cardPosition({ top: 100, bottom: 140, left: 700 }, card, viewport), { top: 144, left: 496 });
    assert.deepEqual(cardPosition({ top: 10, bottom: 50, left: 0 }, { width: 300, height: 700 }, viewport), { top: 4, left: 4 });
});

test('isExternalChange accepts only a change dispatched by other code', () => {
    assert.equal(isExternalChange({ isTrusted: false }, false), true);
    assert.equal(isExternalChange({ isTrusted: true }, false), false);
    assert.equal(isExternalChange({ isTrusted: false }, true), false);
});

test('filterSets matches the name and the prefix, ignoring case and accents', () => {
    const sets = [
        { prefix: '', name: 'Tous' },
        { prefix: 'tabler', name: 'Tabler Icons' },
        { prefix: 'mdi', name: 'Material Design Icons' },
        { prefix: 'emojione', name: 'Émoji One' },
    ];
    const prefixes = (query) => filterSets(sets, query).map((set) => set.prefix);

    assert.deepEqual(prefixes(''), ['', 'tabler', 'mdi', 'emojione']);
    assert.deepEqual(prefixes('TABLER'), ['tabler']);
    assert.deepEqual(prefixes('mdi'), ['mdi']);
    assert.deepEqual(prefixes('emoji one'), ['emojione']);
    assert.deepEqual(prefixes('design icons'), ['mdi']);
    assert.deepEqual(prefixes('nothing'), []);
});
