<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals\Events;

use Entelechy\Architect\Access\Approvals\ApprovalRequest;

/** Dispatched after an approval request has been approved. */
final class ApprovalApproved
{
    public function __construct(public readonly ApprovalRequest $request) {}
}
