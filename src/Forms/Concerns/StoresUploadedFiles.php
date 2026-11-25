<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\Fields\FileUpload;
use Illuminate\Http\UploadedFile;

/**
 * Turns the temporary uploads held in the form data into stored paths for the FileUpload fields that
 * opted in with storeTo(). Works on a copy: the component keeps its uploads, so a failed save can be
 * retried without the field suddenly holding strings.
 *
 * Requires the consuming class to also `use FlattensStructure`.
 */
trait StoresUploadedFiles
{
    /**
     * @param  array<int, StructureItem>  $structure
     * @param  array<string, mixed>  $formData
     * @param  bool  $store  False for repeated saves such as autosave: such fields are left out instead of stored again.
     * @return array<string, mixed>
     */
    protected function withStoredUploads(array $structure, array $formData, bool $store = true): array
    {
        foreach ($this->flattenFields($structure) as $field) {
            if (! $field instanceof FileUpload || $field->getStoreDirectory() === null || ! array_key_exists($field->getName(), $formData)) {
                continue;
            }

            if (! $store) {
                unset($formData[$field->getName()]);

                continue;
            }

            $formData[$field->getName()] = $this->storeUpload($field, $formData[$field->getName()]);
        }

        return $formData;
    }

    private function storeUpload(FileUpload $field, mixed $value): mixed
    {
        $directory = (string) $field->getStoreDirectory();
        $disk = $field->getDisk();

        if ($value instanceof UploadedFile) {
            return $value->store($directory, $disk);
        }

        if (is_array($value)) {
            return array_values(array_map(
                static fn (mixed $item): mixed => $item instanceof UploadedFile ? $item->store($directory, $disk) : $item,
                $value,
            ));
        }

        return $value;
    }
}
