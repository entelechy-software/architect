<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Consent;

enum ConsentStatus: string
{
    /** Agreed to the current version, and not withdrawn. */
    case Granted = 'granted';

    /** Agreed to an earlier version; the wording has changed since. */
    case Outdated = 'outdated';

    /** Agreed once, then withdrew. */
    case Withdrawn = 'withdrawn';

    /** Never asked, or never agreed. */
    case None = 'none';
}
