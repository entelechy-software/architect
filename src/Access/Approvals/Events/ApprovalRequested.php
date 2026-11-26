<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals\Events;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;

/** Dispatched after an approval request has been requested. */
final class ApprovalRequested
{
    public function __construct(public readonly ApprovalRequest $request) {}
}
