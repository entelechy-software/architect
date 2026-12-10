@php /** @var \Entelechy\Architect\Forms\Fields\PermissionMatrixField $field */ @endphp
<x-architect::field-wrapper :field="$field">
    <table class="arch-permission-matrix">
        <thead>
            <tr>
                <th scope="col"><span class="arch-sr-only">{{ $field->getLabel() }}</span></th>
                @foreach ($field->getActions() as $action)
                    <th scope="col">{{ ucfirst($action) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($field->getResources() as $resource)
                <tr>
                    <th scope="row">{{ $resource }}</th>
                    @foreach ($field->getActions() as $action)
                        <td>
                            <input type="checkbox" aria-label="{{ $resource }}: {{ ucfirst($action) }}" wire:model="formData.{{ $field->getName() }}.{{ $resource }}.{{ $action }}">
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</x-architect::field-wrapper>
