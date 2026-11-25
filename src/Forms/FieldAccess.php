<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Support\ArchitectUser;

/**
 * Single source of truth for whether the current user may access a field that carries a
 * ->permission() node. A denied field is not rendered, its value is never loaded into the
 * browser-visible form state, it is not validated, and any value submitted for it is dropped.
 */
final class FieldAccess
{
    public static function isDenied(object $item): bool
    {
        if (! method_exists($item, 'getPermission')) {
            return false;
        }

        $node = $item->getPermission();

        return $node !== null && ! app(PermissionResolver::class)->can(ArchitectUser::current(), $node);
    }
}
