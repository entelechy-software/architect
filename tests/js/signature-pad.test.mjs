import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    const docsEnd = source.indexOf('\n/**', start);
    const exportEnd = source.indexOf('\nexport function registerArchitectForms', start);
    const ends = [docsEnd, exportEnd].filter((position) => position !== -1);
    return source.slice(start, Math.min(...ends));
};
const byteCount = new Function(`${slice('architectSignatureDataUrlBytes')}; return architectSignatureDataUrlBytes;`)();
const signaturePad = new Function(`${slice('architectSignatureDataUrlBytes')}; ${slice('architectSignaturePad')}; return architectSignaturePad;`)();

class FakeImage {
    set src(value) {
        this.value = value;
        this.naturalWidth = 400;
        this.naturalHeight = 180;
        this.onload?.();
    }
}

const dataUrl = (text) => `data:image/png;base64,${Buffer.from(text).toString('base64')}`;

function makeHarness({ wireValue = null, width = 400, height = 180, locked = false, maxBytes = 1000 } = {}) {
    const context = {
        clearRectCalls: [],
        fillRectCalls: [],
        draws: [],
        arcs: [],
        strokes: 0,
        clearRect(...args) { this.clearRectCalls.push(args); },
        fillRect(...args) { this.fillRectCalls.push(args); },
        drawImage(...args) { this.draws.push(args); },
        arc(...args) { this.arcs.push(args); },
        beginPath() {},
        moveTo(x, y) { this.from = [x, y]; },
        lineTo(x, y) { this.to = [x, y]; },
        stroke() { this.strokes++; },
        fill() { this.fillCount = (this.fillCount ?? 0) + 1; },
    };
    const canvas = {
        width,
        height,
        dataUrl: dataUrl('blank'),
        capture: [],
        released: [],
        getContext(type) { return type === '2d' ? context : null; },
        toDataURL(type) {
            assert.equal(type, 'image/png');
            return this.dataUrl;
        },
        getBoundingClientRect() { return { left: 10, top: 20, width: 320, height: 90 }; },
        setPointerCapture(id) { this.capture.push(id); },
        releasePointerCapture(id) { this.released.push(id); },
    };
    const writes = [];
    const component = signaturePad({
        wireField: 'formData.signature',
        width,
        height,
        maxBytes,
        locked,
        labels: {
            captured: 'captured',
            cleared: 'cleared',
            undone: 'undone',
            restored: 'restored',
            unsupported: 'unsupported',
            loadFailed: 'load failed',
            tooLarge: 'too large',
        },
    });
    component.$refs = { canvas };
    component.$wire = {
        get() { return wireValue; },
        set(field, value) { writes.push([field, value]); },
    };

    return { component, canvas, context, writes };
}

function pointer(id = 1, pointerType = 'pen', x = 110, y = 70) {
    return {
        pointerId: id,
        pointerType,
        isPrimary: true,
        button: 0,
        clientX: x,
        clientY: y,
        preventDefault() { this.prevented = true; },
    };
}

test('data-url byte estimates account for Base64 padding and reject malformed values', () => {
    assert.equal(byteCount(dataUrl('x')), 1);
    assert.equal(byteCount(dataUrl('xy')), 2);
    assert.equal(byteCount(dataUrl('xyz')), 3);
    assert.equal(byteCount('https://example.test/signature.png'), null);
    assert.equal(byteCount('data:image/png;base64,broken'), null);
});

test('a pointer stroke is committed once at pointer end and can be undone', () => {
    globalThis.Image = FakeImage;
    const { component, canvas, context, writes } = makeHarness();
    component.init();
    const down = pointer(7, 'pen', 110, 70);
    component.start(down);
    assert.equal(down.prevented, true);
    assert.equal(component.hasValue, true);
    assert.deepEqual(canvas.capture, [7]);
    assert.deepEqual(context.arcs[0].slice(0, 2), [125, 100]);
    assert.equal(writes.length, 0);

    component.move(pointer(7, 'pen', 150, 80));
    canvas.dataUrl = dataUrl('first signature');
    component.finish(pointer(7, 'pen', 150, 80));
    assert.equal(writes.length, 1);
    assert.equal(writes[0][0], 'formData.signature');
    assert.equal(writes[0][1], canvas.dataUrl);
    assert.equal(component.canUndo, true);
    assert.deepEqual(canvas.released, [7]);

    component.undo();
    assert.equal(component.hasValue, false);
    assert.equal(writes.at(-1)[1], null);
    assert.equal(component.canUndo, false);
});

test('clear adds a restorable state and undo reinstates the captured image', () => {
    globalThis.Image = FakeImage;
    const { component, canvas, context, writes } = makeHarness();
    component.init();
    component.start(pointer());
    canvas.dataUrl = dataUrl('signed');
    component.finish(pointer());

    component.clear();
    assert.equal(component.hasValue, false);
    assert.equal(writes.at(-1)[1], null);
    assert.equal(component.canUndo, true);

    component.undo();
    assert.equal(component.hasValue, true);
    assert.equal(writes.at(-1)[1], dataUrl('signed'));
    assert.equal(context.draws.length, 1);
});

test('the configured byte budget rolls a rejected stroke back without syncing it', () => {
    globalThis.Image = FakeImage;
    const { component, canvas, writes } = makeHarness({ maxBytes: 3 });
    component.init();
    component.start(pointer());
    canvas.dataUrl = dataUrl('four');
    component.finish(pointer());

    assert.equal(component.hasValue, false);
    assert.equal(component.error, 'too large');
    assert.equal(writes.length, 0);
    assert.equal(component.canUndo, false);
});

test('locked pads and secondary pointers cannot modify the value', () => {
    const { component, writes } = makeHarness({ locked: true });
    component.init();
    component.start(pointer());
    component.clear();

    assert.equal(component.activePointer, null);
    assert.equal(component.hasValue, false);
    assert.equal(writes.length, 0);

    const editable = makeHarness();
    editable.component.init();
    const secondary = pointer();
    secondary.isPrimary = false;
    editable.component.start(secondary);
    assert.equal(editable.component.activePointer, null);
});

test('an existing signature is restored without writing until the user edits it', () => {
    globalThis.Image = FakeImage;
    const existing = dataUrl('existing');
    const { component, context, writes } = makeHarness({ wireValue: existing });
    component.init();

    assert.equal(component.hasValue, true);
    assert.equal(component.status, 'restored');
    assert.equal(context.draws.length, 1);
    assert.equal(writes.length, 0);
});
