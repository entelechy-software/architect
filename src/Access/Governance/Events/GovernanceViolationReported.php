<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance\Events;

use Entelechy\Architect\Access\Governance\GovernanceContext;

/** Dispatched when a policy in report mode would have refused an action. The action went ahead. */
final class GovernanceViolationReported
{
    public function __construct(
        public readonly GovernanceContext $context,
        public readonly string $policy,
        public readonly string $message,
    ) {}
}
