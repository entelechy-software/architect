<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Roles;

use Closure;
use Entelechy\Architect\Contracts\HasRoles;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use WeakMap;

/**
 * Architect's roles: which roles exist (config, plus any you define in code), which a user holds, and what that lets them do.
 *
 * Definitions come from `config('architect.roles.definitions')` and from `Architect::defineRolesUsing(fn () => [...])`
 * (for roles kept in a database; the callback wins over config for the same name). Who holds which role comes from, in order:
 *
 *   1. `Architect::resolveRolesUsing(fn (?Authenticatable $user) => [...])`
 *   2. the user model implementing HasRoles
 *   3. a Spatie-style `getRoleNames()` method
 *   4. a `roles` (list) or `role` (string) attribute on the user
 *
 * A node is allowed when any role the user holds (or inherits) allows it and none of those roles denies it.
 */
final class RoleRegistry
{
    private ?Closure $definitions = null;

    private ?Closure $holders = null;

    /** @var array<string, Role>|null */
    private ?array $roles = null;

    /** @var WeakMap<Authenticatable, list<string>>|null */
    private ?WeakMap $held = null;

    /** @var array<string, array{allow: list<string>, deny: list<string>}> */
    private array $expanded = [];

    /** @param  Closure(): array<string, mixed>  $definitions */
    public function defineUsing(Closure $definitions): void
    {
        $this->definitions = $definitions;
        $this->refresh();
    }

    /** @param  Closure(?Authenticatable): mixed  $holders */
    public function resolveUsing(Closure $holders): void
    {
        $this->holders = $holders;
        $this->held = null;
    }

    /** Forgets what was read from config, for when it changes at run time (tests). */
    public function refresh(): void
    {
        $this->roles = null;
        $this->expanded = [];
        $this->held = null;
    }

    /** @return array<string, Role> */
    public function all(): array
    {
        if ($this->roles !== null) {
            return $this->roles;
        }

        $sources = [config('architect.roles.definitions', [])];

        if ($this->definitions !== null) {
            $sources[] = ($this->definitions)();
        }

        $roles = [];

        foreach ($sources as $source) {
            foreach (is_array($source) ? $source : [] as $name => $definition) {
                if (Role::validName($name)) {
                    $roles[$name] = Role::fromConfig($name, $definition);
                }
            }
        }

        return $this->roles = $roles;
    }

    public function has(string $name): bool
    {
        return isset($this->all()[$name]);
    }

    public function get(string $name): ?Role
    {
        return $this->all()[$name] ?? null;
    }

    /** Whether any role is defined at all. With none, nothing is granted or denied by roles. */
    public function isEmpty(): bool
    {
        return $this->all() === [];
    }

    /**
     * Every permission pattern a role grants or denies, with the roles it inherits from folded in.
     *
     * @return array{allow: list<string>, deny: list<string>}
     */
    public function permissions(string $role): array
    {
        return $this->expanded[$role] ??= $this->expand($role, []);
    }

    /**
     * The names of the roles a user holds. Names that are not defined are kept (so you can see them) but grant nothing.
     *
     * @return list<string>
     */
    public function rolesFor(?Authenticatable $user): array
    {
        if ($user === null) {
            return $this->normalise($this->holders !== null ? ($this->holders)(null) : null);
        }

        $this->held ??= new WeakMap;

        return $this->held[$user] ??= $this->read($user);
    }

    public function hasRole(?Authenticatable $user, string ...$names): bool
    {
        return array_intersect($names, $this->rolesFor($user)) !== [];
    }

    /** Whether a user's roles allow a node. False when roles define nothing for it (a role grants, never the lack of one). */
    public function can(?Authenticatable $user, string $node): bool
    {
        return $this->decide($this->rolesFor($user), $node) === true;
    }

    /**
     * What the roles say about a node for these role names: true (granted), false (explicitly denied), or null (not mentioned).
     *
     * @param  list<string>  $names
     */
    public function decide(array $names, string $node): ?bool
    {
        $granted = false;

        foreach ($names as $name) {
            if (! $this->has($name)) {
                continue;
            }

            ['allow' => $allow, 'deny' => $deny] = $this->permissions($name);

            foreach ($deny as $pattern) {
                if (Role::matches($pattern, $node)) {
                    return false;
                }
            }

            foreach ($allow as $pattern) {
                if (Role::matches($pattern, $node)) {
                    $granted = true;
                }
            }
        }

        return $granted ? true : null;
    }

    /**
     * The roles the signed-in user holds.
     *
     * @return list<string>
     */
    public function current(): array
    {
        return $this->rolesFor(ArchitectUser::current());
    }

    /**
     * @param  list<string>  $trail  roles being expanded, so two roles that inherit from each other cannot loop
     * @return array{allow: list<string>, deny: list<string>}
     */
    private function expand(string $name, array $trail): array
    {
        $role = $this->get($name);

        if ($role === null || in_array($name, $trail, true)) {
            return ['allow' => [], 'deny' => []];
        }

        $allow = $role->allow;
        $deny = $role->deny;

        foreach ($role->inherits as $parent) {
            $inherited = $this->expand($parent, [...$trail, $name]);
            $allow = [...$allow, ...$inherited['allow']];
            $deny = [...$deny, ...$inherited['deny']];
        }

        return ['allow' => array_values(array_unique($allow)), 'deny' => array_values(array_unique($deny))];
    }

    /** @return list<string> */
    private function read(Authenticatable $user): array
    {
        if ($this->holders !== null) {
            return $this->normalise(($this->holders)($user));
        }

        if ($user instanceof HasRoles) {
            return $this->normalise($user->architectRoles());
        }

        if (method_exists($user, 'getRoleNames')) {
            return $this->normalise($user->getRoleNames());
        }

        foreach (['roles', 'role'] as $attribute) {
            $value = method_exists($user, 'getAttribute') ? $user->getAttribute($attribute) : null;

            if ($value !== null) {
                return $this->normalise($value);
            }
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function normalise(mixed $roles): array
    {
        if ($roles instanceof Collection) {
            $roles = $roles->all();
        } elseif ($roles instanceof \Traversable) {
            $roles = iterator_to_array($roles, false);
        }

        $roles = is_array($roles) ? $roles : [$roles];
        $names = [];

        foreach ($roles as $role) {
            // A relation of role models: use each one's `name`.
            if (is_object($role) && isset($role->name)) {
                $role = $role->name;
            }

            if (is_string($role) && Role::validName($role)) {
                $names[] = $role;
            }
        }

        return array_values(array_unique($names));
    }
}
