<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Concerns;

use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Consent\ConsentRequirement;
use Entelechy\Architect\Access\Consent\ConsentStatus;
use Entelechy\Architect\Forms\Contracts\ArchitectField;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes the consent ledger for the fields of a form that declare `requiresConsent()`. Needs FlattensStructure.
 *
 * The form engine uses it three ways: at mount the box starts ticked only for a subject who has agreed to the current
 * version; before a save it refuses a signed-out visitor (there is no one to record consent against); after a save it
 * records what the boxes now say.
 */
trait RecordsConsent
{
    /**
     * @param  array<int, mixed>  $structure
     * @return array<string, ConsentRequirement> field name => requirement
     */
    protected function consentFields(array $structure): array
    {
        $found = [];

        foreach ($this->flattenFields($structure) as $field) {
            $requirement = $this->requirementOf($field);

            if ($requirement !== null) {
                $found[$field->getName()] = $requirement;
            }
        }

        return $found;
    }

    /**
     * The starting value of each consent box: ticked when the subject has agreed to the version this form presents.
     *
     * @param  array<int, mixed>  $structure
     * @param  array<string, mixed>  $formData
     * @return array<string, bool>
     */
    protected function consentDefaults(array $structure, array $formData): array
    {
        $defaults = [];

        foreach ($this->consentFields($structure) as $name => $requirement) {
            $subject = $requirement->resolveSubject($formData);
            $defaults[$name] = $subject !== null && app(ConsentManager::class)->has($subject, $requirement->policy, $requirement->version);
        }

        return $defaults;
    }

    /**
     * What each consent field shows beside its box.
     *
     * @param  array<int, mixed>  $structure
     * @param  array<string, mixed>  $formData
     * @return array<string, array{status: string, label: string, text: string, url: ?string, since: ?string, recordedVersion: ?string, currentVersion: ?string}>
     */
    protected function consentInfo(array $structure, array $formData): array
    {
        $manager = app(ConsentManager::class);
        $info = [];

        foreach ($this->consentFields($structure) as $name => $requirement) {
            $subject = $requirement->resolveSubject($formData);
            $policy = $manager->policy($requirement->policy);
            $latest = $subject === null ? null : $manager->latest($subject, $requirement->policy);

            $info[$name] = [
                'status' => ($subject === null ? ConsentStatus::None : $manager->status($subject, $requirement->policy, $requirement->version))->value,
                'label' => $policy->label ?? $requirement->policy,
                'text' => $policy->text ?? '',
                'url' => $policy?->url,
                'since' => $latest?->granted_at?->toDayDateTimeString(),
                'recordedVersion' => $latest?->version,
                'currentVersion' => $manager->currentVersion($requirement->policy, $requirement->version),
            ];
        }

        return $info;
    }

    /**
     * Refuses a submit that would have to record consent for a user who is not signed in.
     *
     * @param  array<int, mixed>  $structure
     * @param  array<string, mixed>  $formData
     */
    protected function assertConsentCanBeRecorded(array $structure, array $formData): void
    {
        foreach ($this->consentFields($structure) as $name => $requirement) {
            if (! $requirement->actsForSomeoneElse() && ArchitectUser::current() === null && ! empty($formData[$name])) {
                throw ValidationException::withMessages(["formData.{$name}" => 'Sign in to record your consent.']);
            }
        }
    }

    /**
     * Records what the boxes say: a ticked box adds a record for the version presented (nothing when already held), an
     * unticked one withdraws a consent the subject held.
     *
     * @param  array<int, mixed>  $structure
     * @param  array<string, mixed>  $data  the submitted form data, after the save
     */
    protected function recordConsents(array $structure, array $data): void
    {
        $manager = app(ConsentManager::class);
        $actor = ArchitectUser::current();

        foreach ($this->consentFields($structure) as $name => $requirement) {
            $subject = $requirement->resolveSubject($data);
            $ticked = filter_var($data[$name] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($subject === null) {
                if ($ticked || $requirement->required) {
                    throw new \LogicException("Consent field '{$name}' could not be recorded: its subject is empty. Return the model the consent belongs to from the closure given to requiresConsent(subject: ...).");
                }

                continue;
            }

            $context = ['source' => 'form'];

            if ($requirement->actsForSomeoneElse() && $actor !== null && $manager->subjectKey($actor) !== null) {
                $context['recorded_by'] = implode(':', (array) $manager->subjectKey($actor));
            }

            if ($ticked) {
                $manager->grant($subject, $requirement->policy, $requirement->version, $context);
            } else {
                $manager->withdraw($subject, $requirement->policy);
            }
        }
    }

    private function requirementOf(ArchitectField $field): ?ConsentRequirement
    {
        return method_exists($field, 'getConsent') ? $field->getConsent() : null;
    }
}
