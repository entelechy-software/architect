import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    ARCHITECT_QUESTIONNAIRE_OTHER as OTHER, architectQuestionnaireBlank, architectQuestionnaireCollect, architectQuestionnaireProblem, architectQuestionnaireValue,
} from '../../resources/js/components/architectQuestionnaire.js';

const single = { name: 's', type: 'single', required: true, choices: [{ value: 'a' }] };
const multiple = { name: 'm', type: 'multiple', required: false, choices: [{ value: 'x' }, { value: 'y' }] };
const text = { name: 't', type: 'text', required: false, maxLength: 5 };

test('answers become plain values: a choice, a list, or text, with the other answer standing in for its marker', () => {
    assert.equal(architectQuestionnaireValue(single, { choice: 'a', other: '' }), 'a');
    assert.equal(architectQuestionnaireValue(single, { choice: OTHER, other: ' mine ' }), 'mine');
    assert.equal(architectQuestionnaireValue(single, architectQuestionnaireBlank(single)), null);
    assert.deepEqual(architectQuestionnaireValue(multiple, { choices: ['x', OTHER], other: 'z' }), ['x', 'z']);
    assert.equal(architectQuestionnaireValue(multiple, architectQuestionnaireBlank(multiple)), null);
    assert.equal(architectQuestionnaireValue(text, { text: '  hi ' }), 'hi');
});

test('a required question needs an answer, an other answer needs text, and text has a limit', () => {
    assert.match(architectQuestionnaireProblem(single, { choice: null, other: '' }), /./);
    assert.equal(architectQuestionnaireProblem(single, { choice: 'a', other: '' }), null);
    assert.match(architectQuestionnaireProblem(single, { choice: OTHER, other: ' ' }), /./);
    assert.equal(architectQuestionnaireProblem(multiple, { choices: [], other: '' }), null, 'optional and empty is fine');
    assert.match(architectQuestionnaireProblem(multiple, { choices: [OTHER], other: '' }), /./);
    assert.match(architectQuestionnaireProblem(text, { text: 'toolong' }, { tooLong: 'max :max' }), /max 5/);
});

test('collecting gives every answer by name and lists the skipped questions as null', () => {
    const answers = { s: { choice: 'a', other: '' }, m: { choices: ['y'], other: '' }, t: { text: 'x' } };
    assert.deepEqual(architectQuestionnaireCollect([single, multiple, text], answers, ['t']), { answers: { s: 'a', m: ['y'], t: null }, skipped: ['t'] });
});
