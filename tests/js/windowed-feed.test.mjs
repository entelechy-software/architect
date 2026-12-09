import { beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { createArchitectWindowedFeed, registerArchitectWindowedFeed } from '../../resources/js/components/architectWindowedFeed.js';

let dispatched;

class EventStub {
    constructor(type, options = {}) {
        this.type = type;
        this.bubbles = options.bubbles ?? false;
        this.detail = options.detail;
    }
}

function makeRoot(entries, overrides = {}) {
    dispatched = [];
    const { dataset: datasetOverrides = {}, ...rootOverrides } = overrides;
    return {
        id: 'feed',
        dataset: {
            items: JSON.stringify(entries),
            hasMore: 'false',
            loading: 'false',
            error: '',
            ...datasetOverrides,
        },
        clientHeight: 480,
        clientWidth: 480,
        scrollHeight: entries.length * 48,
        scrollWidth: entries.length * 48,
        scrollTop: 0,
        scrollLeft: 0,
        listeners: new Map(),
        addEventListener(name, callback) { this.listeners.set(name, callback); },
        removeEventListener(name) { this.listeners.delete(name); },
        getAttribute(name) { return name === 'aria-label' ? 'Activity' : null; },
        dispatchEvent(event) { dispatched.push(event); return true; },
        querySelector(selector) {
            if (selector === '.arch-windowed-feed__viewport') return this.viewport || this;
            this.focused = selector;
            return { focus() { this.didFocus = true; } };
        },
        ...rootOverrides,
    };
}

function items(count, { grouped = false } = {}) {
    const entries = [];
    for (let index = 0; index < count; index++) {
        if (grouped && index % 20 === 0) {
            entries.push({ type: 'group', key: `group-${index}`, label: `Group ${index / 20}`, itemIndex: index });
        }
        entries.push({ type: 'item', key: `item-${index}`, itemIndex: index, html: `Item ${index}` });
    }
    return entries;
}

function create(entries, options = {}, rootOptions = {}) {
    const root = makeRoot(entries, rootOptions);
    const feed = createArchitectWindowedFeed(options);
    feed.mount(root);
    return { feed, root };
}

beforeEach(() => {
    globalThis.CustomEvent = EventStub;
    globalThis.getComputedStyle = (element) => ({ direction: element.direction || 'ltr' });
});

test('registers the Alpine data component', () => {
    let registered;
    registerArchitectWindowedFeed({ data: (name, factory) => { registered = { name, factory }; } });
    assert.equal(registered.name, 'architectWindowedFeed');
    assert.equal(typeof registered.factory, 'function');
});

test('10k records produce a bounded viewport window and stable spacers', () => {
    const { feed, root } = create(items(10_000), { itemHeight: 48, overscan: 8, maxVisibleItems: 40 });

    assert.equal(feed.totalItems, 10_000);
    assert.equal(feed.windowEntries.length, 18);
    assert.equal(feed.leadingSpacer, 0);
    assert.equal(feed.trailingSpacer, 9_982);

    root.scrollTop = 100 * 48;
    feed.updateWindow();

    assert.equal(feed.firstEntryIndex, 92);
    assert.equal(feed.windowEntries[0].key, 'item-92');
    assert.equal(feed.windowEntries.length, 26);
    assert.equal(feed.leadingSpacer * feed.itemHeight + feed.trailingSpacer * feed.itemHeight + feed.windowEntries.length * feed.itemHeight, 10_000 * 48);
    assert.ok(feed.windowEntries.length <= 56);
});

test('scrolling measures and listens to the viewport rather than the feed container', () => {
    const viewport = {
        clientHeight: 96,
        clientWidth: 480,
        scrollHeight: 10_000,
        scrollWidth: 480,
        scrollTop: 30 * 48,
        scrollLeft: 0,
        direction: 'ltr',
        listeners: new Map(),
        addEventListener(name, callback) { this.listeners.set(name, callback); },
        removeEventListener(name) { this.listeners.delete(name); },
        getAttribute(name) { return name === 'aria-label' ? 'Activity' : null; },
    };
    const { feed, root } = create(items(100, { grouped: true }), {}, { viewport });

    assert.equal(feed.firstEntryIndex, 22);
    assert.equal(feed.stickyGroup, 'Group 1');
    assert.ok(viewport.listeners.has('scroll'));
    assert.equal(root.listeners.has('scroll'), false);

    feed.destroy();
    assert.equal(viewport.listeners.has('scroll'), false);
});

test('group headings stay in the window and group navigation focuses the next group', () => {
    const { feed } = create(items(100, { grouped: true }), { overscan: 2 });
    const focused = [];
    globalThis.requestAnimationFrame = (callback) => { callback(); return 1; };
    feed._root.querySelector = (selector) => {
        focused.push(selector);
        return { focus() {} };
    };
    feed.focusedItemIndex = 0;
    let prevented = false;
    feed.handleKeydown({
        key: 'ArrowDown',
        altKey: true,
        preventDefault() { prevented = true; },
    });

    assert.equal(feed.focusedItemIndex, 20);
    assert.equal(prevented, true);
    assert.deepEqual(focused, ['[data-feed-item-index="20"]']);
    assert.ok(feed.windowEntries.some((entry) => entry.type === 'group'));
});

test('load-more is requested once at the end of the current data snapshot', () => {
    const entries = items(100);
    const { feed, root } = create(entries, { loadMoreThreshold: 8 }, { dataset: { hasMore: 'true' } });
    root.scrollTop = 99 * 48;
    feed.updateWindow();
    feed.updateWindow();

    assert.equal(dispatched.length, 1);
    assert.equal(dispatched[0].type, 'architect:windowed-feed:load-more');
    assert.deepEqual(dispatched[0].detail, { feedId: 'feed', offset: 100, cursor: 'item-99' });

    feed.replaceEntries([...entries, { type: 'item', key: 'item-100', html: 'Item 100' }]);
    feed._root.dataset.items = JSON.stringify([...entries, { type: 'item', key: 'item-100', html: 'Item 100' }]);
    feed._root.scrollTop = 0;
    feed.updateWindow();
    assert.equal(feed.totalItems, 101);
});

test('loading prevents duplicate fetch events and error attributes remain visible', () => {
    const { feed, root } = create(items(10), {}, { dataset: { hasMore: 'true', loading: 'true', error: 'Network failed' } });
    feed.updateWindow();
    assert.equal(dispatched.length, 0);
    assert.equal(feed.loading, true);
    assert.equal(feed.error, 'Network failed');
});

test('horizontal scrolling normalizes RTL offsets and moves focus in inline direction', () => {
    const { feed, root } = create(items(100), { direction: 'horizontal', itemHeight: 100 }, {
        direction: 'rtl',
        clientWidth: 300,
        scrollWidth: 10_000,
        scrollLeft: -200,
    });

    assert.equal(feed.scrollOffset, 200);
    feed.focusedItemIndex = 1;
    feed.handleKeydown({ key: 'ArrowRight', preventDefault() { this.prevented = true; } });
    assert.equal(feed.focusedItemIndex, 0);
});

test('drag ordering emits stable keys for the host to persist', () => {
    const { feed } = create(items(3), { reorderable: true });
    feed._root.closest = () => ({ dataset: { feedItemKey: 'item-0' } });
    feed.onDragStart({ target: feed._root, dataTransfer: { setData() {}, effectAllowed: null } });

    feed.onDrop({
        target: { closest: () => ({ dataset: { feedItemKey: 'item-2' } }) },
        preventDefault() {},
    });

    const reorder = dispatched.find((event) => event.type === 'architect:windowed-feed:reorder');
    assert.deepEqual(reorder.detail.keys, ['item-1', 'item-2', 'item-0']);
});

test('invalid duplicate item identities are rejected instead of rendered ambiguously', () => {
    const { feed } = create(items(1));
    assert.throws(() => feed.replaceEntries([
        { type: 'item', key: 'same', html: 'first' },
        { type: 'item', key: 'same', html: 'second' },
    ]), /non-empty and unique/);
});
