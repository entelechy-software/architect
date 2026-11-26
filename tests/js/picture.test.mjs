import { test } from 'node:test';
import assert from 'node:assert/strict';
import { architectPicture } from '../../resources/js/components/architectPicture.js';

function fakeImg({ src = '/a.jpg', sources = 2, picture = true, complete = false, naturalWidth = 0, currentSrc = '' } = {}) {
    const attrs = { src, srcset: '/a.webp', sizes: '100vw' };
    const listeners = {};
    const removed = [];
    const list = Array.from({ length: sources }, () => ({ remove() { removed.push(1); } }));
    return {
        attrs, listeners, removed, dataset: {}, complete, naturalWidth, currentSrc,
        parentElement: picture ? { tagName: 'PICTURE', querySelectorAll: () => list } : { tagName: 'DIV' },
        getAttribute: (n) => attrs[n] ?? null,
        setAttribute: (n, v) => { attrs[n] = v; },
        removeAttribute: (n) => { delete attrs[n]; },
        addEventListener: (e, fn) => { listeners[e] = fn; },
    };
}

const mount = (img, fallback = '/missing.png') => {
    const c = architectPicture({ fallback });
    c.$el = img;
    c.init();
    return c;
};

test('marks the image loading, then loaded', () => {
    const img = fakeImg();
    mount(img);
    assert.equal(img.dataset.pictureState, 'loading');
    img.listeners.load();
    assert.equal(img.dataset.pictureState, 'loaded');
});

test('an error drops the sources and points the img at the fallback', () => {
    const img = fakeImg();
    mount(img);
    img.listeners.error();
    assert.equal(img.attrs.src, '/missing.png');
    assert.equal(img.attrs.srcset, undefined);
    assert.equal(img.attrs.sizes, undefined);
    assert.equal(img.removed.length, 2);
});

test('loading the fallback is marked as such', () => {
    const img = fakeImg();
    mount(img);
    img.listeners.error();
    img.listeners.load();
    assert.equal(img.dataset.pictureState, 'fallback');
});

test('a failing fallback is tried once and then marked as an error', () => {
    const img = fakeImg();
    mount(img);
    img.listeners.error();
    img.listeners.error();
    assert.equal(img.attrs.src, '/missing.png');
    assert.equal(img.dataset.pictureState, 'error');
});

test('an image that failed before Alpine started is rescued', () => {
    const img = fakeImg({ complete: true, naturalWidth: 0, currentSrc: 'http://x/a.jpg' });
    mount(img);
    assert.equal(img.attrs.src, '/missing.png');
});

test('an image that already loaded is marked loaded without touching it', () => {
    const img = fakeImg({ complete: true, naturalWidth: 100, currentSrc: 'http://x/a.jpg' });
    mount(img);
    assert.equal(img.attrs.src, '/a.jpg');
    assert.equal(img.dataset.pictureState, 'loaded');
});

test('a bare img with no <picture> parent still falls back', () => {
    const img = fakeImg({ picture: false });
    mount(img);
    img.listeners.error();
    assert.equal(img.attrs.src, '/missing.png');
    assert.equal(img.removed.length, 0);
});
