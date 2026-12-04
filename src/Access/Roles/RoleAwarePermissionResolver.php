<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Roles;

/**
 * Marks a custom permission resolver that applies Architect's configured roles
 * when resolving permission nodes. This lets architect:doctor distinguish an
 * intentional role-aware integration from a resolver that ignores roles.
 */
interface RoleAwarePermissionResolver {}
