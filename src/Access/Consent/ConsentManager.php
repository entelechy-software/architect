<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Consent;

use Closure;
use Entelechy\Architect\Access\Consent\Events\ConsentGranted;
use Entelechy\Architect\Access\Consent\Events\ConsentWithdrawn;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The consent ledger. Consent policies come from `config('architect.consent.policies')` and from `define()` /
 * `defineUsing()` (the latter wins for the same key). A policy has a current version; agreeing records that version, and
 * when the version changes everyone who agreed to an older one is "outdated" until they agree again.
 *
 * The status of a subject for a policy is read from their most recent record:
 *
 *   granted    the current version, not withdrawn
 *   outdated   an earlier version, not withdrawn
 *   withdrawn  the most recent record was withdrawn
 *   none       no record
 *
 * A subject is a model (a Member, a User) or any authenticatable. Nothing here edits history: a withdrawal stamps the
 * record, and agreeing again adds a new one.
 */
final class ConsentManager
{
    /** @var array<string, ConsentPolicy> */
    private array $defined = [];

    private ?Closure $definitions = null;

    /** @var array<string, ConsentPolicy>|null */
    private ?array $resolved = null;

    /** @param  ConsentPolicy|array<string, mixed>  $policy */
    public function define(string $key, ConsentPolicy|array $policy): void
    {
        if (! ConsentPolicy::validKey($key)) {
            throw new InvalidArgumentException("Consent policy key '{$key}' is not valid: use letters, digits and - _ . : (up to 120 characters).");
        }

        $this->defined[$key] = $policy instanceof ConsentPolicy ? $policy : ConsentPolicy::fromConfig($key, $policy);
        $this->resolved = null;
    }

    /**
     * Supplies policies from code, for wording or versions kept in a database. Return `['key' => ['label' => ..., 'version' => ..., 'text' => ...]]`.
     *
     * @param  Closure(): array<string, mixed>  $definitions
     */
    public function defineUsing(Closure $definitions): void
    {
        $this->definitions = $definitions;
        $this->resolved = null;
    }

    public function refresh(): void
    {
        $this->resolved = null;
    }

    /** @return array<string, ConsentPolicy> */
    public function policies(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $policies = [];
        $sources = [config('architect.consent.policies', []), $this->definitions !== null ? ($this->definitions)() : []];

        foreach ($sources as $source) {
            foreach (is_array($source) ? $source : [] as $key => $config) {
                if (! is_string($key) || ! ConsentPolicy::validKey($key)) {
                    continue;
                }

                $policies[$key] = $config instanceof ConsentPolicy ? $config : (is_array($config) ? ConsentPolicy::fromConfig($key, $config) : null);
            }
        }

        $policies = array_filter($policies);

        return $this->resolved = [...$policies, ...$this->defined];
    }

    public function policy(string $key): ?ConsentPolicy
    {
        return $this->policies()[$key] ?? null;
    }

    /** The version a status is judged against: the one given, else the policy's. Null when neither is known (any version counts). */
    public function currentVersion(string $policy, ?string $version = null): ?string
    {
        return $version ?? $this->policy($policy)?->version;
    }

    /**
     * Records that the subject agreed. Agreeing to a version they already hold (and have not withdrawn) records nothing new.
     *
     * @param  array{source?: string, note?: string, recorded_by?: string}  $context
     */
    public function grant(mixed $subject, string $policy, ?string $version = null, array $context = []): ConsentRecord
    {
        $version = $this->currentVersion($policy, $version);

        if ($version === null) {
            throw new InvalidArgumentException("Consent policy '{$policy}' is not defined and no version was given.");
        }

        [$type, $id] = $this->subjectKey($subject) ?? throw new InvalidArgumentException('A consent needs a subject to belong to.');

        $latest = $this->latestFor($type, $id, $policy);

        if ($latest !== null && $latest->withdrawn_at === null && $latest->version === $version) {
            return $latest;
        }

        $details = config('architect.consent.record_request_details') === true && app()->bound('request') ? request() : null;

        $record = ConsentRecord::query()->create([
            'subject_type' => $type,
            'subject_id' => $id,
            'policy' => $policy,
            'version' => $version,
            'granted_at' => now(),
            'source' => isset($context['source']) ? mb_substr($context['source'], 0, 60) : null,
            'recorded_by' => $context['recorded_by'] ?? null,
            'note' => $context['note'] ?? null,
            'ip_address' => $details?->ip(),
            'user_agent' => $details?->userAgent() !== null ? mb_substr((string) $details->userAgent(), 0, 255) : null,
        ]);

        event(new ConsentGranted($record));

        return $record;
    }

    /**
     * Records that the subject withdrew. Returns false when there was nothing to withdraw.
     *
     * @param  array{note?: string}  $context
     */
    public function withdraw(mixed $subject, string $policy, array $context = []): bool
    {
        $key = $this->subjectKey($subject);

        if ($key === null) {
            return false;
        }

        $latest = $this->latestFor($key[0], $key[1], $policy);

        if ($latest === null || $latest->withdrawn_at !== null) {
            return false;
        }

        $latest->forceFill([
            'withdrawn_at' => now(),
            'note' => $context['note'] ?? $latest->note,
        ])->save();

        event(new ConsentWithdrawn($latest));

        return true;
    }

    public function status(mixed $subject, string $policy, ?string $version = null): ConsentStatus
    {
        $key = $this->subjectKey($subject);
        $latest = $key === null ? null : $this->latestFor($key[0], $key[1], $policy);

        if ($latest === null) {
            return ConsentStatus::None;
        }

        if ($latest->withdrawn_at !== null) {
            return ConsentStatus::Withdrawn;
        }

        $current = $this->currentVersion($policy, $version);

        return $current === null || $latest->version === $current ? ConsentStatus::Granted : ConsentStatus::Outdated;
    }

    /** Whether the subject has agreed to the current version and not withdrawn. */
    public function has(mixed $subject, string $policy, ?string $version = null): bool
    {
        return $this->status($subject, $policy, $version) === ConsentStatus::Granted;
    }

    /** @param  list<string>  $policies */
    public function hasAll(mixed $subject, array $policies): bool
    {
        foreach ($policies as $policy) {
            if (! $this->has($subject, $policy)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The policies, out of those given, that the subject has not agreed to in their current version.
     *
     * @param  list<string>  $policies
     * @return list<string>
     */
    public function missing(mixed $subject, array $policies): array
    {
        return array_values(array_filter($policies, fn (string $policy): bool => ! $this->has($subject, $policy)));
    }

    /** The subject's most recent record for a policy, if any. */
    public function latest(mixed $subject, string $policy): ?ConsentRecord
    {
        $key = $this->subjectKey($subject);

        return $key === null ? null : $this->latestFor($key[0], $key[1], $policy);
    }

    /**
     * Every record for the subject, newest first (for one policy, or all).
     *
     * @return Collection<int, ConsentRecord>
     */
    public function history(mixed $subject, ?string $policy = null): Collection
    {
        $key = $this->subjectKey($subject);

        if ($key === null) {
            return new Collection;
        }

        return ConsentRecord::query()
            ->where('subject_type', $key[0])
            ->where('subject_id', $key[1])
            ->when($policy !== null, fn ($query) => $query->where('policy', $policy))
            ->orderByDesc('granted_at')
            ->orderByDesc('id')
            ->get();
    }

    /** The signed-in user's status; false-ish for a guest. */
    public function currentUserHas(string $policy): bool
    {
        return $this->has(ArchitectUser::current(), $policy);
    }

    /**
     * How a model or authenticatable is stored as a subject: [type, id], or null for no subject.
     *
     * @return array{0: string, 1: string}|null
     */
    public function subjectKey(mixed $subject): ?array
    {
        if ($subject instanceof Model) {
            return $subject->getKey() === null ? null : [$subject->getMorphClass(), (string) $subject->getKey()];
        }

        if ($subject instanceof Authenticatable) {
            $id = $subject->getAuthIdentifier();

            return $id === null || $id === '' ? null : [$subject::class, (string) $id];
        }

        return null;
    }

    private function latestFor(string $type, string $id, string $policy): ?ConsentRecord
    {
        return ConsentRecord::query()
            ->where('subject_type', $type)
            ->where('subject_id', $id)
            ->where('policy', $policy)
            ->orderByDesc('granted_at')
            ->orderByDesc('id')
            ->first();
    }
}
