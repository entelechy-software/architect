import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const start = source.indexOf('function architectComputed(');
const factory = new Function(`${source.slice(start, source.indexOf('\n/**', start))}; return architectComputed;`)();

const host = (options) => {
    const watchers = {};
    const calls = [];
    const component = factory(options);
    component.$wire = { $watch: (path, cb) => { watchers[path] = cb; }, $refresh: () => calls.push('refresh') };

    return { component, watchers, calls };
};

test('it watches every dependency and nothing else', () => {
    const { component, watchers } = host({ dependencies: ['qty', 'address.city'] });
    component.init();

    assert.deepEqual(Object.keys(watchers), ['formData.qty', 'formData.address.city']);
});

test('a burst of changes asks the server to recompute once, after the pause', async () => {
    const { component, watchers, calls } = host({ dependencies: ['qty', 'price'], delay: 20 });
    component.init();

    watchers['formData.qty']();
    watchers['formData.price']();
    watchers['formData.qty']();
    assert.equal(calls.length, 0, 'nothing is sent while the user is still typing');

    await new Promise((resolve) => setTimeout(resolve, 60));
    assert.deepEqual(calls, ['refresh']);
});

test('destroying the component cancels a pending refresh', async () => {
    const { component, watchers, calls } = host({ dependencies: ['qty'], delay: 20 });
    component.init();

    watchers['formData.qty']();
    component.destroy();

    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.deepEqual(calls, []);
});
