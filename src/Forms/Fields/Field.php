<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;
use Entelechy\Architect\Access\Consent\ConsentPolicy;
use Entelechy\Architect\Access\Consent\ConsentRequirement;
use Entelechy\Architect\Elemental\Popover;
use Entelechy\Architect\Forms\Contracts\ArchitectField;
use Entelechy\Architect\Forms\Validation\ClientValidationMapper;
use Entelechy\Architect\Forms\Validation\Preset;
use Entelechy\Architect\Forms\Validation\Rule;
use Entelechy\Architect\Support\Redaction\Redactable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Validation\ValidationRule as LaravelValidationRule;

/**
 * Abstract base for every standalone Forms field.
 *
 * A field is a value object: created via the static make() factory,
 * configured via fluent setters that each return a clone, then frozen
 * once handed to FormBuilder::structure()/field(). Mirrors the
 * immutable-clone convention already used by Table\Contracts\ArchitectField.
 */
abstract class Field implements ArchitectField
{
    use Redactable;

    protected string $label = '';

    protected ?string $title = null;

    protected ?string $mask = null;

    /** @var array<string|int, string>|Closure(Closure(string): mixed): array<string|int, string>|null */
    protected array|Closure|null $autocompleteOptions = null;

    protected bool $required = false;

    protected ?string $placeholder = null;

    protected ?string $hint = null;

    /** Hover-only help text shown next to the field label. Native `title` attribute — no JS tooltip library. */
    protected ?string $tooltip = null;

    protected mixed $default = null;

    /** @var array<int, string> */
    protected array $rules = [];

    protected bool|Closure $hidden = false;

    protected bool|Closure $disabled = false;

    protected bool|Closure $readOnly = false;

    protected ?string $permission = null;

    protected ?ConsentRequirement $consent = null;

    protected string|Htmlable|Closure|Popover|null $popoverContent = null;

    protected ?string $popoverTitle = null;

    /** @var array<int, string> */
    protected array $computedFrom = [];

    protected ?Closure $compute = null;

    protected bool|Closure $blockCopy = false;

    protected bool|Closure $blockPaste = false;

    /** @var array<int, Preset> */
    protected array $presets = [];

    /** @var array<int, Rule|string> */
    protected array $dslRules = [];

    final public function __construct(protected string $name = '') {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function name(string $name): static
    {
        if ($name === '') {
            throw new \InvalidArgumentException('Input names must not be empty.');
        }

        $clone = clone $this;
        $clone->name = $name;

        return $clone;
    }

    public function title(string $title): static
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    public function mask(string $mask): static
    {
        $clone = clone $this;
        $clone->mask = $mask;

        return $clone;
    }

    /**
     * @param  array<string|int, string>|Closure(Closure(string): mixed): array<string|int, string>  $options
     */
    public function autocomplete(array|Closure $options): static
    {
        $clone = clone $this;
        $clone->autocompleteOptions = $options;

        return $clone;
    }

    public function label(string $label): static
    {
        $clone = clone $this;
        $clone->label = $label;

        return $clone;
    }

    public function required(bool $condition = true): static
    {
        $clone = clone $this;
        $clone->required = $condition;

        return $clone;
    }

    public function placeholder(string $placeholder): static
    {
        $clone = clone $this;
        $clone->placeholder = $placeholder;

        return $clone;
    }

    public function hint(string $hint): static
    {
        $clone = clone $this;
        $clone->hint = $hint;

        return $clone;
    }

    /** Hover-only help text; use hint() for always-visible text below the field instead. */
    public function tooltip(string $text): static
    {
        $clone = clone $this;
        $clone->tooltip = $text;

        return $clone;
    }

    /**
     * Help beside the label that opens on click, for text too long for hint() and richer than tooltip().
     * Pass the body (a string is escaped; use an HtmlString for markup) and an optional title, or a
     * configured Popover for full control. Shown for every field that has a label row (all but Hidden and
     * Fieldset).
     */
    public function popover(string|Htmlable|Closure|Popover $content, ?string $title = null): static
    {
        $clone = clone $this;
        $clone->popoverContent = $content;
        $clone->popoverTitle = $title;

        return $clone;
    }

    /** The help popover, named after the field so it is announced as "Help: Label". */
    public function getPopover(): ?Popover
    {
        if ($this->popoverContent === null) {
            return null;
        }

        if ($this->popoverContent instanceof Popover) {
            return $this->popoverTitle !== null ? $this->popoverContent->title($this->popoverTitle) : $this->popoverContent;
        }

        $popover = Popover::make('field-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $this->name).'-help')
            ->trigger('icon', label: __('architect::architect.form_help_label', ['label' => $this->getLabel()]))
            ->placement('top')
            ->content($this->popoverContent);

        return $this->popoverTitle !== null ? $popover->title($this->popoverTitle) : $popover;
    }

    public function default(mixed $value): static
    {
        $clone = clone $this;
        $clone->default = $value;

        return $clone;
    }

    /**
     * @param  string|array<int, string>  $rules
     */
    public function rules(string|array $rules): static
    {
        $clone = clone $this;
        $clone->rules = is_string($rules) ? explode('|', $rules) : $rules;

        return $clone;
    }

    /**
     * Calculate this field's value from other fields. The server recomputes it whenever the form is
     * rendered, and again — authoritatively, overwriting anything the browser sent — before the form
     * is validated and saved. The field is read-only for the user. $compute receives the current values of
     * the named fields, keyed by name (null when empty), and must be a pure function of them.
     *
     * @param  array<int, string>  $dependsOn  Names of the fields the value depends on.
     * @param  Closure(array<string, mixed>): mixed  $compute
     */
    public function computedFrom(array $dependsOn, Closure $compute): static
    {
        if ($dependsOn === [] || in_array($this->name, $dependsOn, true)) {
            throw new \InvalidArgumentException('A computed field needs at least one dependency and cannot depend on itself.');
        }

        $clone = clone $this;
        $clone->computedFrom = array_values($dependsOn);
        $clone->compute = $compute;

        return $clone;
    }

    public function isComputed(): bool
    {
        return $this->compute !== null;
    }

    /** @return array<int, string> */
    public function getComputedDependencies(): array
    {
        return $this->computedFrom;
    }

    /**
     * @param  array<string, mixed>  $formData
     */
    public function computeValue(array $formData): mixed
    {
        $values = [];

        foreach ($this->computedFrom as $dependency) {
            $values[$dependency] = data_get($formData, $dependency);
        }

        return $this->compute !== null ? ($this->compute)($values) : null;
    }

    /** Hide the field when $condition is true. */
    public function hidden(bool|Closure $condition = true): static
    {
        $clone = clone $this;
        $clone->hidden = $condition;

        return $clone;
    }

    /** Show the field only when $condition is true (inverse of hidden). */
    public function visible(bool|Closure $condition = true): static
    {
        $clone = clone $this;
        $clone->hidden = is_bool($condition) ? ! $condition : static fn (Closure $get) => ! $condition($get);

        return $clone;
    }

    /**
     * Show the field's value without allowing it to change. Unlike disabled(), text-like controls stay focusable
     * so their value can be read and copied. The server is authoritative: a read-only field is not validated and
     * any submitted value is reverted to the value it held when the form was mounted.
     */
    public function readOnly(bool|Closure $condition = true): static
    {
        $clone = clone $this;
        $clone->readOnly = $condition;

        return $clone;
    }

    /** Disable the field when $condition is true. */
    public function disabled(bool|Closure $condition = true): static
    {
        $clone = clone $this;
        $clone->disabled = $condition;

        return $clone;
    }

    /**
     * Gate this field behind a permission node. A user lacking it never receives
     * the field: it is not rendered, its value is not loaded into the form state
     * sent to the browser, it is not validated, and any value submitted for it
     * is discarded. Server-enforced: see Entelechy\Architect\Forms\FieldAccess
     * and Entelechy\Architect\Forms\Concerns\SanitizesFormData.
     */
    /**
     * Stops the browser copying (or cutting) text out of this field. Takes a boolean or a closure that
     * receives a field-value getter, like hidden()/disabled(). A usability measure only: it is enforced
     * in the browser, so it deters casual copying but is not a security boundary.
     */
    public function blockCopy(bool|Closure $condition = true): static
    {
        $clone = clone $this;
        $clone->blockCopy = $condition;

        return $clone;
    }

    /**
     * Stops text being pasted or dropped into this field (for example to make a user retype a password
     * or email). Browser-side only, so a deterrent rather than a security boundary.
     */
    public function blockPaste(bool|Closure $condition = true): static
    {
        $clone = clone $this;
        $clone->blockPaste = $condition;

        return $clone;
    }

    /**
     * @param  Closure(string): mixed|null  $get  Resolver for other fields' current values, used when blockCopy() was given a closure.
     */
    public function isCopyBlocked(?Closure $get = null): bool
    {
        return $this->evaluateClipboardRule($this->blockCopy, $get);
    }

    /**
     * @param  Closure(string): mixed|null  $get  Resolver for other fields' current values, used when blockPaste() was given a closure.
     */
    public function isPasteBlocked(?Closure $get = null): bool
    {
        return $this->evaluateClipboardRule($this->blockPaste, $get);
    }

    private function evaluateClipboardRule(bool|Closure $rule, ?Closure $get): bool
    {
        return is_bool($rule) ? $rule : (bool) $rule($get ?? static fn (string $field): mixed => null);
    }

    public function permission(string $node): static
    {
        $clone = clone $this;
        $clone->permission = $node;

        return $clone;
    }

    /**
     * Makes this checkbox (or toggle) the record of someone's consent to a policy. Ticking it on submit records that they
     * agreed to `$version` (default: the policy's current version); unticking it records a withdrawal. The box starts ticked
     * only when they have agreed to the current version, so a new version asks again. Consent is recorded when the form is
     * submitted, never by autosave.
     *
     * @param  string|Closure(array<string, mixed>): mixed  $subject  'user' for the signed-in user, or a closure that returns the model to record it against (called with the form data, after the save)
     * @param  bool  $required  Must be ticked to submit
     */
    public function requiresConsent(string $policy, ?string $version = null, string|Closure $subject = 'user', bool $required = false): static
    {
        if (! $this instanceof CheckboxField && ! $this instanceof Toggle) {
            throw new \InvalidArgumentException('requiresConsent() belongs on a checkbox or a toggle; '.static::class." cannot record consent (field '{$this->name}').");
        }

        if (! ConsentPolicy::validKey($policy)) {
            throw new \InvalidArgumentException("requiresConsent(): '{$policy}' is not a valid consent policy key.");
        }

        if (is_string($subject) && $subject !== 'user') {
            throw new \InvalidArgumentException("requiresConsent(): subject must be 'user' or a closure, '{$subject}' given.");
        }

        $clone = clone $this;
        $clone->consent = new ConsentRequirement($policy, $version, $subject, $required);
        $clone->required = $required || $clone->required;

        return $clone;
    }

    public function getConsent(): ?ConsentRequirement
    {
        return $this->consent;
    }

    public function getPermission(): ?string
    {
        return $this->permission;
    }

    /**
     * Zero-config validation entrypoint (FORMS_FEATURE_PLAN.md Phase 4).
     * With no argument, this is a no-op marker — every shipped field type
     * already computes its own sensible default rules unconditionally via
     * getRules(), so "applying the shipped defaults" requires nothing
     * further. Pass a Preset to layer additional, named rule bundles on
     * top of those defaults (e.g. ->validate(Preset::workEmail())).
     * Presets stack: each call adds its bundle, and a bare ->validate()
     * leaves any presets already applied in place.
     */
    public function validate(?Preset $preset = null): static
    {
        $clone = clone $this;

        if ($preset !== null) {
            $clone->presets = [...$this->presets, $preset];
        }

        return $clone;
    }

    /**
     * Additively layers Architect DSL Rule objects (or raw rule strings)
     * on top of whatever ->rules()/defaults/preset already produced.
     * Unlike ->rules(), which replaces the field's rule set outright,
     * ->ruleset() never clobbers anything already configured — this is
     * what lets ->validate() and ->ruleset() compose in the same chain.
     *
     * @param  array<int, Rule|string>  $rules
     */
    public function ruleset(array $rules): static
    {
        $clone = clone $this;
        $clone->dslRules = [...$this->dslRules, ...$rules];

        return $clone;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getLabel(): string
    {
        return $this->label !== ''
            ? $this->label
            : ($this->title ?? str($this->name)->headline()->toString());
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getMask(): ?string
    {
        return $this->mask;
    }

    public function hasAutocomplete(): bool
    {
        return $this->autocompleteOptions !== null;
    }

    /** @return array<string|int, string> */
    public function getAutocompleteOptions(Closure $get): array
    {
        if ($this->autocompleteOptions instanceof Closure) {
            return ($this->autocompleteOptions)($get);
        }

        return $this->autocompleteOptions ?? [];
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function getPlaceholder(): ?string
    {
        return $this->placeholder;
    }

    public function getHint(): ?string
    {
        return $this->hint;
    }

    public function getTooltip(): ?string
    {
        return $this->tooltip;
    }

    /**
     * Extra top-level form keys this field reads and writes alongside its own (for example a
     * password's `{name}_confirmation`). The engines seed them, so the browser may set them, and
     * apply the field's hidden/disabled/permission handling to them too.
     *
     * @return array<int, string>
     */
    public function getCompanionKeys(): array
    {
        return [];
    }

    public function getDefault(): mixed
    {
        return $this->default;
    }

    /** @return array<int, string|LaravelValidationRule> */
    public function getRules(): array
    {
        $rules = $this->rules;

        if ($this->required) {
            array_unshift($rules, 'required');
        } else {
            array_unshift($rules, 'nullable');
        }

        foreach ($this->presets as $preset) {
            foreach ($preset->compile() as $presetRule) {
                if (! is_string($presetRule) || ! in_array($presetRule, $rules, true)) {
                    $rules[] = $presetRule;
                }
            }
        }

        if ($this->dslRules !== []) {
            $rules = [
                ...$rules,
                ...array_map(
                    static fn (Rule|string $rule): string|LaravelValidationRule => $rule instanceof Rule ? $rule->compile() : $rule,
                    $this->dslRules
                ),
            ];
        }

        if ($this->mask === 'phone') {
            $rules[] = 'regex:/^\+?[1-9]\d{6,14}$/';
        } elseif ($this->mask === 'sort_code') {
            $rules[] = 'regex:/^\d{2}-\d{2}-\d{2}$/';
        } elseif ($this->mask !== null && $this->mask !== 'regex') {
            $pattern = '';

            foreach (mb_str_split($this->mask) as $char) {
                $pattern .= match ($char) {
                    '9' => '\d',
                    'A' => '[A-Za-z]',
                    '*' => '[A-Za-z0-9]',
                    // Only escape characters that are special in both PCRE and the browser's `pattern` regex;
                    // `preg_quote` also escapes `-` and `#`, which is a syntax error in a `pattern` attribute.
                    default => str_contains('\\^$.+?()[]{}|/', $char) ? '\\'.$char : $char,
                };
            }

            $rules[] = "regex:/^{$pattern}$/";
        }

        return $rules;
    }

    /**
     * HTML5 attributes (required, min, max, pattern, type=email/url, ...)
     * derived from this field's current rule set — the "progressive
     * client-side subset" from FORMS_FEATURE_PLAN.md Phase 4. Purely
     * additive browser-side feedback; server-side validation via
     * getRules() remains authoritative and unchanged regardless of
     * whether a view renders these attributes.
     *
     * @return array<string, string|int|float|bool>
     */
    public function getClientValidationAttributes(): array
    {
        return ClientValidationMapper::toHtmlAttributes($this->getRules());
    }

    public function getType(): string
    {
        return static::class;
    }

    /**
     * Evaluate whether this field should be hidden.
     *
     * @param  Closure(string): mixed  $get  Resolver that returns the current form value for a given field name.
     */
    public function isHidden(Closure $get): bool
    {
        if (is_bool($this->hidden)) {
            return $this->hidden;
        }

        return (bool) ($this->hidden)($get);
    }

    /**
     * @param  Closure(string): mixed  $get  Resolver that returns the current form value for a given field name.
     */
    public function isReadOnly(Closure $get): bool
    {
        if (is_bool($this->readOnly)) {
            return $this->readOnly;
        }

        return (bool) ($this->readOnly)($get);
    }

    /**
     * Evaluate whether this field should be disabled.
     *
     * @param  Closure(string): mixed  $get  Resolver that returns the current form value for a given field name.
     */
    public function isDisabled(Closure $get): bool
    {
        if (is_bool($this->disabled)) {
            return $this->disabled;
        }

        return (bool) ($this->disabled)($get);
    }

    /**
     * Returns the architect:: namespaced Blade view name for rendering
     * this field. Each concrete field class must implement this.
     */
    abstract public function getViewName(): string;
}
