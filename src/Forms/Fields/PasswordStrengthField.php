<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Entelechy\Architect\Forms\Validation\PasswordRuleAdapter;
use Illuminate\Validation\Rules\Password;

/**
 * Password input with live strength feedback — Wave B
 * (FORMS_FEATURE_PLAN.md Phase 3). Strength scoring itself happens
 * client-side (see Blade view); server-side this enforces a configurable
 * minimum length and Laravel's own Password rule set.
 */
class PasswordStrengthField extends Field
{
    private int $minLength = 12;

    private bool $requireConfirmation = false;

    private bool $showToggle = false;

    private bool $showStrength = true;

    private bool $mixedCase = false;

    private bool $numbers = false;

    private bool $symbols = false;

    private ?int $uncompromisedThreshold = null;

    public function minLength(int $length): static
    {
        $clone = clone $this;
        $clone->minLength = $length;

        return $clone;
    }

    public function requireConfirmation(bool $require = true): static
    {
        $clone = clone $this;
        $clone->requireConfirmation = $require;

        return $clone;
    }

    /**
     * Adds a Show/Hide button that reveals the typed password (and its confirmation) as plain text.
     * (Named showToggle() because revealable() already means permission-gated unmasking of redacted values.)
     */
    public function showToggle(bool $show = true): static
    {
        $clone = clone $this;
        $clone->showToggle = $show;

        return $clone;
    }

    /**
     * Turns the strength meter and requirements checklist off, leaving a plain password input
     * (with the Show/Hide button if showToggle() is on). Useful for a "repeat password" or login field.
     */
    public function showStrength(bool $show = true): static
    {
        $clone = clone $this;
        $clone->showStrength = $show;

        return $clone;
    }

    public function isStrengthShown(): bool
    {
        return $this->showStrength;
    }

    public function hasShowToggle(): bool
    {
        return $this->showToggle;
    }

    /** Requires at least one uppercase and one lowercase letter. */
    public function requireMixedCase(bool $require = true): static
    {
        $clone = clone $this;
        $clone->mixedCase = $require;

        return $clone;
    }

    public function requireNumbers(bool $require = true): static
    {
        $clone = clone $this;
        $clone->numbers = $require;

        return $clone;
    }

    public function requireSymbols(bool $require = true): static
    {
        $clone = clone $this;
        $clone->symbols = $require;

        return $clone;
    }

    /**
     * Rejects passwords found in known data breaches (the haveibeenpwned range API, via Laravel's
     * `Password::uncompromised()`), appearing more than $threshold times. This makes an outbound request on submit.
     */
    public function uncompromised(int $threshold = 0): static
    {
        $clone = clone $this;
        $clone->uncompromisedThreshold = $threshold;

        return $clone;
    }

    /**
     * The composition rules the live checklist shows, in display order.
     *
     * @return array<int, string>
     */
    public function getRequirementKeys(): array
    {
        $keys = [];

        if ($this->hasComposition()) {
            $keys[] = 'length';
        }

        return [...$keys, ...array_keys(array_filter(['mixedCase' => $this->mixedCase, 'numbers' => $this->numbers, 'symbols' => $this->symbols]))];
    }

    private function hasComposition(): bool
    {
        return $this->mixedCase || $this->numbers || $this->symbols;
    }

    public function getMinLength(): int
    {
        return $this->minLength;
    }

    public function isConfirmationRequired(): bool
    {
        return $this->requireConfirmation;
    }

    /** @return array<int, string> */
    public function getCompanionKeys(): array
    {
        return $this->requireConfirmation ? [$this->getName().'_confirmation'] : [];
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.password-strength';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'string';

        if ($this->hasComposition() || $this->uncompromisedThreshold !== null) {
            $password = Password::min($this->minLength);

            if ($this->mixedCase) {
                $password = $password->mixedCase();
            }

            if ($this->numbers) {
                $password = $password->numbers();
            }

            if ($this->symbols) {
                $password = $password->symbols();
            }

            if ($this->uncompromisedThreshold !== null) {
                $password = $password->uncompromised($this->uncompromisedThreshold);
            }

            $rules[] = new PasswordRuleAdapter($password);
        } else {
            $rules[] = "min:{$this->minLength}";
        }

        if ($this->requireConfirmation) {
            $rules[] = 'confirmed';
        }

        return $rules;
    }
}
