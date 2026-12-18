export function architectDateRange({ wireField, withTime = false, minDate = null, maxDate = null, locale = null }) {
    const boundDate = (value) => {
        if (!value) return undefined;
        const [year, month, day] = value.split('-').map(Number);
        return new Date(year, month - 1, day);
    };

    return {
        pickers: [],

        init() {
            const value = this.$wire.get(wireField) ?? {};
            const options = {
                enableTime: withTime,
                dateFormat: withTime ? 'd/m/Y H:i' : 'd/m/Y',
                time_24hr: true,
                allowInput: true,
                minDate: boundDate(minDate),
                maxDate: boundDate(maxDate),
                ...(locale !== null ? { locale } : {}),
            };
            for (const key of ['start', 'end']) {
                const picker = window.flatpickr(this.$refs[key], {
                    ...options,
                    ...window.architectDatePickerDialogOptions?.(this.$refs[key]),
                    defaultDate: value[key] || undefined,
                    onChange: (_, date) => {
                        const current = this.$wire.get(wireField) ?? {};
                        const next = { start: current.start || '', end: current.end || '', [key]: date };
                        this.$wire.set(wireField, next.start || next.end ? next : null, false);
                    },
                });
                this.pickers.push(picker);
            }
        },

        destroy() {
            this.pickers.forEach((picker) => picker.destroy());
        },
    };
}
