<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Livewire;

use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Concerns\ComputesFieldValues;
use Entelechy\Architect\Forms\Concerns\FlattensStructure;
use Entelechy\Architect\Forms\Concerns\RecordsConsent;
use Entelechy\Architect\Forms\Concerns\SanitizesFormData;
use Entelechy\Architect\Forms\Concerns\StoresUploadedFiles;
use Entelechy\Architect\Forms\Concerns\ValidatesFormData;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Contracts\StructureItem;
use Entelechy\Architect\Forms\Contracts\WizardDraftStore;
use Entelechy\Architect\Forms\Events\EventPayload;
use Entelechy\Architect\Forms\Events\FormEvents;
use Entelechy\Architect\Forms\FormKeyRegistry;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Multi-step wizard form engine.
 *
 * Mounted with the FQCN of a host-app class exposing a static
 * `definition(): ArchitectWizardDefinition` method. Blade usage:
 *
 *   <livewire:architect-wizard-engine definition-class="\App\Wizards\OnboardingWizard" />
 *
 * Registration: 'architect-wizard-engine'
 *
 * Navigation is id-based (see ArchitectWizardDefinition/WizardGraph) rather
 * than index-based, so branching, deep links, and draft resume all target
 * stable step ids instead of positions that shift under branching.
 */
class WizardEngine extends Component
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
     * Reflected in the URL as ?step=... (except when it equals the empty
     * string, i.e. before mount() sets an initial value) so a specific
     * wizard step can be deep-linked to and survives a page reload
     * (FORMS_FEATURE_PLAN.md Phase 5, "Deep links to forms and wizard
     * steps"). Livewire hydrates #[Url] properties before mount() runs,
     * so mount() below honors an incoming URL value when it names a real
     * step, falling back to the definition's first step otherwise.
     */
    #[Url(as: 'step', except: '')]
    public string $currentStepId = '';

    /** @var list<string> Visited step ids, in order — used by previousStep() since branching means "previous" is not simply "index - 1". */
    public array $history = [];

    /** @var array<string, mixed> */
    public array $formData = [];

    /**
     * Snapshot of formData taken at mount() and refreshed after every
     * successful draft save. Used both by SanitizesFormData (anti-tamper
     * revert target) and by isDirty() (dirty-navigation guard).
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $originalFormData = [];

    /**
     * Top-level formData keys the server seeded at mount (every step's fields, restored draft).
     * Locked so the browser cannot extend it; keys outside it are dropped on submit.
     *
     * @var array<int, string>
     */
    #[Locked]
    public array $seededKeys = [];

    public bool $completed = false;

    /** @param  class-string  $definitionClass */
    public function mount(string $definitionClass): void
    {
        $this->definitionClass = $definitionClass;
        $definition = $this->resolveDefinition();

        app(FormKeyRegistry::class)->register($definition->key, $definitionClass);

        // Pre-fill all fields from all steps with their defaults.
        foreach ($definition->steps as $step) {
            foreach ($this->flattenFields($step['structure']) as $field) {
                $this->formData[$field->getName()] = $field->getDefault();

                foreach ($this->companionKeys($field) as $companion) {
                    $this->formData[$companion] = null;
                }
            }
        }

        foreach ($this->consentDefaults($this->allStructure($definition), $this->formData) as $name => $agreed) {
            $this->formData[$name] = $agreed;
        }

        // Honor a step id already hydrated from the URL (deep link) if it
        // names a real step; otherwise start from the beginning as before.
        if ($this->currentStepId === '' || $definition->findStep($this->currentStepId) === null) {
            $this->currentStepId = (string) $definition->firstStepId();
        }

        $this->history = $this->currentStepId !== '' ? [$this->currentStepId] : [];

        if ($definition->draftsEnabled) {
            $draft = $this->loadDraft($definition);

            if ($draft !== null) {
                /** @var array<string, mixed> $draftFormData */
                $draftFormData = $draft['form_data'] ?? [];
                $this->formData = array_merge($this->formData, $draftFormData);

                $draftStepId = $draft['current_step_id'] ?? null;

                if (
                    $definition->resumeToStepFromDraft
                    && is_string($draftStepId)
                    && $definition->findStep($draftStepId) !== null
                ) {
                    $this->currentStepId = $draftStepId;
                    /** @var list<string> $draftHistory */
                    $draftHistory = $draft['history'] ?? [$draftStepId];
                    $this->history = $draftHistory;
                }
            }
        }

        // Values of fields the user may not access must never reach the browser, even from a draft.
        foreach ($definition->steps as $step) {
            foreach ($this->permissionDeniedFieldNames($step['structure']) as $deniedName) {
                unset($this->formData[$deniedName]);
            }
            $this->formData = $this->withoutDeniedRowValues($step['structure'], $this->formData);
        }

        $this->recomputeFields($this->allStructure($definition));

        $this->originalFormData = $this->formData;
        $this->seededKeys = array_keys($this->formData);

        $this->dispatch(
            FormEvents::WIZARD_STEP_ENTERED,
            ...EventPayload::make($definition->key, ['step_id' => $this->currentStepId])
        );
    }

    public function nextStep(): void
    {
        $definition = $this->resolveDefinition();
        $step = $definition->findStep($this->currentStepId);

        if ($step === null) {
            return;
        }

        $this->formData = $this->sanitizeAgainstFields($step['structure'], $this->formData, $this->originalFormData, $this->allowedKeys());
        $this->recomputeFields($this->allStructure($definition));

        $this->validate($this->rulesForStructure($step['structure']), [], $this->validationLabels($step['structure']));

        if ($definition->onStepValidated !== null) {
            ($definition->onStepValidated)($this->currentStepId, $this->formData);
        }

        $this->dispatch(
            FormEvents::WIZARD_STEP_VALIDATED,
            ...EventPayload::make($definition->key, ['step_id' => $this->currentStepId])
        );

        $nextId = $definition->graph->nextStepId($this->currentStepId, $this->formData);

        if ($nextId === null) {
            // Either already the last step, or a branch decision field has
            // no mapped value yet — nothing to navigate to.
            return;
        }

        $this->dispatch(
            FormEvents::WIZARD_STEP_LEAVING,
            ...EventPayload::make($definition->key, ['step_id' => $this->currentStepId])
        );

        $this->currentStepId = $nextId;
        $this->history[] = $nextId;

        if ($definition->draftsEnabled) {
            $this->saveDraft($definition);
            $this->originalFormData = $this->formData;
        }

        $this->dispatch(
            FormEvents::WIZARD_STEP_ENTERED,
            ...EventPayload::make($definition->key, ['step_id' => $nextId])
        );
    }

    public function previousStep(): void
    {
        if (count($this->history) <= 1) {
            return;
        }

        array_pop($this->history);
        $lastKey = array_key_last($this->history);

        if ($lastKey !== null) {
            $this->currentStepId = $this->history[$lastKey];
        }
    }

    public function submit(): void
    {
        $definition = $this->resolveDefinition();

        $this->validateEveryStepOnPath($definition);
        $this->assertConsentCanBeRecorded($this->allStructure($definition), $this->formData);

        $data = $this->withStoredUploads($this->allStructure($definition), $this->formData);

        try {
            if ($definition->saveUsing !== null) {
                ($definition->saveUsing)($data);
            }
        } catch (\Throwable $e) {
            if ($definition->onSaveFailure !== null) {
                ($definition->onSaveFailure)($e);
            }

            throw $e;
        }

        $this->recordConsents($this->allStructure($definition), $data);

        if ($definition->draftsEnabled) {
            $this->forgetDraft($definition);
        }

        $this->completed = true;

        if ($definition->onSaveSuccess !== null) {
            ($definition->onSaveSuccess)($data);
        }

        $this->dispatch(FormEvents::WIZARD_COMPLETED, ...EventPayload::make($definition->key));

        if ($definition->onSavedDispatchEvent !== null) {
            $this->dispatch(
                $definition->onSavedDispatchEvent,
                ...EventPayload::make($definition->key, $definition->onSavedDispatchPayload)
            );
        }

        if ($definition->completedRoute !== null) {
            $this->redirectRoute($definition->completedRoute);
        }
    }

    /**
     * Submitting validates every step the answers lead through, not just the one on screen:
     * `currentStepId` is client-writable, so checking only the current step would let a user skip
     * earlier steps' rules. When a step fails, the wizard returns to it so the errors are visible.
     */
    private function validateEveryStepOnPath(ArchitectWizardDefinition $definition): void
    {
        $visited = [];
        $path = [];
        $stepId = $definition->firstStepId();

        while ($stepId !== null && ! isset($visited[$stepId])) {
            $step = $definition->findStep($stepId);

            if ($step === null) {
                break;
            }

            $visited[$stepId] = true;
            $path[] = $stepId;

            $this->formData = $this->sanitizeAgainstFields($step['structure'], $this->formData, $this->originalFormData, $this->allowedKeys());
            $this->recomputeFields($this->allStructure($definition));

            try {
                $this->validate($this->rulesForStructure($step['structure']), [], $this->validationLabels($step['structure']));
            } catch (ValidationException $e) {
                $this->currentStepId = $stepId;
                $this->history = $path;

                throw $e;
            }

            $stepId = $definition->graph->nextStepId($stepId, $this->formData);
        }
    }

    /**
     * Every step's items, for work that spans the whole wizard (such as storing uploads on submit).
     *
     * @return array<int, StructureItem>
     */
    private function allStructure(ArchitectWizardDefinition $definition): array
    {
        return array_merge(...array_map(static fn (array $step): array => $step['structure'], $definition->steps));
    }

    /** Whether formData has changed since mount (or the last draft save) — backs the dirty-navigation guard in the Blade view. */
    public function isDirty(): bool
    {
        return $this->formData !== $this->originalFormData;
    }

    /**
     * @return array<int, string>|null
     */
    private function allowedKeys(): ?array
    {
        return $this->seededKeys !== [] ? $this->seededKeys : null;
    }

    private function resolveDefinition(): ArchitectWizardDefinition
    {
        $class = $this->definitionClass;

        if (! class_exists($class) || ! is_subclass_of($class, ProvidesWizardDefinition::class)) {
            throw new \LogicException("WizardEngine: '{$class}' must implement ".ProvidesWizardDefinition::class);
        }

        return $class::definition();
    }

    /**
     * Cache keys a draft may be stored/looked up under: always the current
     * browser session (works immediately, no identifier required), plus —
     * once resumeUsingKey()'s formData key holds a value — a
     * session-independent key so the draft can also be resumed via a
     * stable identifier (e.g. a resume link) rather than only the
     * originating browser session.
     *
     * @return list<string>
     */
    private function draftStoreKeys(ArchitectWizardDefinition $definition): array
    {
        $keys = ['session:'.session()->getId().':'.$definition->key];

        if ($definition->resumeKey !== null) {
            $identifier = data_get($this->formData, $definition->resumeKey);

            if ($identifier !== null) {
                $keys[] = 'identified:'.$definition->key.':'.$identifier;
            }
        }

        return $keys;
    }

    /** @return array<string, mixed>|null */
    private function loadDraft(ArchitectWizardDefinition $definition): ?array
    {
        $store = app(WizardDraftStore::class);

        foreach ($this->draftStoreKeys($definition) as $key) {
            $draft = $store->get($key);

            if ($draft !== null) {
                return $draft;
            }
        }

        return null;
    }

    private function saveDraft(ArchitectWizardDefinition $definition): void
    {
        $store = app(WizardDraftStore::class);

        $payload = [
            'form_data' => $this->formData,
            'current_step_id' => $this->currentStepId,
            'history' => $this->history,
        ];

        foreach ($this->draftStoreKeys($definition) as $key) {
            $store->put($key, $payload);
        }

        $this->dispatch(
            FormEvents::WIZARD_DRAFT_SAVED,
            ...EventPayload::make($definition->key, ['step_id' => $this->currentStepId])
        );
    }

    private function forgetDraft(ArchitectWizardDefinition $definition): void
    {
        $store = app(WizardDraftStore::class);

        foreach ($this->draftStoreKeys($definition) as $key) {
            $store->forget($key);
        }
    }

    public function render(): View
    {
        $definition = $this->resolveDefinition();

        $this->recomputeFields($this->allStructure($definition));

        return view('architect::forms.wizard-engine', [
            'definition' => $definition,
            'currentStepId' => $this->currentStepId,
            'computedDependencies' => $this->computedDependencyNames($this->allStructure($definition)),
            'consentInfo' => $this->consentInfo($this->allStructure($definition), $this->formData),
        ]);
    }
}
