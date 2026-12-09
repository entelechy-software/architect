<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\ArchitectField;
use Entelechy\Architect\Forms\Contracts\LocksSubmittedValue;
use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\FieldAccess;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\RichEditor;
use Entelechy\Architect\Forms\Support\HtmlSanitizer;

/**
 * Server-side anti-tamper enforcement for form submission (Phase 1 security
 * boundaries — see FORMS_FEATURE_PLAN.md Architectural Principle "Security
 * is server authoritative").
 *
 * Client-submitted formData is never trusted for fields that the server
 * considers hidden, disabled, or permission-gated at the moment of
 * submission — a user cannot use devtools to un-hide/un-disable a field
 * and smuggle a value through:
 *
 * - Conditionally hidden fields (->hidden() evaluates true): the submitted
 *   value is dropped entirely. A hidden field's data is not meaningful in
 *   that state.
 * - Conditionally disabled and read-only fields: the submitted value is reverted to whatever
 *   the field held immediately after mount (from fill()/defaults), not simply
 *   dropped — these are typically legitimate persisted values the field
 *   just shouldn't have been editable for this state.
 * - Fields gated by ->permission() the current user lacks: never rendered or
 *   loaded (see FieldAccess), and any submitted value is dropped.
 * - RichEditor HTML: reduced to an allow-list of tags/attributes (see HtmlSanitizer), so a
 *   tampered payload cannot smuggle script or event handlers into stored markup.
 * - Undeclared keys: when $allowedKeys is supplied, any top-level key the
 *   client introduced that was not present when the server mounted the form
 *   (declared fields, fill() data, restored drafts) is dropped, so a user
 *   cannot add `is_admin` to the payload handed to saveUsing().
 *
 * Requires the consuming class to also `use FlattensStructure`.
 */
trait SanitizesFormData
{
    /**
     * @param  array<int, StructureItem>  $structure
     * @param  array<string, mixed>  $formData
     * @param  array<string, mixed>  $originalFormData  Snapshot captured right after mount(), before any user interaction.
     * @param  array<int, string>|null  $allowedKeys  Top-level keys the server seeded at mount; null skips the check.
     * @return array<string, mixed>
     */
    protected function sanitizeAgainstFields(array $structure, array $formData, array $originalFormData, ?array $allowedKeys = null): array
    {
        if ($allowedKeys !== null) {
            $formData = array_intersect_key($formData, array_flip($allowedKeys));
        }

        $get = fn (string $f): mixed => data_get($formData, $f);

        foreach ($this->flattenFields($structure) as $field) {
            $name = $field->getName();
            $owned = [$name, ...$this->companionKeys($field)];

            if ($field->isHidden($get)) {
                $formData = array_diff_key($formData, array_flip($owned));

                continue;
            }

            // A permission-denied field was never rendered or loaded, so nothing is reverted:
            // whatever the client sent for it is discarded.
            if (FieldAccess::isDenied($field)) {
                $formData = array_diff_key($formData, array_flip($owned));

                continue;
            }

            if ($field->isDisabled($get) || (method_exists($field, 'isReadOnly') && $field->isReadOnly($get))) {
                foreach ($owned as $key) {
                    if (array_key_exists($key, $originalFormData)) {
                        $formData[$key] = $originalFormData[$key];
                    } else {
                        unset($formData[$key]);
                    }
                }

                continue;
            }

            // Individually locked options (disabled tree nodes or transfer items) keep their mounted state.
            if ($field instanceof LocksSubmittedValue && array_key_exists($name, $formData)) {
                $formData[$name] = $field->lockSubmittedValue($formData[$name], $originalFormData[$name] ?? null, $get);
            }

            // The editor's HTML is rendered back as markup, but the browser can send any string
            // in its place, so only an allow-list of tags and attributes is kept.
            if ($field instanceof RichEditor && is_string($formData[$name] ?? null)) {
                $formData[$name] = HtmlSanitizer::clean($formData[$name]);
            }

            // Rows of a Repeater/Builder hold sub-fields that need the same treatment.
            if (array_key_exists($name, $formData)) {
                $formData[$name] = $this->sanitizeRowValue($field, $formData[$name], cleanHtml: true);
            }
        }

        return $formData;
    }

    /**
     * Names of the fields the current user is not permitted to access.
     *
     * @param  array<int, StructureItem>  $structure
     * @return array<int, string>
     */
    protected function permissionDeniedFieldNames(array $structure): array
    {
        $names = [];

        foreach ($this->flattenFields($structure) as $field) {
            if (FieldAccess::isDenied($field)) {
                $names = [...$names, $field->getName(), ...$this->companionKeys($field)];
            }
        }

        return $names;
    }

    /**
     * Removes the values of permission-denied sub-fields from Repeater/Builder rows, so they never
     * reach the browser (used when the form is first filled).
     *
     * @param  array<int, StructureItem>  $structure
     * @param  array<string, mixed>  $formData
     * @return array<string, mixed>
     */
    protected function withoutDeniedRowValues(array $structure, array $formData): array
    {
        foreach ($this->flattenFields($structure) as $field) {
            if (array_key_exists($field->getName(), $formData)) {
                $formData[$field->getName()] = $this->sanitizeRowValue($field, $formData[$field->getName()], cleanHtml: false);
            }
        }

        return $formData;
    }

    /**
     * Applies sub-field access rules to the rows of a Repeater, Builder or BlockEditor, recursing into
     * nested repeaters: denied sub-fields are dropped, and (when $cleanHtml) RichEditor HTML is sanitised.
     * Other keys in a row are left alone, since rows legitimately carry keys such as a record `id`.
     */
    private function sanitizeRowValue(ArchitectField $field, mixed $value, bool $cleanHtml): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if ($field instanceof Repeater) {
            return array_map(
                fn (mixed $row): mixed => is_array($row) ? $this->sanitizeRow($field->getStructure(), $row, $cleanHtml) : $row,
                $value,
            );
        }

        if ($field instanceof Builder) {
            return array_map(function (mixed $row) use ($field, $cleanHtml): mixed {
                if (! is_array($row)) {
                    return $row;
                }

                foreach ($field->getBlocks() as $block) {
                    if ($block->getName() === ($row['__type'] ?? null)) {
                        return $this->sanitizeRow($block->getStructure(), $row, $cleanHtml);
                    }
                }

                return $row;
            }, $value);
        }

        return $value;
    }

    /**
     * @param  array<int, StructureItem>  $structure
     * @param  array<mixed>  $row
     * @return array<mixed>
     */
    private function sanitizeRow(array $structure, array $row, bool $cleanHtml): array
    {
        foreach ($this->flattenFields($structure) as $sub) {
            $name = $sub->getName();

            if (FieldAccess::isDenied($sub)) {
                unset($row[$name]);

                continue;
            }

            if (! array_key_exists($name, $row)) {
                continue;
            }

            $row[$name] = $cleanHtml && $sub instanceof RichEditor && is_string($row[$name])
                ? HtmlSanitizer::clean($row[$name])
                : $this->sanitizeRowValue($sub, $row[$name], $cleanHtml);
        }

        return $row;
    }
}
