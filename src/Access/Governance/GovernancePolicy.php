<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Governance;

use Carbon\CarbonImmutable;
use Closure;
use Entelechy\Architect\Access\Roles\Role;
use Entelechy\Architect\Support\LocaleFormatter;
use InvalidArgumentException;

/**
 * A reusable organisational rule over table actions, matched by pattern. An action is `resource.verb`; the verbs are
 * view, create, update, delete, archive, restore, export and approve, plus the key of a row or bulk action.
 *
 *   `*.delete`        every table's delete
 *   `invoices.*`      everything on invoices
 *   `*`               everything
 *
 * A policy blocks an action when ANY of its conditions fails: outside its `hours`, off its `days`, a consent the user has
 * not given, or a `rule` that returns false (or a message). Users who hold an exempt role, or a permission named by
 * `unlessCan`, are never blocked by it.
 */
final class GovernancePolicy
{
    public const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9 _.:-]{0,79}$/D';

    public const PATTERN = '/^[A-Za-z0-9_.:*-]{1,120}$/D';

    private const DAYS = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];

    /** @var list<string> */
    private array $appliesTo = [];

    /** @var list<string> */
    private array $except = [];

    /** @var array{0: int, 1: int}|null minutes since midnight: [from, until) */
    private ?array $hours = null;

    /** @var list<int>|null ISO weekdays, 1 = Monday */
    private ?array $days = null;

    private ?string $timezone = null;

    /** @var list<string> */
    private array $exemptRoles = [];

    private ?string $unlessCan = null;

    /** @var list<string> */
    private array $requiresConsent = [];

    /** @var Closure(GovernanceContext): mixed|class-string|null */
    private Closure|string|null $rule = null;

    private ?string $message = null;

    private bool $reportOnly = false;

    private bool $needsRecord = false;

    /** @var list<string> */
    private array $problems = [];

    private function __construct(public readonly string $name, private string $label) {}

    public static function make(string $name, ?string $label = null): self
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException("Governance policy name '{$name}' is not valid: letters, digits, spaces and - _ . : (up to 80 characters).");
        }

        return new self($name, $label ?? $name);
    }

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(string $name, array $config): self
    {
        $policy = new self($name, is_string($config['label'] ?? null) && $config['label'] !== '' ? $config['label'] : $name);

        $policy->appliesTo = $policy->patterns($config['applies_to'] ?? [], 'applies_to');
        $policy->except = $policy->patterns($config['except'] ?? [], 'except');

        if ($policy->appliesTo === []) {
            $policy->problems[] = "Governance policy '{$name}' has no applies_to patterns, so it applies to nothing.";
        }

        if (isset($config['hours'])) {
            $policy->hours = $policy->parseHours($config['hours']);
        }

        if (isset($config['days'])) {
            $policy->days = $policy->parseDays($config['days']);
        }

        if (isset($config['timezone'])) {
            if (is_string($config['timezone']) && in_array($config['timezone'], timezone_identifiers_list(), true)) {
                $policy->timezone = $config['timezone'];
            } else {
                $policy->problems[] = "Governance policy '{$name}': timezone is not a known timezone and the application's is used.";
            }
        }

        $policy->exemptRoles = array_values(array_filter((array) ($config['exempt_roles'] ?? []), 'is_string'));
        $policy->unlessCan = is_string($config['unless_can'] ?? null) && $config['unless_can'] !== '' ? $config['unless_can'] : null;
        $policy->requiresConsent = array_values(array_filter((array) ($config['requires_consent'] ?? []), 'is_string'));
        $policy->message = is_string($config['message'] ?? null) && $config['message'] !== '' ? $config['message'] : null;
        $policy->reportOnly = ($config['mode'] ?? 'enforce') === 'report';
        $policy->needsRecord = ($config['needs_record'] ?? false) === true;

        if (isset($config['mode']) && ! in_array($config['mode'], ['enforce', 'report'], true)) {
            $policy->problems[] = "Governance policy '{$name}': mode must be 'enforce' or 'report' and 'enforce' is used.";
        }

        if (isset($config['rule'])) {
            if ($config['rule'] instanceof Closure) {
                $policy->rule = $config['rule'];
                $policy->problems[] = "Governance policy '{$name}' has a closure as its rule in config, which php artisan config:cache cannot store. Use an invokable class, or Architect::governance()->define().";
            } elseif (is_string($config['rule']) && class_exists($config['rule']) && method_exists($config['rule'], '__invoke')) {
                $policy->rule = $config['rule'];
            } else {
                $policy->problems[] = "Governance policy '{$name}': rule must be an invokable class and is ignored.";
            }
        }

        return $policy;
    }

    /** @param  string|list<string>  $patterns */
    public function appliesTo(string|array $patterns): self
    {
        $clone = clone $this;
        $clone->appliesTo = $clone->patterns($patterns, 'appliesTo');

        return $clone;
    }

    /** @param  string|list<string>  $patterns */
    public function except(string|array $patterns): self
    {
        $clone = clone $this;
        $clone->except = $clone->patterns($patterns, 'except');

        return $clone;
    }

    /** Allow only between `$from` (inclusive) and `$until` (exclusive), as `H:i`. A window that ends before it starts runs overnight. */
    public function hours(string $from, string $until): self
    {
        $clone = clone $this;
        $clone->hours = $clone->parseHours([$from, $until]) ?? throw new InvalidArgumentException("hours('{$from}', '{$until}'): use H:i, and different times.");

        return $clone;
    }

    /** @param  list<string>  $days  mon, tue, wed, thu, fri, sat, sun */
    public function days(array $days): self
    {
        $clone = clone $this;
        $clone->days = $clone->parseDays($days) ?? throw new InvalidArgumentException('days(): use mon, tue, wed, thu, fri, sat, sun.');

        return $clone;
    }

    public function timezone(string $timezone): self
    {
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            throw new InvalidArgumentException("timezone('{$timezone}') is not a known timezone.");
        }

        $clone = clone $this;
        $clone->timezone = $timezone;

        return $clone;
    }

    public function exemptRoles(string ...$roles): self
    {
        $clone = clone $this;
        $clone->exemptRoles = array_values($roles);

        return $clone;
    }

    /** Users holding this permission node (by the configured resolver: roles, Gate, Spatie) are never blocked by the policy. */
    public function unlessCan(string $node): self
    {
        $clone = clone $this;
        $clone->unlessCan = $node;

        return $clone;
    }

    public function requiresConsent(string ...$policies): self
    {
        $clone = clone $this;
        $clone->requiresConsent = array_values($policies);

        return $clone;
    }

    /**
     * A rule of your own. It receives the GovernanceContext and returns true to allow, false to block, or a string to block
     * with that message. Use an invokable class name where the policy is declared in config.
     *
     * @param  Closure(GovernanceContext): mixed|class-string  $rule
     */
    public function rule(Closure|string $rule): self
    {
        if (is_string($rule) && (! class_exists($rule) || ! method_exists($rule, '__invoke'))) {
            throw new InvalidArgumentException("rule(): '{$rule}' is not an invokable class.");
        }

        $clone = clone $this;
        $clone->rule = $rule;

        return $clone;
    }

    public function message(string $message): self
    {
        $clone = clone $this;
        $clone->message = $message;

        return $clone;
    }

    /** Log and dispatch an event when the policy would block, but let the action go ahead. For trying a policy out. */
    public function reportOnly(bool $reportOnly = true): self
    {
        $clone = clone $this;
        $clone->reportOnly = $reportOnly;

        return $clone;
    }

    /** Ask this policy only about a real record: not when a button is being drawn, nor for `create`. */
    public function needsRecord(bool $needsRecord = true): self
    {
        $clone = clone $this;
        $clone->needsRecord = $needsRecord;

        return $clone;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function isReportOnly(): bool
    {
        return $this->reportOnly;
    }

    /** @return list<string> */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @return list<string> */
    public function patternsApplied(): array
    {
        return $this->appliesTo;
    }

    public function covers(string $action): bool
    {
        foreach ($this->appliesTo as $pattern) {
            if (Role::matches($pattern, $action)) {
                foreach ($this->except as $except) {
                    if (Role::matches($except, $action)) {
                        return false;
                    }
                }

                return true;
            }
        }

        return false;
    }

    /** Whether this user is never blocked by the policy. */
    public function exempts(GovernanceContext $context): bool
    {
        if ($this->exemptRoles !== [] && $context->hasRole(...$this->exemptRoles)) {
            return true;
        }

        return $this->unlessCan !== null && $context->can($this->unlessCan);
    }

    /** Why the action is blocked, or null when this policy allows it. Does not look at exemptions or patterns. */
    public function violation(GovernanceContext $context): ?string
    {
        if ($this->needsRecord && $context->record === null) {
            return null;
        }

        if ($this->hours !== null || $this->days !== null) {
            $now = $context->now()->setTimezone($this->timezone ?? config('app.timezone', 'UTC'));

            if ($this->days !== null && ! in_array($now->dayOfWeekIso, $this->days, true)) {
                return $this->message ?? __('architect::architect.governance_not_allowed_day', [
                    'day' => $now->settings(['locale' => LocaleFormatter::locale()])->isoFormat('dddd'),
                ]);
            }

            if ($this->hours !== null && ! $this->withinHours($now)) {
                return $this->message ?? __('architect::architect.governance_allowed_hours', [
                    'start' => $this->clock($this->hours[0]),
                    'end' => $this->clock($this->hours[1]),
                    'timezone' => $now->getTimezone()->getName(),
                ]);
            }
        }

        foreach ($this->requiresConsent as $consent) {
            if (! $context->hasConsent($consent)) {
                return $this->message ?? __('architect::architect.governance_consent_required', ['consent' => $consent]);
            }
        }

        if ($this->rule !== null) {
            $rule = is_string($this->rule) ? app($this->rule) : $this->rule;
            $verdict = $rule($context);

            if (is_string($verdict) && $verdict !== '') {
                return $verdict;
            }

            if ($verdict === false) {
                return $this->message ?? __('architect::architect.governance_policy_blocked', ['policy' => $this->label]);
            }
        }

        return null;
    }

    private function withinHours(CarbonImmutable $now): bool
    {
        [$from, $until] = $this->hours ?? [0, 0];
        $minute = $now->hour * 60 + $now->minute;

        return $from < $until ? ($minute >= $from && $minute < $until) : ($minute >= $from || $minute < $until);
    }

    private function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @return list<string>
     */
    private function patterns(mixed $patterns, string $where): array
    {
        $valid = [];

        foreach ((array) $patterns as $pattern) {
            if (is_string($pattern) && preg_match(self::PATTERN, $pattern) === 1) {
                $valid[] = $pattern;
            } else {
                $this->problems[] = "Governance policy '{$this->name}': {$where} has an entry that is not an action pattern and is ignored.";
            }
        }

        return $valid;
    }

    /** @return array{0: int, 1: int}|null */
    private function parseHours(mixed $hours): ?array
    {
        if (is_array($hours) && count($hours) === 2) {
            $from = $this->minutes($hours[0] ?? null);
            $until = $this->minutes($hours[1] ?? null);

            if ($from !== null && $until !== null && $from !== $until) {
                return [$from, $until];
            }
        }

        $this->problems[] = "Governance policy '{$this->name}': hours must be two different times as ['09:00', '18:00'] and is ignored.";

        return null;
    }

    private function minutes(mixed $time): ?int
    {
        if (! is_string($time) || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/D', $time, $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** @return list<int>|null */
    private function parseDays(mixed $days): ?array
    {
        $parsed = [];

        foreach ((array) $days as $day) {
            $key = is_string($day) ? strtolower(substr($day, 0, 3)) : '';

            if (! isset(self::DAYS[$key])) {
                $this->problems[] = "Governance policy '{$this->name}': days has an entry that is not a weekday (mon ... sun), so days is ignored.";

                return null;
            }

            $parsed[] = self::DAYS[$key];
        }

        return $parsed === [] ? null : array_values(array_unique($parsed));
    }
}
