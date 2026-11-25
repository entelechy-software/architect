<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Validation\Rules\Password;

/**
 * Presents Laravel's `Password` rule (a legacy `Rule` object) as a `ValidationRule`, which is the rule
 * type form fields return from getRules(). Data and validator are forwarded so its messages keep the
 * field's label and the breach check still sees the whole request.
 */
final class PasswordRuleAdapter implements DataAwareRule, ValidationRule, ValidatorAwareRule
{
    public function __construct(private readonly Password $password) {}

    /** @param  array<string, mixed>  $data */
    public function setData(array $data): static
    {
        $this->password->setData($data);

        return $this;
    }

    public function setValidator(Validator $validator): static
    {
        $this->password->setValidator($validator);

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->password->passes($attribute, $value)) {
            return;
        }

        foreach ((array) $this->password->message() as $message) {
            $fail((string) $message);
        }
    }
}
