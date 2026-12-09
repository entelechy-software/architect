{{-- Date range filter — two native date inputs that update together via Alpine. --}}
{{-- Value shape: ['from' => 'Y-m-d', 'to' => 'Y-m-d'] or null --}}
<div
    x-data="{
        update() {
            $wire.call('setFilter', '{{ $filter->name() }}', {
                from: this.$refs.from.value,
                to: this.$refs.to.value
            });
        }
    }"
    class="flex gap-2"
>
    <input
        type="date"
        x-ref="from"
        class="arch-input arch-input-sm"
        x-effect="$el.value = ($wire.filters['{{ $filter->name() }}']?.from ?? '')"
        @change="update()"
        placeholder="{{ __('From') }}"
        aria-label="{{ __('From :label', ['label' => $filter->getLabel()]) }}"
    >
    <input
        type="date"
        x-ref="to"
        class="arch-input arch-input-sm"
        x-effect="$el.value = ($wire.filters['{{ $filter->name() }}']?.to ?? '')"
        @change="update()"
        placeholder="{{ __('To') }}"
        aria-label="{{ __('To :label', ['label' => $filter->getLabel()]) }}"
    >
</div>
