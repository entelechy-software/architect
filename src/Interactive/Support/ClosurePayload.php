<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Support;

use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Laravel\SerializableClosure\SerializableClosure;
use LogicException;
use ReflectionFunction;
use Throwable;

/**
 * Carries a builder's configuration, closures included, through the page to a Livewire component and back.
 *
 * A Livewire component is rebuilt on every request, so a closure written in a Blade view (`->onMove(fn ...)`) would
 * be gone by the time a card is dropped. The configuration is serialised instead, encrypted with the application key
 * (so the browser can neither read nor alter it) and passed to the component as a locked property.
 */
final class ClosurePayload
{
    /** @param  array<string, mixed>  $data  Scalars, arrays and closures. */
    public static function encode(array $data): string
    {
        try {
            $seen = [];

            return Crypt::encryptString(serialize(self::wrap($data, $seen)));
        } catch (Throwable $e) {
            throw new LogicException('An interactive component could not be prepared because one of its closures cannot be serialised: '.$e->getMessage().' Do not capture $this, a request, a connection or other resources with `use`; capture ids or plain values instead.', 0, $e);
        }
    }

    /** @return array<string, mixed> */
    public static function decode(string $payload): array
    {
        try {
            $data = unserialize(Crypt::decryptString($payload));
        } catch (DecryptException $e) {
            throw new LogicException('The interactive component payload is invalid or was encrypted with a different application key.', 0, $e);
        }

        if (! is_array($data)) {
            throw new LogicException('The interactive component payload is malformed.');
        }

        return self::unwrap($data);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<string, true>  $seen  Closures met so far, by where they are written.
     * @return array<array-key, mixed>
     */
    private static function wrap(array $data, array &$seen): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof Closure) {
                self::assertDistinct($value, $seen);
                $data[$key] = new SerializableClosure(self::unbind($value));
            } elseif (is_array($value)) {
                $data[$key] = self::wrap($value, $seen);
            }
        }

        return $data;
    }

    /**
     * The serialiser finds a closure's source by its line and parameter names, so two closures with the same
     * parameters on one line cannot be told apart and the second silently becomes a copy of the first.
     *
     * @param  array<string, true>  $seen
     */
    private static function assertDistinct(Closure $closure, array &$seen): void
    {
        $reflection = new ReflectionFunction($closure);
        $parameters = implode(',', array_map(fn ($parameter): string => $parameter->getName(), $reflection->getParameters()));
        $signature = $reflection->getFileName().':'.$reflection->getStartLine().':'.$parameters;

        if (isset($seen[$signature])) {
            throw new LogicException('Two closures with the same parameters are written on the same line ('.basename((string) $reflection->getFileName()).':'.$reflection->getStartLine().'). Put each closure on its own line, or give them different parameter names.');
        }

        $seen[$signature] = true;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private static function unwrap(array $data): array
    {
        foreach ($data as $key => $value) {
            if ($value instanceof SerializableClosure) {
                $data[$key] = $value->getClosure();
            } elseif (is_array($value)) {
                $data[$key] = self::unwrap($value);
            }
        }

        return $data;
    }

    /** A closure written in a Blade view or a test is bound to that object; drop it unless the closure really needs it. */
    private static function unbind(Closure $closure): Closure
    {
        $reflection = new ReflectionFunction($closure);

        if ($reflection->getClosureThis() === null) {
            return $closure;
        }

        $bound = @Closure::bind($closure, null, $reflection->getClosureScopeClass()?->getName());

        return $bound ?? $closure;
    }
}
