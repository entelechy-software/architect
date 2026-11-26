<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues;

use Closure;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;

/**
 * What Architect's queued work needs from the request that started it, and how to give it back inside a worker.
 *
 * A queued job has no request: no signed-in user, no tenant, no locale. Architect's jobs therefore store *who asked* (the
 * user's class and key, never the user) and anything else you ask them to carry, and `run()` restores both around the work:
 *
 *   - the user is loaded again and made the signed-in user for the duration, so permissions, roles, policies and
 *     governance are decided for them, now, rather than for whoever they were when the job was queued;
 *   - `captureUsing()` / `restoreUsing()` carry your own context (a tenant, a locale) the same way.
 *
 * A user who no longer exists, or cannot be loaded, stops the job: work done for someone is not done for nobody.
 */
final class QueueManager
{
    private ?Closure $capture = null;

    private ?Closure $restore = null;

    private ?Closure $resolveUser = null;

    /**
     * Says what to remember about the request when work is queued. Return an array of plain values (they are stored as JSON).
     *
     * @param  Closure(): array<string, mixed>  $capture
     */
    public function captureUsing(Closure $capture): void
    {
        $this->capture = $capture;
    }

    /**
     * Receives what `captureUsing()` returned, inside the worker, before the work starts: make that tenant current, set the locale.
     *
     * @param  Closure(array<string, mixed>): void  $restore
     */
    public function restoreUsing(Closure $restore): void
    {
        $this->restore = $restore;
    }

    /**
     * Loads the user a job acts for, from the class and key it stored. The default handles Eloquent users (by morph class).
     * Provide this when your users are not Eloquent models, or are found some other way.
     *
     * @param  Closure(string, string): ?Authenticatable  $resolve
     */
    public function resolveUserUsing(Closure $resolve): void
    {
        $this->resolveUser = $resolve;
    }

    /** What to store with queued work started by this user (the signed-in user when none is given). */
    public function capture(?Authenticatable $user = null): QueuedContext
    {
        $user ??= ArchitectUser::current();
        $type = null;
        $id = null;

        if ($user !== null) {
            $type = $user instanceof Model ? $user->getMorphClass() : $user::class;
            $id = (string) $user->getAuthIdentifier();
        }

        $extra = $this->capture !== null ? ($this->capture)() : [];

        return new QueuedContext($type, $id, is_array($extra) ? $extra : []);
    }

    /** The user a context stands for, or null for work started by no one. */
    public function userFor(QueuedContext $context): ?Authenticatable
    {
        if ($context->userType === null || $context->userId === null) {
            return null;
        }

        if ($this->resolveUser !== null) {
            return ($this->resolveUser)($context->userType, $context->userId);
        }

        $class = Relation::getMorphedModel($context->userType) ?? $context->userType;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class) || ! is_subclass_of($class, Authenticatable::class)) {
            return null;
        }

        $user = $class::query()->find($context->userId);

        return $user instanceof Authenticatable ? $user : null;
    }

    /**
     * Runs work as the user a context stands for, with your restore hook applied. The user is the signed-in user (on the
     * guard Architect uses) while it runs, and is signed out again afterwards.
     *
     * @template T
     *
     * @param  Closure(?Authenticatable): T  $work
     * @return T
     *
     * @throws UserNotFound when the context names a user who cannot be loaded
     */
    public function run(QueuedContext $context, Closure $work): mixed
    {
        $user = $this->userFor($context);

        if ($user === null && $context->userType !== null) {
            throw new UserNotFound('The person who started this can no longer be found, so it was not run.');
        }

        if ($this->restore !== null) {
            ($this->restore)($context->extra);
        }

        $guard = config('architect.auth_guard');
        $guard = is_string($guard) && $guard !== '' ? $guard : null;
        $auth = Auth::guard($guard);

        if ($user !== null) {
            $auth->setUser($user);
        }

        try {
            return $work($user);
        } finally {
            if ($user !== null) {
                // A worker serves many jobs: nobody is left signed in for the next.
                Auth::forgetGuards();
            }
        }
    }

    /** Applies Architect's queue settings to a job. */
    public function route(object $job, ?string $connection = null, ?string $queue = null): void
    {
        $connection ??= config('architect.queues.connection');
        $queue ??= config('architect.queues.queue');

        if (is_string($connection) && $connection !== '' && method_exists($job, 'onConnection')) {
            $job->onConnection($connection);
        }

        if (is_string($queue) && $queue !== '' && method_exists($job, 'onQueue')) {
            $job->onQueue($queue);
        }
    }
}
