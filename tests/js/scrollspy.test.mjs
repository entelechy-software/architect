import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectScrollspyPick, architectScrollspy } from '../../resources/js/components/architectScrollspy.js';

test('the latest section whose top has reached the reading line is current', () => {
    const sections = [{ id: 'a', top: -400 }, { id: 'b', top: -20 }, { id: 'c', top: 300 }];

    assert.equal(architectScrollspyPick(sections, 0), 'b');
    assert.equal(architectScrollspyPick(sections, 320), 'c', 'a lower reading line (a taller sticky header) reaches the next section sooner');
});

test('a section counts one pixel before its top reaches the line, so an exact jump lands on it', () => {
    assert.equal(architectScrollspyPick([{ id: 'a', top: -300 }, { id: 'b', top: 96 }], 96), 'b');
    assert.equal(architectScrollspyPick([{ id: 'a', top: -300 }, { id: 'b', top: 98 }], 96), 'a');
});

test('before the first section reaches the line the first is current', () => {
    assert.equal(architectScrollspyPick([{ id: 'a', top: 500 }, { id: 'b', top: 900 }], 0), 'a');
});

test('at the bottom of the page the last section is current even if it never reached the line', () => {
    const sections = [{ id: 'a', top: -900 }, { id: 'b', top: -300 }, { id: 'c', top: 450 }];

    assert.equal(architectScrollspyPick(sections, 0), 'b');
    assert.equal(architectScrollspyPick(sections, 0, { atBottom: true }), 'c');
});

test('nothing is current when there are no sections', () => {
    assert.equal(architectScrollspyPick([], 0), null);
    assert.equal(architectScrollspyPick([], 0, { atBottom: true }), null);
});

// --- component with a minimal DOM ---

const element = (attrs = {}) => {
    const attributes = { ...attrs };
    const target = new EventTarget();

    return Object.assign(target, {
        attributes,
        top: 0,
        focused: false,
        getAttribute: (name) => attributes[name] ?? null,
        setAttribute(name, value) { attributes[name] = String(value); },
        hasAttribute: (name) => name in attributes,
        removeAttribute(name) { delete attributes[name]; },
        getBoundingClientRect() { return { top: this.top }; },
        focus() { this.focused = true; },
        contains: () => true,
    });
};

const setup = ({ sections, links, scrollY = 0, atBottom = false, offset = 0, target = null }) => {
    const byId = Object.fromEntries(sections.map((s) => [s.id, Object.assign(element({ id: s.id }), { top: s.top })]));
    const linkEls = links.map((href) => element({ href }));
    const root = Object.assign(new EventTarget(), { querySelectorAll: () => linkEls });
    const win = new EventTarget();
    Object.assign(win, { scrollY, innerHeight: 800, scrollTo: (o) => { win.scrolled = o; } });
    globalThis.window = win;
    globalThis.document = { getElementById: (id) => byId[id] ?? null, querySelector: () => null, documentElement: { scrollHeight: atBottom ? scrollY + 800 : 5000 } };
    globalThis.history = { replaceState: (a, b, url) => { globalThis.history.url = url; } };
    globalThis.requestAnimationFrame = (fn) => { fn(); return 1; };
    globalThis.cancelAnimationFrame = () => {};
    globalThis.getComputedStyle = () => ({ overflowY: 'visible' });

    const spy = architectScrollspy({ target, offset });
    spy.$root = root;
    spy.init();

    return { spy, byId, linkEls, win, root };
};

const active = (linkEls) => linkEls.filter((l) => l.getAttribute('data-scrollspy-active') === 'true').map((l) => l.getAttribute('href'));

test('it marks the link of the current section and sets aria-current on it only', () => {
    const { spy, linkEls } = setup({ sections: [{ id: 'one', top: -200 }, { id: 'two', top: 20 }, { id: 'three', top: 600 }], links: ['#one', '#two', '#three'], offset: 96 });

    assert.deepEqual(active(linkEls), ['#two']);
    assert.equal(linkEls[1].getAttribute('aria-current'), 'location');
    assert.equal(linkEls[0].getAttribute('aria-current'), null);
    spy.destroy();
});

test('links that do not point at a section on the page are ignored', () => {
    const { spy, linkEls } = setup({ sections: [{ id: 'one', top: 0 }], links: ['#one', '#missing', '/elsewhere', '#', 'https://example.test/#one'] });

    assert.deepEqual(active(linkEls), ['#one']);
    assert.equal(spy.links.length, 1);
    spy.destroy();
});

test('it follows the scroll position and moves the mark', () => {
    const { spy, byId, linkEls } = setup({ sections: [{ id: 'one', top: 0 }, { id: 'two', top: 700 }], links: ['#one', '#two'] });
    assert.deepEqual(active(linkEls), ['#one']);

    byId.one.top = -700;
    byId.two.top = 0;
    spy.update();

    assert.deepEqual(active(linkEls), ['#two']);
    spy.destroy();
});

test('at the bottom of the page the last link is marked', () => {
    const { spy, linkEls } = setup({ sections: [{ id: 'one', top: -2000 }, { id: 'two', top: -400 }, { id: 'three', top: 500 }], links: ['#one', '#two', '#three'], scrollY: 3000, atBottom: true });

    assert.deepEqual(active(linkEls), ['#three']);
    spy.destroy();
});

test('two links to one section are both marked', () => {
    const { spy, linkEls } = setup({ sections: [{ id: 'one', top: 0 }], links: ['#one', '#one'] });

    assert.deepEqual(active(linkEls), ['#one', '#one']);
    spy.destroy();
});

test('clicking a link scrolls to its section with the offset clear, marks it at once and moves focus there', () => {
    const { spy, byId, linkEls, win, root } = setup({ sections: [{ id: 'one', top: 0 }, { id: 'two', top: 900 }], links: ['#one', '#two'], scrollY: 100, offset: 96 });
    let prevented = false;

    const click = Object.assign(new Event('click'), { button: 0, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false, preventDefault: () => { prevented = true; } });
    Object.defineProperty(click, 'target', { value: Object.assign(linkEls[1], { closest: () => linkEls[1] }) });
    root.dispatchEvent(click);

    assert.equal(prevented, true);
    assert.equal(win.scrolled.top, 100 + 900 - 96);
    assert.deepEqual(active(linkEls), ['#two']);
    assert.equal(byId.two.focused, true);
    assert.equal(byId.two.getAttribute('tabindex'), '-1');
    assert.equal(globalThis.history.url, '#two');

    // The highlight holds while the page travels, rather than flicking through the sections it passes.
    byId.one.top = 0;
    byId.two.top = 900;
    spy.update();
    assert.deepEqual(active(linkEls), ['#two']);

    spy.destroy();
});

test('modified clicks (new tab, download) are left to the browser', () => {
    const { spy, linkEls, win, root } = setup({ sections: [{ id: 'one', top: 0 }, { id: 'two', top: 900 }], links: ['#one', '#two'] });
    let prevented = false;
    const click = Object.assign(new Event('click'), { button: 0, metaKey: true, ctrlKey: false, shiftKey: false, altKey: false, preventDefault: () => { prevented = true; } });
    Object.defineProperty(click, 'target', { value: Object.assign(linkEls[1], { closest: () => linkEls[1] }) });

    root.dispatchEvent(click);

    assert.equal(prevented, false);
    assert.equal(win.scrolled, undefined);
    spy.destroy();
});

test('re-applying after the marks were stripped (a re-render) restores them', () => {
    const { spy, linkEls } = setup({ sections: [{ id: 'one', top: 0 }, { id: 'two', top: 700 }], links: ['#one', '#two'] });
    linkEls[0].removeAttribute('data-scrollspy-active');
    linkEls[0].removeAttribute('aria-current');

    spy.update();

    assert.deepEqual(active(linkEls), ['#one']);
    spy.destroy();
});
