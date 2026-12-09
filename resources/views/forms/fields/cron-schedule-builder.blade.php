@php /** @var \Entelechy\Architect\Forms\Fields\CronScheduleBuilderField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <div class="arch-cron-schedule-builder"
         wire:ignore
         x-data="architectCronScheduleBuilder({
            wireField: @js('formData.'.$field->getName()),
            labels: @js([
                'minute' => __('architect::architect.forms_cron_minute'),
                'hour' => __('architect::architect.forms_cron_hour'),
                'dayOfMonth' => __('architect::architect.forms_cron_day_of_month'),
                'month' => __('architect::architect.forms_cron_month'),
                'dayOfWeek' => __('architect::architect.forms_cron_day_of_week'),
                'next' => __('architect::architect.forms_cron_next_times', ['times' => ':times']),
                'invalidSchedule' => __('architect::architect.forms_cron_invalid_schedule', ['error' => ':error']),
            ]),
         })">
        <div x-ref="builder"></div>
        <p class="arch-field__preview" x-ref="preview"></p>
    </div>
</x-architect::field-wrapper>
