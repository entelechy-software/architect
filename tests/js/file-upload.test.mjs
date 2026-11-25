import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import assert from 'node:assert/strict';

const source = await readFile(new URL('../../resources/js/components/architectForms.js', import.meta.url), 'utf8');
const slice = (name) => {
    const start = source.indexOf(`function ${name}(`);
    return source.slice(start, source.indexOf('\n/**', start));
};
const bytes = new Function(`${slice('architectFormatBytes')}; return architectFormatBytes;`)();
const check = new Function('architectFormatBytes', `${slice('architectFileUploadCheck')}; return architectFileUploadCheck;`)(bytes);
const plan = new Function('architectFileUploadCheck', `${slice('architectFileUploadPlan')}; return architectFileUploadPlan;`)(check);
const upload = new Function('architectFormatBytes', 'architectFileUploadPlan', `${slice('architectFileUpload')}; return architectFileUpload;`)(bytes, plan);

const file = (name, size = 10, type = '') => ({ name, size, type });

test('file sizes read naturally', () => {
    assert.equal(bytes(0), '0 B');
    assert.equal(bytes(1023), '1023 B');
    assert.equal(bytes(1024), '1 KB');
    assert.equal(bytes(1536), '1.5 KB');
    assert.equal(bytes(10 * 1024), '10 KB');
    assert.equal(bytes(5 * 1024 * 1024), '5 MB');
    assert.equal(bytes(-1), '');
});

test('accept lists understand extensions, MIME types and wildcards', () => {
    assert.equal(check(file('a.pdf'), { accept: '.pdf,.txt' }), null);
    assert.equal(check(file('A.PDF'), { accept: '.pdf' }), null);
    assert.equal(check(file('a.pdf'), { accept: 'pdf' }), null);
    assert.equal(check(file('a.exe'), { accept: '.pdf,.txt' }), 'This file type is not accepted');
    assert.equal(check(file('p.png', 5, 'image/png'), { accept: 'image/*' }), null);
    assert.equal(check(file('p.pdf', 5, 'application/pdf'), { accept: 'image/*' }), 'This file type is not accepted');
    assert.equal(check(file('d.pdf', 5, 'application/pdf'), { accept: 'application/pdf' }), null);
    assert.equal(check(file('anything.bin'), { accept: null }), null);
});

test('the size limit is checked in kilobytes', () => {
    assert.equal(check(file('a.txt', 50 * 1024), { maxSizeKb: 50 }), null);
    assert.equal(check(file('a.txt', 50 * 1024 + 1), { maxSizeKb: 50 }), 'Larger than the 50 KB limit');
});

test('the plan rejects invalid files and honours the file limit', () => {
    const files = [file('a.pdf'), file('b.exe'), file('c.pdf'), file('d.pdf')];
    const result = plan(files, { multiple: true, existing: 1, maxFiles: 3, accept: '.pdf' });

    assert.deepEqual(result.accepted.map((f) => f.name), ['a.pdf', 'c.pdf']);
    assert.deepEqual(result.rejected.map((r) => [r.file.name, r.error]), [['b.exe', 'This file type is not accepted'], ['d.pdf', 'Only 3 files allowed']]);
});

test('a single-file field takes only the first valid file', () => {
    const result = plan([file('a.png'), file('b.png')], { multiple: false, existing: 1 });

    assert.deepEqual(result.accepted.map((f) => f.name), ['a.png']);
    assert.equal(result.rejected[0].error, 'Only one file allowed');
});

function component(options = {}) {
    const calls = [];
    const c = upload({ wireField: 'formData.docs', multiple: true, ...options });
    c.$el = { contains: () => false };
    c.$refs = { input: { click: () => calls.push(['browse']) } };
    c.$wire = {
        get: () => options.initial ?? null,
        set: (field, value) => calls.push(['set', field, value]),
        $uploadMultiple: (field, files, finish, fail, progress) => calls.push(['uploadMultiple', field, files.map((f) => f.name), finish, fail, progress]),
        $upload: (field, f, finish, fail, progress) => calls.push(['upload', field, f.name, finish, fail, progress]),
        $removeUpload: (field, tmp, done) => calls.push(['removeUpload', field, tmp]),
    };
    c.init();

    return { c, calls };
}

test('a multi-file drop uploads the accepted files in one batch and tracks progress to completion', () => {
    const { c, calls } = component({ accept: '.txt' });
    c.onDrop({ dataTransfer: { files: [file('a.txt', 1), file('b.exe', 1), file('c.txt', 2)] } });

    const [, field, names, finish, , progress] = calls.find((x) => x[0] === 'uploadMultiple');
    assert.equal(field, 'formData.docs');
    assert.deepEqual(names, ['a.txt', 'c.txt']);
    assert.equal(c.dragging, false);
    assert.equal(c.uploading, true);
    assert.deepEqual(c.entries.map((e) => [e.name, !!e.error]), [['b.exe', true], ['a.txt', false], ['c.txt', false]]);

    progress({ detail: { progress: 42 } });
    assert.equal(c.progress, 42);

    finish(['tmpA.txt', 'tmpC.txt']);
    assert.equal(c.progress, null);
    assert.equal(c.uploading, false);
    assert.deepEqual(c.entries.filter((e) => !e.error).map((e) => e.tmp), ['tmpA.txt', 'tmpC.txt']);
    assert.equal(c.status, '2 files uploaded');
});

test('a failed upload marks the batch with an error instead of leaving it spinning', () => {
    const { c, calls } = component();
    c.add([file('a.txt')]);
    const [, , , , fail] = calls.find((x) => x[0] === 'uploadMultiple');
    fail();

    assert.equal(c.uploading, false);
    assert.equal(c.entries[0].error, 'Upload failed');
});

test('a single-file field replaces the previous file and uses $upload', () => {
    const { c, calls } = component({ multiple: false });
    c.add([file('one.png')]);
    c.add([file('two.png')]);

    assert.equal(calls.filter((x) => x[0] === 'upload').length, 2);
    assert.deepEqual(c.entries.map((e) => e.name), ['two.png']);
});

test('removing a multi-file entry asks Livewire to drop that temporary upload', () => {
    const { c, calls } = component();
    c.add([file('a.txt')]);
    calls.find((x) => x[0] === 'uploadMultiple')[3](['tmpA.txt']);

    c.remove(c.entries[0]);

    assert.deepEqual(calls.at(-1), ['removeUpload', 'formData.docs', 'tmpA.txt']);
    assert.deepEqual(c.entries, []);
    assert.equal(c.status, 'a.txt removed');
});

test('removing the file of a single-file field clears the property; dismissing a rejection does not touch it', () => {
    const { c, calls } = component({ multiple: false, accept: '.png' });
    c.add([file('bad.txt')]);
    c.remove(c.entries[0]);
    assert.equal(calls.some((x) => x[0] === 'set'), false);

    c.add([file('ok.png')]);
    calls.find((x) => x[0] === 'upload')[3]('tmpOk.png');
    c.remove(c.entries[0]);
    assert.deepEqual(calls.at(-1), ['set', 'formData.docs', null]);
});

test('the dropzone hides once the file limit is reached', () => {
    const { c, calls } = component({ maxFiles: 2 });
    assert.equal(c.full, false);
    c.add([file('a.txt'), file('b.txt'), file('c.txt')]);

    assert.equal(c.entries.filter((e) => e.error).length, 1);
    assert.equal(c.full, true);
});

test('files already on the field are listed on init, and leaving the dropzone clears the drag state', () => {
    const { c } = component({ initial: ['livewire-file:abc123.pdf', 'uploads/report.pdf'] });
    assert.deepEqual(c.entries.map((e) => [e.name, e.tmp]), [['abc123.pdf', 'abc123.pdf'], ['report.pdf', null]]);

    c.dragging = true;
    c.onDragLeave({ relatedTarget: null });
    assert.equal(c.dragging, false);
});

test('browse opens the picker, and picking files resets the input so the same file can be chosen again', () => {
    const { c, calls } = component();
    c.browse();
    assert.equal(calls[0][0], 'browse');

    const input = { files: [file('a.txt')], value: 'C:\\fakepath\\a.txt' };
    c.onChange({ target: input });
    assert.equal(input.value, '');
});
