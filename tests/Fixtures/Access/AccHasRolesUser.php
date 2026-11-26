<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Fixtures\Access;

use Entelechy\Architect\Contracts\HasRoles;

class AccHasRolesUser extends AccUser implements HasRoles
{
    public function architectRoles(): array
    {
        return ['from-interface'];
    }
}
