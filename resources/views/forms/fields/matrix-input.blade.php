@php /** @var \Entelechy\Architect\Forms\Fields\MatrixInputField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <table class="arch-matrix-input">
        <thead>
            <tr>
                <th scope="col"><span class="arch-sr-only">{{ $field->getLabel() }}</span></th>
                @foreach ($field->getColumns() as $column)
                    <th scope="col">{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($field->getRows() as $row)
                <tr>
                    <th scope="row">{{ $row }}</th>
                    @foreach ($field->getColumns() as $column)
                        <td>
                            <input type="radio"
                                   aria-label="{{ $row }}: {{ $column }}"
                                   name="formData.{{ $field->getName() }}.{{ $row }}"
                                   value="{{ $column }}"
                                   wire:model="formData.{{ $field->getName() }}.{{ $row }}">
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</x-architect::field-wrapper>
