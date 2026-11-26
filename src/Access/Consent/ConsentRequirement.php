<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Consent;

use Closure;
use Entelechy\Architect\Support\ArchitectUser;

/** What a checkbox or toggle field says about consent: which policy, which version it presents, whose consent it records. */
final class ConsentRequirement
{
    /** @param  string|Closure(array<string, mixed>): mixed  $subject  'user' (the signed-in user), or a closure returning a model or authenticatable from the form data */
    public function __construct(
        public readonly string $policy,
        public readonly ?string $version,
        public readonly string|Closure $subject,
        public readonly bool $required,
    ) {}

    /** @param  array<string, mixed>  $formData */
    public function resolveSubject(array $formData): mixed
    {
        return $this->subject instanceof Closure ? ($this->subject)($formData) : ArchitectUser::current();
    }

    public function actsForSomeoneElse(): bool
    {
        return $this->subject instanceof Closure;
    }
}
