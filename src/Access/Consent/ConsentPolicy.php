<?php

declare(strict_types=1);

namespace Entelechy\Architect\Access\Consent;

/** A consent people can give: what it is called, which version of its wording is current, and the wording itself. */
final class ConsentPolicy
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $version,
        public readonly string $text = '',
        public readonly ?string $url = null,
    ) {}

    public const KEY_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,119}$/D';

    public static function validKey(mixed $key): bool
    {
        return is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1;
    }

    /** @param  array<string, mixed>  $config */
    public static function fromConfig(string $key, array $config): self
    {
        return new self(
            key: $key,
            label: is_string($config['label'] ?? null) && $config['label'] !== '' ? $config['label'] : $key,
            version: isset($config['version']) && is_scalar($config['version']) ? mb_substr((string) $config['version'], 0, 60) : '1',
            text: is_string($config['text'] ?? null) ? $config['text'] : '',
            url: is_string($config['url'] ?? null) && $config['url'] !== '' ? $config['url'] : null,
        );
    }
}
