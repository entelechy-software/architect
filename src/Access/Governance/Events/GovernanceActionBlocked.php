<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance\Events;

use Entelechy\Architect\Access\Governance\GovernanceContext;

/** Dispatched when a governance policy refuses an action. */
final class GovernanceActionBlocked
{
    public function __construct(
        public readonly GovernanceContext $context,
        public readonly string $policy,
        public readonly string $message,
    ) {}
}
