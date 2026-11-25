import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    return source.slice(start, source.indexOf('\n/**', start));
};
const geometry = new Function(`${slice('architectCropGeometry')}; return architectCropGeometry;`)();
const clamp = new Function(`${slice('architectCropClamp')}; return architectCropClamp;`)();
const cropSource = new Function(`${slice('architectCropSource')}; return architectCropSource;`)();
const rezoom = new Function(`${slice('architectCropRezoom')}; return architectCropRezoom;`)();
const captureSize = new Function(`${slice('architectCaptureSize')}; return architectCaptureSize;`)();
const toFile = new Function(`${slice('architectBlobToFile')}; return architectBlobToFile;`)();

const close = (a, b, eps = 1e-9) => assert.ok(Math.abs(a - b) < eps, `${a} !~ ${b}`);

test('the image is scaled to just cover the frame, and zoom enlarges it', () => {
    const wide = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200 });
    close(wide.scale, 0.4);
    assert.deepEqual([wide.dispW, wide.dispH], [400, 200]);
    assert.deepEqual([wide.minX, wide.minY], [-200, 0]);

    const tall = geometry({ imgW: 500, imgH: 1000, frameW: 200, frameH: 200 });
    close(tall.scale, 0.4);

    const zoomed = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200, zoom: 2 });
    close(zoomed.scale, 0.8);
    assert.equal(geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200, zoom: 0.2 }).scale, wide.scale, 'zoom below 1 is ignored');
});

test('the offset can never leave a gap around the image', () => {
    const g = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200 });
    assert.deepEqual(clamp({ x: 50, y: 30 }, g), { x: 0, y: 0 });
    assert.deepEqual(clamp({ x: -500, y: -500 }, g), { x: -200, y: 0 });
    assert.deepEqual(clamp({ x: -80, y: 0 }, g), { x: -80, y: 0 });
});

test('the crop source rectangle is expressed in the original image pixels', () => {
    const g = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200 });
    assert.deepEqual(cropSource({ x: 0, y: 0 }, g, 200, 200), { sx: 0, sy: 0, sw: 500, sh: 500 });
    assert.deepEqual(cropSource({ x: -200, y: 0 }, g, 200, 200), { sx: 500, sy: 0, sw: 500, sh: 500 });
    const zoomed = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200, zoom: 2 });
    assert.deepEqual(cropSource({ x: -100, y: -50 }, zoomed, 200, 200), { sx: 125, sy: 62.5, sw: 250, sh: 250 });
});

test('zooming keeps the middle of the frame on the same point of the image', () => {
    const before = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200 });
    const after = geometry({ imgW: 1000, imgH: 500, frameW: 200, frameH: 200, zoom: 2 });
    const offset = rezoom({ x: -100, y: 0 }, before, after, 200, 200);

    const centreBefore = cropSource({ x: -100, y: 0 }, before, 200, 200);
    const centreAfter = cropSource(offset, after, 200, 200);
    close(centreBefore.sx + centreBefore.sw / 2, centreAfter.sx + centreAfter.sw / 2);
    close(centreBefore.sy + centreBefore.sh / 2, centreAfter.sy + centreAfter.sh / 2);
});

test('camera frames are scaled down to the longest edge but never up', () => {
    assert.deepEqual(captureSize(640, 480, 1280), { width: 640, height: 480 });
    assert.deepEqual(captureSize(1920, 1080, 960), { width: 960, height: 540 });
    assert.deepEqual(captureSize(1080, 1920, 960), { width: 540, height: 960 });
});

test('captured blobs become files with a matching extension', () => {
    globalThis.File = class { constructor(parts, name, options) { this.name = name; this.type = options.type; } };
    assert.equal(toFile({ type: 'image/jpeg' }, 'photo').name, 'photo.jpg');
    assert.equal(toFile({ type: 'image/png' }, 'cropped').name, 'cropped.png');
    assert.equal(toFile({ type: 'image/webp' }, 'x').type, 'image/webp');
});
