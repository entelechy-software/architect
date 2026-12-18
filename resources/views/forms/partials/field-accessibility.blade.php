@php
    $descriptionIds = $extraDescriptionIds ?? [];
    if (method_exists($field, 'getAppend') && $field->getAppend() !== null) array_unshift($descriptionIds, 'field-'.$field->getName().'-append');
    if (method_exists($field, 'getSuffix') && $field->getSuffix() !== null) array_unshift($descriptionIds, 'field-'.$field->getName().'-suffix');
    if ($field->getHint() !== null) $descriptionIds[] = 'field-'.$field->getName().'-hint';
    if ($errors->has('formData.'.$field->getName())) $descriptionIds[] = 'field-'.$field->getName().'-error';
    if ($descriptionIds !== []) echo ' aria-describedby="'.e(implode(' ', $descriptionIds)).'"';
    if ($errors->has('formData.'.$field->getName())) echo ' aria-invalid="true"';
    if (($includeRequired ?? true) && $field->isRequired()) echo ' aria-required="true"';
@endphp
