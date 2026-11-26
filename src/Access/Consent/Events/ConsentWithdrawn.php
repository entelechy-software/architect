<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Consent\Events;

use Entelechy\Architect\Access\Consent\ConsentRecord;

/** Dispatched after a consent has been recorded as withdrawn. */
final class ConsentWithdrawn
{
    public function __construct(public readonly ConsentRecord $record) {}
}
