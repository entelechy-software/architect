<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Support;

use Closure;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Shared `authorize()` for the interactive builders: who may change things (reorder, move, ...).
 *
 * Viewing is never restricted here; a user who fails the check sees the same data without handles, and an attempt to
 * write anyway is refused on the server.
 */
trait AuthorizesInteraction
{
    private string|Closure|null $authorization = null;

    /**
     * Restricts writes. A string is a Gate ability, checked against the model class (`Gate::allows($ability, Model::class)`);
     * a closure receives the signed-in user (or null) and returns a bool.
     */
    public function authorize(string|Closure|null $check): static
    {
        $clone = clone $this;
        $clone->authorization = $check;

        return $clone;
    }

    public function canInteract(): bool
    {
        if ($this->authorization === null) {
            return true;
        }

        $user = ArchitectUser::current();

        if ($this->authorization instanceof Closure) {
            return (bool) ($this->authorization)($user);
        }

        return $user !== null && Gate::forUser($user)->allows($this->authorization, $this->authorizationSubject());
    }

    /** @throws AuthorizationException */
    protected function ensureCanInteract(): void
    {
        if (! $this->canInteract()) {
            throw new AuthorizationException('You are not allowed to change this.');
        }
    }

    abstract protected function authorizationSubject(): string;
}
