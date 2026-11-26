<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Approvals;

use RuntimeException;

/** A change could not be put forward, approved, rejected or cancelled; the message is safe to show the person. */
final class ApprovalException extends RuntimeException {}
