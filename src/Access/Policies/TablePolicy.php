<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Policies;

/**
 * The Laravel policy a Table defers to: `TableBuilder::policy(OrderPolicy::class)`, or `policy()` to use whichever policy
 * Laravel finds for the table's model.
 */
final readonly class TablePolicy
{
    /** @param  class-string|null  $class  null means "the policy Laravel resolves for the model" */
    public function __construct(public ?string $class = null) {}
}
