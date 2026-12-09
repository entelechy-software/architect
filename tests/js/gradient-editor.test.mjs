import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectGradientEditor(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectGradientEditor;`)();

function editor() {
    const synced = [];
    const component = factory({ wireField: 'formData.gradient' });
    component.$wire = { set: (field, value) => synced.push([field, JSON.parse(JSON.stringify(value))]) };
    component.$refs = { preview: { style: {} } };
    component.stops = [{ color: '#000000', position: 0 }, { color: '#ffffff', position: 100 }];
    let rebuilds = 0;
    component.render = () => { rebuilds += 1; };

    return { component, synced, rebuilds: () => rebuilds };
}

test('adjusting a stop or the angle updates the preview without rebuilding the inputs (which would drop focus)', () => {
    const { component, synced, rebuilds } = editor();

    component.updateStop(0, 'position', '40');
    component.onAngleInput('120');

    assert.equal(rebuilds(), 0);
    assert.equal(synced.length, 2);
    assert.equal(synced.at(-1)[1].angle, 120);
    assert.equal(synced.at(-1)[1].stops[0].position, 40);
    assert.match(component.$refs.preview.style.background, /^linear-gradient\(120deg, #000000 40%, #ffffff 100%\)$/);
});

test('adding or removing a stop rebuilds the stop inputs', () => {
    const { component, rebuilds } = editor();

    component.addStop();
    assert.equal(rebuilds(), 1);
    assert.equal(component.stops.length, 3);

    component.removeStop(0);
    assert.equal(rebuilds(), 2);
    assert.equal(component.stops.length, 2);
});

test('translated stop labels are formatted by the shared module-level message helper', () => {
    const helperStart = source.indexOf('function architectFormatMessage(');
    const format = new Function(`${source.slice(helperStart, source.indexOf('\n}\n', helperStart) + 2)}; return architectFormatMessage;`)();
    assert.equal(format('Stop :number colour', { number: 2 }), 'Stop 2 colour');
    assert.equal(format('Keep :unknown', {}), 'Keep :unknown');
    assert.equal(helperStart, source.lastIndexOf('function architectFormatMessage('));
});
