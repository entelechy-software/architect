/**
 * Questionnaire: questions asked one at a time, as single choice, multiple choice or free text, with an optional
 * "other" answer, skipping, progress and validation.
 *
 * Used by <x-architect::questionnaire>. Choices are native radios and checkboxes, so keyboard and assistive technology work
 * as usual; digits 1-9 also pick the nth choice while focus is not in a text field. The host owns what happens to the
 * answers: they are dispatched as architect:questionnaire:submit (and posted by hidden inputs, or sent to a Livewire method).
 */

import { architectFocusWhenReady } from './architectFocus.js';

export const ARCHITECT_QUESTIONNAIRE_OTHER = '__other__';

/** An empty answer for a question. */
export function architectQuestionnaireBlank(item) {
    if (item.type === 'multiple') return { choices: [], other: '' };
    if (item.type === 'single') return { choice: null, other: '' };

    return { text: '' };
}

/** The answer as the plain value the host receives, or null when there is none. Pure. */
export function architectQuestionnaireValue(item, answer) {
    if (item.type === 'text') return answer.text.trim() === '' ? null : answer.text.trim();
    if (item.type === 'single') {
        if (answer.choice === null) return null;
        if (answer.choice === ARCHITECT_QUESTIONNAIRE_OTHER) return answer.other.trim() === '' ? null : answer.other.trim();

        return answer.choice;
    }

    const values = answer.choices.filter((choice) => choice !== ARCHITECT_QUESTIONNAIRE_OTHER);
    if (answer.choices.includes(ARCHITECT_QUESTIONNAIRE_OTHER) && answer.other.trim() !== '') values.push(answer.other.trim());

    return values.length === 0 ? null : values;
}

/** The problem with an answer, or null when it is acceptable. A skipped optional question is acceptable. Pure. */
export function architectQuestionnaireProblem(item, answer, messages = {}) {
    const value = architectQuestionnaireValue(item, answer);
    const chosenOtherEmpty = (item.type === 'single' && answer.choice === ARCHITECT_QUESTIONNAIRE_OTHER)
        || (item.type === 'multiple' && answer.choices.includes(ARCHITECT_QUESTIONNAIRE_OTHER));
    if (chosenOtherEmpty && answer.other.trim() === '') return messages.otherEmpty ?? 'Write your answer.';
    if (item.required && value === null) return item.type === 'text' ? (messages.textRequired ?? 'Write an answer.') : (messages.choiceRequired ?? 'Choose an answer.');
    if (item.type === 'text' && item.maxLength && answer.text.length > item.maxLength) return (messages.tooLong ?? 'Too long.').replace(':max', String(item.maxLength));

    return null;
}

/** All answers by question name, with the names of skipped questions. Pure. */
export function architectQuestionnaireCollect(items, answers, skipped) {
    const collected = {};
    items.forEach((item) => {
        collected[item.name] = skipped.includes(item.name) ? null : architectQuestionnaireValue(item, answers[item.name]);
    });

    return { answers: collected, skipped: items.filter((item) => skipped.includes(item.name)).map((item) => item.name) };
}

export function architectQuestionnaire({ name = '', items = [], action = null, messages = {} } = {}) {
    const blank = {};
    items.forEach((item) => { blank[item.name] = architectQuestionnaireBlank(item); });

    return {
        index: 0,
        answers: blank,
        skipped: [],
        error: null,
        done: false,
        announcement: '',
        OTHER: ARCHITECT_QUESTIONNAIRE_OTHER,

        get item() {
            return items[this.index];
        },

        get last() {
            return this.index === items.length - 1;
        },

        get progress() {
            return (messages.progress ?? ':current of :total').replace(':current', String(this.index + 1)).replace(':total', String(items.length));
        },

        // Moves to a question and puts focus on its first control, so a keyboard user continues where the new question starts.
        go(index) {
            this.index = index;
            this.error = null;
            this.announcement = this.progress;
            this.$nextTick(() => architectFocusWhenReady(() => this.$root.querySelector(`[data-question="${items[index].name}"] input:not([type="hidden"]), [data-question="${items[index].name}"] textarea`)));
        },

        next() {
            const problem = architectQuestionnaireProblem(this.item, this.answers[this.item.name], messages);
            if (problem !== null) {
                this.error = problem;
                return;
            }
            this.skipped = this.skipped.filter((entry) => entry !== this.item.name);
            if (this.last) this.submit();
            else this.go(this.index + 1);
        },

        skip() {
            if (this.item.required) return;
            this.answers[this.item.name] = architectQuestionnaireBlank(this.item);
            if (!this.skipped.includes(this.item.name)) this.skipped.push(this.item.name);
            if (this.last) this.submit();
            else this.go(this.index + 1);
        },

        previous() {
            if (this.index > 0) this.go(this.index - 1);
        },

        submit() {
            const result = architectQuestionnaireCollect(items, this.answers, this.skipped);
            this.done = true;
            this.announcement = messages.done ?? '';
            this.$dispatch('architect:questionnaire:submit', { name, ...result });
            if (action && this.$wire) this.$wire.call(action, result.answers);
        },

        // Digits pick the nth choice, unless the reader is typing.
        shortcut(event) {
            if (event.ctrlKey || event.metaKey || event.altKey || !/^[1-9]$/.test(event.key)) return;
            if (event.target.matches('textarea, input[type="text"]')) return;
            const item = this.item;
            if (item.type === 'text') return;
            const choice = item.choices[Number(event.key) - 1];
            if (!choice) return;
            event.preventDefault();
            const answer = this.answers[item.name];
            if (item.type === 'single') answer.choice = choice.value;
            else answer.choices = answer.choices.includes(choice.value) ? answer.choices.filter((entry) => entry !== choice.value) : [...answer.choices, choice.value];
            this.error = null;
        },

        fields() {
            const fields = [];
            items.forEach((item) => {
                const value = this.skipped.includes(item.name) ? null : architectQuestionnaireValue(item, this.answers[item.name]);
                if (Array.isArray(value)) value.forEach((entry) => fields.push({ name: `${name}[${item.name}][]`, value: entry }));
                else if (value !== null) fields.push({ name: `${name}[${item.name}]`, value });
            });

            return fields;
        },
    };
}

export function registerArchitectQuestionnaire(Alpine) {
    Alpine.data('architectQuestionnaire', architectQuestionnaire);
}
