export function architectNumericBounds({ minMessage, maxMessage }) {
    return {
        message: '',

        enforce(input, final = false) {
            this.message = '';
            if (input.value === '' || !Number.isFinite(input.valueAsNumber)) return;

            const value = input.valueAsNumber;
            if (input.max !== '' && value > Number(input.max)) {
                input.value = input.max;
                this.message = maxMessage;
            } else if (input.min !== '' && value < Number(input.min)
                && (final || Number(input.min) === 0)) {
                input.value = input.min;
                this.message = minMessage;
            }
        },
    };
}
