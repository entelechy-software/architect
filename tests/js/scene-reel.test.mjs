import assert from 'node:assert/strict';
import test from 'node:test';
import {
    createArchitectSceneReel,
    registerArchitectSceneReel,
} from '../../resources/js/components/architectSceneReel.js';

test('registers the Alpine data component', () => {
    let name;
    let factory;
    registerArchitectSceneReel({
        data(componentName, callback) {
            name = componentName;
            factory = callback;
        },
    });

    assert.equal(name, 'architectSceneReel');
    assert.equal(factory({ slideCount: 2 }).slideCount, 2);
});

test('manual navigation wraps, labels positions and handles direction-aware keys', () => {
    const reel = createArchitectSceneReel({ slideCount: 3, locale: 'en' });
    assert.equal(reel.positionLabel, '1 / 3');
    reel.previous();
    assert.equal(reel.current, 2);
    reel.next();
    assert.equal(reel.current, 0);

    let prevented = false;
    reel.onKeydown({
        key: 'ArrowRight',
        preventDefault() { prevented = true; },
        currentTarget: {},
    });
    assert.equal(reel.current, 1);
    assert.equal(prevented, true);
});

test('reduced motion stops automatic advance and runtime preference changes are observed', () => {
    const originalWindow = globalThis.window;
    const originalSetInterval = globalThis.setInterval;
    const originalClearInterval = globalThis.clearInterval;
    let preferenceHandler;
    let matches = true;
    let createdTimers = 0;
    let clearedTimers = 0;

    globalThis.window = {
        matchMedia() {
            return {
                get matches() { return matches; },
                addEventListener(_name, handler) { preferenceHandler = handler; },
                removeEventListener() {},
            };
        },
    };
    globalThis.setInterval = () => ++createdTimers;
    globalThis.clearInterval = () => { clearedTimers++; };

    try {
        const reel = createArchitectSceneReel({ slideCount: 3, autoAdvanceMilliseconds: 1000 });
        reel.init();
        assert.equal(createdTimers, 0);

        matches = false;
        preferenceHandler({ matches });
        assert.equal(createdTimers, 1);

        matches = true;
        preferenceHandler({ matches });
        assert.equal(clearedTimers, 1);
        reel.destroy();
    } finally {
        if (originalWindow === undefined) delete globalThis.window;
        else globalThis.window = originalWindow;
        globalThis.setInterval = originalSetInterval;
        globalThis.clearInterval = originalClearInterval;
    }
});
