<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals\Events;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;

/** Dispatched after an approval request has been rejected. */
final class ApprovalRejected
{
    public function __construct(public readonly ApprovalRequest $request) {}
}
