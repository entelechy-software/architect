<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\FieldAccess;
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
 * - Conditionally disabled fields: the submitted value is reverted to whatever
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

            if ($field->isHidden($get)) {
                unset($formData[$name]);

                continue;
            }

            // A permission-denied field was never rendered or loaded, so nothing is reverted:
            // whatever the client sent for it is discarded.
            if (FieldAccess::isDenied($field)) {
                unset($formData[$name]);

                continue;
            }

            if ($field->isDisabled($get)) {
                if (array_key_exists($name, $originalFormData)) {
                    $formData[$name] = $originalFormData[$name];
                } else {
                    unset($formData[$name]);
                }

                continue;
            }

            // The editor's HTML is rendered back as markup, but the browser can send any string
            // in its place, so only an allow-list of tags and attributes is kept.
            if ($field instanceof RichEditor && is_string($formData[$name] ?? null)) {
                $formData[$name] = HtmlSanitizer::clean($formData[$name]);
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
                $names[] = $field->getName();
            }
        }

        return $names;
    }
}
