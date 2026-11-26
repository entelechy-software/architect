<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Doctor;

use Entelechy\Architect\Support\FocusRing;

/** Reports `architect.focus_ring` config values that the focus ring would silently ignore. */
final class FocusRingAuditor
{
    /** @return list<string> */
    public function findings(): array
    {
        return FocusRing::problems();
    }
}
