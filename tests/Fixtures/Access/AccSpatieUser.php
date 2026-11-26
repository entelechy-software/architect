<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Illuminate\Support\Collection;

/** What Spatie Laravel-Permission's HasRoles trait looks like from outside. */
class AccSpatieUser extends AccUser
{
    /** @return Collection<int, string> */
    public function getRoleNames(): Collection
    {
        return collect(['from-spatie']);
    }
}
