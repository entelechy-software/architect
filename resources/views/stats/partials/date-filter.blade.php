{{--
    Date range filter partial — Flatpickr range input wired to DashboardEngine.

    Variables:
        $dateFrom  string — Y-m-d
        $dateTo    string — Y-m-d
--}}
<label
    x-data="{
        init() {
            flatpickr(this.$refs.dateInput, {
                ...window.architectDatePickerDialogOptions?.(this.$refs.dateInput),
                ...((locale) => locale === null ? {} : { locale })(@js(\Entelechy\Architect\Support\DatePickerLocale::current())),
                mode: 'range',
                dateFormat: 'Y-m-d',
                defaultDate: ['{{ $dateFrom }}', '{{ $dateTo }}'],
                onChange: (selectedDates) => {
                    if (selectedDates.length === 2) {
                        const fmt = d => flatpickr.formatDate(d, 'Y-m-d');
                        $wire.set('dateFrom', fmt(selectedDates[0]));
                        $wire.set('dateTo',   fmt(selectedDates[1]));
                    }
                },
            });
        }
    }"
    class="flex flex-wrap items-center gap-2"
>
    <span class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ __('architect::architect.stats_date_range') }}</span>
    <input
        x-ref="dateInput"
        type="text"
        placeholder="{{ __('architect::architect.stats_select_date_range') }}"
        class="arch-input arch-input-sm arch-date-filter__input"
        readonly
    />
</label>
