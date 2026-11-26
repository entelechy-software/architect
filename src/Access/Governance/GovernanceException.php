<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance;

use Illuminate\Auth\Access\AuthorizationException;

/** A governance policy refused the action; the message is safe to show the person. */
final class GovernanceException extends AuthorizationException {}
