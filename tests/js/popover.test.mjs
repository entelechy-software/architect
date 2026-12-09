import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectPopoverPosition, architectPopover } from '../../resources/js/components/architectPopover.js';

const rect = (left, top, width, height) => ({ left, top, width, height, right: left + width, bottom: top + height });
const viewport = { width: 1000, height: 800 };
const panel = { width: 200, height: 100 };

test('the panel is centred under the trigger by default', () => {
    const r = architectPopoverPosition({ trigger: rect(400, 300, 40, 20), panel, viewport, placement: 'bottom', offset: 8 });

    assert.equal(r.side, 'bottom');
    assert.equal(r.y, 328);
    assert.equal(r.x, 420 - 100);
    assert.equal(r.placement, 'bottom');
});

test('top, left and right place the panel on that side with the offset between', () => {
    const trigger = rect(400, 300, 40, 20);

    assert.equal(architectPopoverPosition({ trigger, panel, viewport, placement: 'top', offset: 10 }).y, 300 - 10 - 100);
    assert.equal(architectPopoverPosition({ trigger, panel, viewport, placement: 'left', offset: 10 }).x, 400 - 10 - 200);
    const right = architectPopoverPosition({ trigger, panel, viewport, placement: 'right', offset: 10 });
    assert.equal(right.x, 440 + 10);
    assert.equal(right.y, 310 - 50);
});

test('start and end align the panel edge with the trigger edge', () => {
    const trigger = rect(400, 300, 40, 20);

    assert.equal(architectPopoverPosition({ trigger, panel, viewport, placement: 'bottom-start' }).x, 400);
    assert.equal(architectPopoverPosition({ trigger, panel, viewport, placement: 'bottom-end' }).x, 440 - 200);
    assert.equal(architectPopoverPosition({ trigger, panel, viewport, placement: 'bottom-end' }).placement, 'bottom-end');
});

test('start and end alignments follow RTL inline direction, including the arrow offset', () => {
    const trigger = rect(400, 300, 40, 20);
    const start = architectPopoverPosition({ trigger, panel, viewport, placement: 'bottom-start', direction: 'rtl' });
    const end = architectPopoverPosition({ trigger, panel, viewport, placement: 'bottom-end', direction: 'rtl' });

    assert.equal(start.x, trigger.right - panel.width);
    assert.equal(start.arrow, 20);
    assert.equal(end.x, trigger.left);
    assert.equal(end.arrow, panel.width - 20);
});

test('it flips to the opposite side when the requested one is too tight and the other has more room', () => {
    const nearTop = architectPopoverPosition({ trigger: rect(400, 20, 40, 20), panel, viewport, placement: 'top' });
    assert.equal(nearTop.side, 'bottom');

    const nearBottom = architectPopoverPosition({ trigger: rect(400, 770, 40, 20), panel, viewport, placement: 'bottom' });
    assert.equal(nearBottom.side, 'top');

    const nearLeft = architectPopoverPosition({ trigger: rect(10, 300, 20, 20), panel, viewport, placement: 'left' });
    assert.equal(nearLeft.side, 'right');
});

test('it does not flip when both sides are tight but the requested one still has more room', () => {
    const tiny = { width: 200, height: 400 };
    const r = architectPopoverPosition({ trigger: rect(400, 250, 40, 20), panel: tiny, viewport: { width: 1000, height: 560 }, placement: 'bottom' });

    assert.equal(r.side, 'bottom', 'bottom has 282px, top only 242px');
});

test('the panel is kept inside the viewport on the cross axis', () => {
    const left = architectPopoverPosition({ trigger: rect(2, 300, 20, 20), panel, viewport, placement: 'bottom' });
    assert.equal(left.x, 8);

    const right = architectPopoverPosition({ trigger: rect(970, 300, 20, 20), panel, viewport, placement: 'bottom' });
    assert.equal(right.x, 1000 - 8 - 200);
});

test('the arrow points at the middle of the trigger, kept off the panel corners', () => {
    const centred = architectPopoverPosition({ trigger: rect(400, 300, 40, 20), panel, viewport, placement: 'bottom' });
    assert.equal(centred.arrow, 100);

    const nearEdge = architectPopoverPosition({ trigger: rect(2, 300, 20, 20), panel, viewport, placement: 'bottom' });
    assert.ok(nearEdge.arrow >= 14 && nearEdge.arrow <= 200 - 14);
});

test('max height shrinks to the room on the chosen side but never below a usable minimum', () => {
    const tall = architectPopoverPosition({ trigger: rect(400, 700, 40, 20), panel, viewport: { width: 1000, height: 800 }, placement: 'bottom' });
    assert.ok(tall.maxHeight >= 120);

    const roomy = architectPopoverPosition({ trigger: rect(400, 100, 40, 20), panel, viewport, placement: 'bottom', offset: 8 });
    assert.equal(roomy.maxHeight, 800 - 120 - 8 - 8);
    assert.equal(roomy.maxWidth, null);
    assert.ok(architectPopoverPosition({ trigger: rect(400, 100, 40, 20), panel, viewport, placement: 'right' }).maxWidth > 0);
});

// --- component behaviour with a minimal DOM ---

const makeElement = () => {
    const target = new EventTarget();
    const attributes = {};
    return Object.assign(target, {
        attributes,
        style: {
            properties: {},
            setProperty(name, value) { this.properties[name] = value; },
        },
        dataset: {},
        hidden: false,
        contains(other) { return other === this || (this.children ?? []).includes(other); },
        matches: () => true,
        setAttribute(name, value) { attributes[name] = String(value); },
        getAttribute: (name) => attributes[name] ?? null,
        removeAttribute(name) { delete attributes[name]; },
        hasAttribute: (name) => name in attributes,
        querySelector: () => null,
        getBoundingClientRect: () => rect(100, 100, 30, 20),
        focus() { this.focused = true; },
    });
};

const pointerDownOn = (target) => {
    const event = new Event('pointerdown');
    Object.defineProperty(event, 'target', { value: target });

    return event;
};

const setup = (options = {}) => {
    const root = makeElement();
    const panelEl = makeElement();
    const trigger = makeElement();
    root.children = [panelEl, trigger];
    globalThis.window = new EventTarget();
    globalThis.window.addEventListener = EventTarget.prototype.addEventListener.bind(globalThis.window);
    globalThis.document = Object.assign(new EventTarget(), { documentElement: { clientWidth: 1000, clientHeight: 800 } });
    globalThis.getComputedStyle = (element) => ({ direction: element.direction ?? 'ltr' });
    globalThis.requestAnimationFrame = (fn) => { fn(); return 1; };
    globalThis.cancelAnimationFrame = () => {};

    const component = architectPopover({ id: 'p1', name: 'one', ...options });
    component.$refs = { panel: panelEl, trigger };
    component.$root = root;
    component.init();

    return { component, root, panelEl, trigger };
};

test('without the popover API the panel is shown and hidden with the hidden attribute', () => {
    const { component, panelEl, trigger } = setup();

    assert.equal(panelEl.hidden, true);
    assert.equal(trigger.getAttribute('aria-expanded'), 'false');
    assert.equal(trigger.getAttribute('aria-controls'), 'p1');

    component.show(true);
    assert.equal(component.open, true);
    assert.equal(panelEl.hidden, false);
    assert.equal(trigger.getAttribute('aria-expanded'), 'true');

    component.hide(true);
    assert.equal(component.open, false);
    assert.equal(panelEl.hidden, true);
    assert.equal(trigger.focused, true, 'focus returns to the trigger');
});

test('clicking the trigger toggles the popover', () => {
    const { component, trigger } = setup();

    trigger.dispatchEvent(new Event('click'));
    assert.equal(component.open, true);
    trigger.dispatchEvent(new Event('click'));
    assert.equal(component.open, false);
});

test('tooltip mode describes its trigger without dialog state and keeps a focus-opened touch hint open', () => {
    const { component, trigger } = setup({ tooltip: true, openOn: 'hover' });
    assert.equal(trigger.getAttribute('aria-describedby'), 'p1');
    assert.equal(trigger.getAttribute('aria-haspopup'), null);
    assert.equal(trigger.getAttribute('aria-expanded'), null);

    trigger.dispatchEvent(new Event('pointerdown'));
    trigger.dispatchEvent(new Event('focus'));
    trigger.dispatchEvent(new Event('click'));
    assert.equal(component.open, true);

    trigger.dispatchEvent(new Event('pointerdown'));
    trigger.dispatchEvent(new Event('click'));
    assert.equal(component.open, false);
    component.destroy();
});

test('Escape closes it and stops the event reaching anything else', () => {
    const { component } = setup();
    component.show(true);

    let stopped = false;
    const event = Object.assign(new Event('keydown', { cancelable: true }), { key: 'Escape', stopPropagation: () => { stopped = true; } });
    document.dispatchEvent(event);

    assert.equal(component.open, false);
    assert.equal(stopped, true);
    assert.equal(event.defaultPrevented, true);
});

test('Escape does nothing when dismissOnEscape(false)', () => {
    const { component } = setup({ dismissEscape: false });
    component.show(true);

    document.dispatchEvent(Object.assign(new Event('keydown'), { key: 'Escape' }));

    assert.equal(component.open, true);
});

test('a press outside closes it; a press inside the panel or on the trigger does not', () => {
    const { component, panelEl, trigger } = setup();
    component.show(true);

    document.dispatchEvent(pointerDownOn(panelEl));
    assert.equal(component.open, true);

    document.dispatchEvent(pointerDownOn(trigger));
    assert.equal(component.open, true);

    document.dispatchEvent(pointerDownOn(makeElement()));
    assert.equal(component.open, false);
});

test('dismissOnClickOutside(false) keeps it open on outside presses', () => {
    const { component } = setup({ dismissOutside: false });
    component.show(true);

    document.dispatchEvent(pointerDownOn(makeElement()));

    assert.equal(component.open, true);
});

test('opening another popover closes this one, unless the other lives inside this panel', () => {
    const { component, panelEl, root } = setup();
    component.show(true);

    component.onOtherOpened({ detail: { id: 'p2', el: panelEl } });
    assert.equal(component.open, true, 'a popover nested in this one is its child');

    component.onOtherOpened({ detail: { id: 'p1', el: root } });
    assert.equal(component.open, true, 'its own announcement is ignored');

    component.onOtherOpened({ detail: { id: 'p3', el: makeElement() } });
    assert.equal(component.open, false);
});

test('the opened and closed events carry the popover name', () => {
    const { component, root } = setup();
    const seen = [];
    root.addEventListener('architect:popover:shown', (e) => seen.push(['shown', e.detail.name]));
    root.addEventListener('architect:popover:hidden', (e) => seen.push(['hidden', e.detail.name]));

    component.show(true);
    component.hide();

    assert.deepEqual(seen, [['shown', 'one'], ['hidden', 'one']]);
});

test('destroying the component closes it and removes the document listeners', () => {
    const { component } = setup();
    component.show(true);

    component.destroy();
    assert.equal(component.open, false);
    assert.equal(component.docListeners.length, 0);
});

test('a trigger with no box (hidden or detached) closes the popover instead of positioning it', () => {
    const { component, trigger } = setup();
    trigger.getBoundingClientRect = () => rect(0, 0, 0, 0);

    component.show(true);

    assert.equal(component.open, false);
});

test('runtime positioning reads the trigger direction for RTL start alignment', () => {
    const { component, panelEl, trigger } = setup({ placement: 'bottom-start' });
    trigger.direction = 'rtl';
    trigger.getBoundingClientRect = () => rect(400, 300, 40, 20);
    panelEl.getBoundingClientRect = () => rect(0, 0, 200, 100);

    component.position();

    assert.equal(panelEl.style.left, '240px');
    assert.equal(panelEl.style.properties['--arch-popover-arrow'], '20px');
});

test('a span-style trigger (role="button") opens on Enter and Space; a native button is left to its click', () => {
    const span = setup();
    span.trigger.matches = (selector) => selector !== 'button, a[href], input, select, textarea';
    span.component.destroy();
    const again = setup();
    again.trigger.matches = (selector) => selector !== 'button, a[href], input, select, textarea';
    again.component.listeners.splice(0).forEach((remove) => remove());
    again.component.init();

    const press = (key) => {
        let prevented = false;
        again.trigger.dispatchEvent(Object.assign(new Event('keydown'), { key, preventDefault: () => { prevented = true; } }));

        return prevented;
    };

    assert.equal(press('Enter'), true);
    assert.equal(again.component.open, true);
    assert.equal(press(' '), true);
    assert.equal(again.component.open, false);
    assert.equal(press('a'), false);

    const native = setup();
    native.trigger.dispatchEvent(Object.assign(new Event('keydown'), { key: 'Enter', preventDefault: () => assert.fail('native buttons activate themselves') }));
    assert.equal(native.component.open, false, 'keydown alone does nothing on a native button; the browser sends a click');
});
