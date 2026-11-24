export function architectNumericBounds({ minMessage, maxMessage, decimals = null, precisionMessage }) {
    return {
        message: '',

        enforce(input, final = false) {
            this.message = '';
            if (input.value === '' || !Number.isFinite(input.valueAsNumber)) return;

            const value = input.valueAsNumber;
            if (decimals !== null) {
                const match = input.value.match(/^([+-]?)(\d*)(?:\.(\d*))?(?:e([+-]?\d+))?$/i);
                if (match) {
                    const digits = match[2] + (match[3] ?? '');
                    const point = match[2].length + Number(match[4] ?? 0);
                    const expanded = (match[4] !== undefined && !/[1-9]/.test(digits)) || point < -decimals
                        ? '0.' + '0'.repeat(decimals)
                        : point <= 0
                        ? '0.' + '0'.repeat(-point) + digits
                        : digits.padEnd(point, '0').slice(0, point) + '.' + digits.slice(point);
                    const [whole, fraction = ''] = expanded.split('.');
                    if (fraction.length > decimals || match[4] !== undefined) {
                        input.value = match[1] + whole + (decimals > 0 && fraction.length
                            ? '.' + fraction.slice(0, decimals) : '');
                        this.message = precisionMessage;
                    }
                }
            }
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
