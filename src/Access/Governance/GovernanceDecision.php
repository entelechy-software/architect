<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance;

final class GovernanceDecision
{
    private function __construct(
        public readonly bool $allowed,
        public readonly ?string $policy = null,
        public readonly ?string $message = null,
    ) {}

    public static function allow(): self
    {
        return new self(true);
    }

    public static function block(string $policy, string $message): self
    {
        return new self(false, $policy, $message);
    }
}
