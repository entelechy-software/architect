<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Livewire;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Concerns\ComputesFieldValues;
use Entelechy\Architect\Forms\Concerns\FlattensStructure;
use Entelechy\Architect\Forms\Concerns\RecordsConsent;
use Entelechy\Architect\Forms\Concerns\SanitizesFormData;
use Entelechy\Architect\Forms\Concerns\StoresUploadedFiles;
use Entelechy\Architect\Forms\Concerns\ValidatesFormData;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Events\EventPayload;
use Entelechy\Architect\Forms\Events\FormEvents;
use Entelechy\Architect\Forms\FormKeyRegistry;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Standalone form renderer/validator/submitter.
 *
 * Mounted with the FQCN of a host-app class exposing a static
 * `definition(): ArchitectFormDefinition` method. Blade usage:
 *
 *   {{ '<livewire:architect-form-engine :definition-class="\App\Forms\MemberForm::class" />' }}
 *
 * Note: the toast notification call described in the Phase 4 plan depends
 * on the Notifications subsystem built in Phase 9, which does not exist
 * yet. Until then, FormEngine dispatches the `architect:form:saved`
 * browser event on success so host apps (or a future Architect::toast()
 * listener) can react to it.
 */
class FormEngine extends Component
{
    use ComputesFieldValues;
    use FlattensStructure;
    use RecordsConsent;
    use SanitizesFormData;
    use StoresUploadedFiles;
    use ValidatesFormData;
    use WithFileUploads;

    /** @var class-string */
    public string $definitionClass;

    /**
     * Values the host gave the form when it mounted it (a record id, a date, a mode), passed to the definition class's
     * `definition()`. Locked: the browser can read them but never change them, so the definition can trust them as long
     * as it still checks that the record belongs to the signed-in user.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $context = [];

    /** @var array<string, mixed> */
    public array $formData = [];

    /**
     * Snapshot of formData immediately after mount()'s initial fill, before
     * any user interaction. Used by SanitizesFormData to revert
     * disabled/permission-gated fields to their pre-existing value rather
     * than trusting whatever the client submitted for them. Public so it survives
     * between requests, and locked so the browser cannot rewrite the revert target.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $originalFormData = [];

    /**
     * Top-level formData keys the server seeded at mount (declared fields, fill() data).
     * Locked so the browser cannot extend it; keys outside it are dropped on submit.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $seededKeys = [];

    public bool $submitting = false;

    public bool $justSaved = false;

    /**
     * @param  class-string  $definitionClass
     * @param  array<string, mixed>  $context
     */
    public function mount(string $definitionClass, array $context = []): void
    {
        $this->definitionClass = $definitionClass;
        $this->context = $context;
        $definition = $this->resolveDefinition();

        app(FormKeyRegistry::class)->register($definition->key, $definitionClass);

        foreach ($this->flattenFields($definition->structure) as $field) {
            $this->formData[$field->getName()] = $field->getDefault();

            foreach ($this->companionKeys($field) as $companion) {
                $this->formData[$companion] = null;
            }
        }

        if ($definition->fillData !== null) {
            $this->applyFillData($definition->fillData);
        }

        // A consent box starts ticked only for someone who has agreed to the version this form presents.
        foreach ($this->consentDefaults($definition->structure, $this->formData) as $name => $agreed) {
            $this->formData[$name] = $agreed;
        }

        // Values of fields the user may not access must never reach the browser.
        foreach ($this->permissionDeniedFieldNames($definition->structure) as $deniedName) {
            unset($this->formData[$deniedName]);
        }
        $this->formData = $this->withoutDeniedRowValues($definition->structure, $this->formData);
        $this->recomputeFields($definition->structure);

        $this->originalFormData = $this->formData;
        $this->seededKeys = array_keys($this->formData);
    }

    public function submit(): void
    {
        $definition = $this->resolveDefinition();
        $this->formData = $this->sanitizeAgainstFields($definition->structure, $this->formData, $this->originalFormData, $this->allowedKeys());
        $this->recomputeFields($definition->structure);
        $rules = $this->rulesForStructure($definition->structure);
        $this->validate($rules, [], $this->validationLabels($definition->structure));
        $this->assertConsentCanBeRecorded($definition->structure, $this->formData);

        $this->submitting = true;

        if ($definition->beforeSave !== null) {
            ($definition->beforeSave)($this->formData);
        }

        $data = $this->withStoredUploads($definition->structure, $this->formData);

        try {
            if ($definition->saveUsing !== null) {
                ($definition->saveUsing)($data);
            }
        } catch (\Throwable $e) {
            $this->submitting = false;

            if ($definition->onSaveFailure !== null) {
                ($definition->onSaveFailure)($e);
            }

            throw $e;
        }

        $this->recordConsents($definition->structure, $data);

        if ($definition->afterSave !== null) {
            ($definition->afterSave)($data);
        }

        $this->submitting = false;
        $this->justSaved = true;

        if ($definition->onSaveSuccess !== null) {
            ($definition->onSaveSuccess)($data);
        }

        $this->dispatch(FormEvents::SAVED, ...EventPayload::make($definition->key));

        if ($definition->onSavedDispatchEvent !== null) {
            $this->dispatch(
                $definition->onSavedDispatchEvent,
                ...EventPayload::make($definition->key, $definition->onSavedDispatchPayload)
            );
        }

        if ($definition->redirectAfterSave !== null) {
            $this->redirectRoute($definition->redirectAfterSave);
        }
    }

    /** Called by wire:poll when autosave is configured. */
    public function autosave(): void
    {
        $definition = $this->resolveDefinition();

        if ($definition->autosaveInterval === null) {
            return;
        }

        $this->formData = $this->sanitizeAgainstFields($definition->structure, $this->formData, $this->originalFormData, $this->allowedKeys());
        $this->recomputeFields($definition->structure);
        $rules = $this->rulesForStructure($definition->structure);

        try {
            $this->validate($rules, [], $this->validationLabels($definition->structure));
        } catch (ValidationException) {
            // Autosave silently skips invalid state.
            return;
        }

        if ($definition->beforeSave !== null) {
            ($definition->beforeSave)($this->formData);
        }

        $data = $this->withStoredUploads($definition->structure, $this->formData, store: false);

        try {
            if ($definition->saveUsing !== null) {
                ($definition->saveUsing)($data);
            }
        } catch (\Throwable $e) {
            // Autosave failures are non-blocking by design (see
            // FORMS_FEATURE_PLAN.md Phase 5) — surfaced via the failure
            // hook if registered, but never thrown to disrupt the poll.
            if ($definition->onSaveFailure !== null) {
                ($definition->onSaveFailure)($e);
            }

            return;
        }

        if ($definition->afterSave !== null) {
            ($definition->afterSave)($data);
        }

        if ($definition->onSaveSuccess !== null) {
            ($definition->onSaveSuccess)($data);
        }

        $this->dispatch(FormEvents::AUTOSAVED, ...EventPayload::make($definition->key));
    }

    private function resolveDefinition(): ArchitectFormDefinition
    {
        $class = $this->definitionClass;

        if (! class_exists($class) || ! is_subclass_of($class, ProvidesFormDefinition::class)) {
            throw new \LogicException("FormEngine: '{$class}' must implement ".ProvidesFormDefinition::class);
        }

        // A form opts into the mounting page's context by declaring definition(array $context = []) — see
        // ProvidesFormDefinition. The interface itself declares no parameter, so that call is made reflectively.
        $method = new \ReflectionMethod($class, 'definition');
        $definition = $method->getNumberOfParameters() > 0 ? $method->invoke(null, $this->context) : $class::definition();

        if (! $definition instanceof ArchitectFormDefinition) {
            throw new \LogicException("FormEngine: {$class}::definition() must return an ".ArchitectFormDefinition::class);
        }

        return $definition;
    }

    /**
     * @return array<int, string>|null
     */
    private function allowedKeys(): ?array
    {
        return $this->seededKeys !== [] ? $this->seededKeys : null;
    }

    private function applyFillData(mixed $data): void
    {
        $source = is_object($data) ? (method_exists($data, 'toArray') ? $data->toArray() : (array) $data) : (array) $data;
        $this->formData = array_merge($this->formData, $source);
    }

    public function render(): View
    {
        $definition = $this->resolveDefinition();
        $this->recomputeFields($definition->structure);
        $get = fn (string $field): mixed => data_get($this->formData, $field);

        return view('architect::forms.engine', [
            'definition' => $definition,
            'get' => $get,
            'computedDependencies' => $this->computedDependencyNames($definition->structure),
            'consentInfo' => $this->consentInfo($definition->structure, $this->formData),
        ]);
    }
}
