<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Roles\RoleRegistry;
use Entelechy\Architect\Contracts\PermissionResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * What a governance rule is asked about: who, which action, on what.
 *
 * `action` is `resource.verb` (`invoices.delete`). `record` is the model being acted on, or null when the question is a
 * general one (a button is being drawn, or the action has no record yet, as with `create`); a rule that needs the record
 * should allow when it is null, or be declared with `needsRecord()` so it is only asked once there is one.
 */
final class GovernanceContext
{
    public function __construct(
        public readonly ?Authenticatable $user,
        public readonly string $action,
        public readonly string $resource,
        public readonly string $verb,
        public readonly ?Model $record = null,
        public readonly ?CarbonImmutable $now = null,
    ) {}

    public function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now();
    }

    public function hasRole(string ...$roles): bool
    {
        return app(RoleRegistry::class)->hasRole($this->user, ...$roles);
    }

    /** Whether the user holds a permission node, answered by the configured permission resolver. */
    public function can(string $node): bool
    {
        return app(PermissionResolver::class)->can($this->user, $node);
    }

    public function hasConsent(string $policy): bool
    {
        return app(ConsentManager::class)->has($this->user, $policy);
    }
}
