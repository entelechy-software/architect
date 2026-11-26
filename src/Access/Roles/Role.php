<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Roles;

/**
 * A named responsibility: a bundle of permission nodes, optionally built on other roles.
 *
 * Permissions are node patterns. `invoices.view` is one node; `invoices.*` is every node that starts `invoices.`; `*` is every
 * node; `*.view` is every node that ends `.view`. A pattern that starts with `!` is a denial: it beats any grant, from this
 * role or any other the user holds.
 *
 * Config shape:  'billing-admin' => ['label' => 'Billing Admin', 'permissions' => ['invoices.*', '!invoices.delete'], 'inherits' => ['support-agent']]
 */
final class Role
{
    public const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 _.:-]{0,59}$/D';

    public const NODE_PATTERN = '/^!?[A-Za-z0-9_.:*-]{1,120}$/D';

    /**
     * @param  list<string>  $allow
     * @param  list<string>  $deny
     * @param  list<string>  $inherits
     * @param  list<string>  $problems
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $description,
        public readonly array $allow,
        public readonly array $deny,
        public readonly array $inherits,
        public readonly array $problems = [],
    ) {}

    public static function validName(mixed $name): bool
    {
        return is_string($name) && preg_match(self::NAME_PATTERN, $name) === 1;
    }

    public static function fromConfig(string $name, mixed $config): self
    {
        $problems = [];

        if (! is_array($config)) {
            return new self($name, $name, '', [], [], [], ["architect.roles.definitions.{$name} must be an array."]);
        }

        $allow = [];
        $deny = [];

        foreach (is_array($config['permissions'] ?? null) ? $config['permissions'] : [] as $node) {
            if (! is_string($node) || preg_match(self::NODE_PATTERN, $node) !== 1) {
                $problems[] = "architect.roles.definitions.{$name}.permissions has an entry that is not a permission node or pattern and is ignored.";

                continue;
            }

            if (str_starts_with($node, '!')) {
                $deny[] = substr($node, 1);
            } else {
                $allow[] = $node;
            }
        }

        if (isset($config['permissions']) && ! is_array($config['permissions'])) {
            $problems[] = "architect.roles.definitions.{$name}.permissions must be a list.";
        }

        $inherits = [];

        foreach (is_array($config['inherits'] ?? null) ? $config['inherits'] : [] as $parent) {
            if (self::validName($parent)) {
                $inherits[] = $parent;
            } else {
                $problems[] = "architect.roles.definitions.{$name}.inherits has an entry that is not a role name and is ignored.";
            }
        }

        $label = is_string($config['label'] ?? null) && $config['label'] !== '' ? mb_substr(strip_tags($config['label']), 0, 80) : $name;
        $description = is_string($config['description'] ?? null) ? mb_substr(strip_tags($config['description']), 0, 300) : '';

        return new self($name, $label, $description, array_values(array_unique($allow)), array_values(array_unique($deny)), array_values(array_unique($inherits)), $problems);
    }

    /** Whether a permission pattern (with `*` wildcards) covers a node. */
    public static function matches(string $pattern, string $node): bool
    {
        if ($pattern === '*' || $pattern === $node) {
            return true;
        }

        if (! str_contains($pattern, '*')) {
            return false;
        }

        return preg_match('/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/D', $node) === 1;
    }
}
