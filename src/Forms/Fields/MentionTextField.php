<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;
use Entelechy\Architect\Forms\Support\MentionText;
use Entelechy\Architect\Forms\Validation\MentionTextValue;
use InvalidArgumentException;

/**
 * Single or multiline text with mentions for any number of triggers. The stored value is plain text in which a
 * mention is encoded as `@[Ada Lovelace](user-1)`; see MentionText for escaping and parse() for reading it.
 * Every stored key and label is checked on the server against the host's options or resolver.
 *
 * Options: `key => label` pairs or a list of {key|value, label, description?}. A remote source receives
 * `?q=term&trigger=@` and returns the same shape as SuggestTextField sources; it must be paired with
 * resolveUsing(keys): array<key, label>, which validates stored mentions.
 */
class MentionTextField extends Field
{
    /** @var array<string, array{options: array<int|string, mixed>|Closure|null, source: string|null, resolve: Closure|null}> */
    private array $triggers = [];

    private bool $multiline = false;

    private int $rows = 3;

    private ?int $maxLength = null;

    private int $minChars = 0;

    /**
     * @param  array<int|string, mixed>|Closure(): array<int|string, mixed>|null  $options
     * @param  (Closure(list<string>): array<string, string>)|null  $resolveUsing
     */
    public function mentions(string $trigger, array|Closure|null $options = null, ?string $source = null, ?Closure $resolveUsing = null): static
    {
        MentionText::assertTriggers([$trigger]);
        if (($options === null) === ($source === null)) {
            throw new InvalidArgumentException('Mentions need either local options or a remote source.');
        }
        if ($source !== null && $resolveUsing === null) {
            throw new InvalidArgumentException('A remote mention source needs resolveUsing() so stored mentions can be validated.');
        }

        $clone = clone $this;
        $clone->triggers[$trigger] = ['options' => $options, 'source' => $source, 'resolve' => $resolveUsing];

        return $clone;
    }

    public function multiline(bool $multiline = true, int $rows = 3): static
    {
        if ($rows < 1) {
            throw new InvalidArgumentException('Rows must be positive.');
        }

        $clone = clone $this;
        $clone->multiline = $multiline;
        $clone->rows = $rows;

        return $clone;
    }

    public function maxLength(int $length): static
    {
        if ($length < 1) {
            throw new InvalidArgumentException('Maximum length must be positive.');
        }

        $clone = clone $this;
        $clone->maxLength = $length;

        return $clone;
    }

    public function minChars(int $characters): static
    {
        $clone = clone $this;
        $clone->minChars = max(0, $characters);

        return $clone;
    }

    public function isMultiline(): bool
    {
        return $this->multiline;
    }

    public function getRows(): int
    {
        return $this->rows;
    }

    public function getMaxLength(): ?int
    {
        return $this->maxLength;
    }

    public function getMinChars(): int
    {
        return $this->minChars;
    }

    /** @return array<string, array{options: list<array{value: string, label: string, description: string}>, source: string|null}> */
    public function getClientTriggers(): array
    {
        $this->assertConfigured();

        return array_map(fn (array $config): array => [
            'options' => $config['source'] === null ? $this->normalizedOptions($config['options']) : [],
            'source' => $config['source'],
        ], $this->triggers);
    }

    /** @return array{text: string, mentions: list<array{trigger: string, label: string, key: string, start: int, end: int}>} */
    public function parse(?string $value): array
    {
        return MentionText::parse($value ?? '', array_keys($this->triggers));
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.mention-text';
    }

    public function getRules(): array
    {
        $resolvers = array_map(fn (array $config): Closure => $config['resolve'] ?? function (array $keys) use ($config): array {
            $labels = [];
            foreach ($this->normalizedOptions($config['options']) as $option) {
                $labels[$option['value']] = $option['label'];
            }

            return array_intersect_key($labels, array_flip($keys));
        }, $this->triggers);

        $rules = parent::getRules();
        $rules[] = 'string';
        $rules[] = new MentionTextValue($resolvers, $this->multiline, $this->maxLength);

        return $rules;
    }

    private function assertConfigured(): void
    {
        if ($this->triggers === []) {
            throw new InvalidArgumentException('MentionTextField requires at least one mentions() trigger.');
        }
    }

    /**
     * @param  array<int|string, mixed>|Closure|null  $options
     * @return list<array{value: string, label: string, description: string}>
     */
    private function normalizedOptions(array|Closure|null $options): array
    {
        $options = $options instanceof Closure ? $options() : ($options ?? []);
        $normalized = [];

        foreach ($options as $key => $option) {
            $value = is_array($option) ? ($option['key'] ?? $option['value'] ?? null) : $key;
            $label = is_array($option) ? ($option['label'] ?? null) : $option;
            if ((! is_string($value) && ! is_int($value)) || preg_match(MentionText::KEY_PATTERN, (string) $value) !== 1
                || ! is_string($label) || preg_match('/^[^\]\n\r]{1,100}$/u', $label) !== 1) {
                throw new InvalidArgumentException('Mention options need keys matching [A-Za-z0-9_.:-] and single-line labels without "]".');
            }
            $normalized[] = ['value' => (string) $value, 'label' => $label, 'description' => is_array($option) ? (string) ($option['description'] ?? '') : ''];
        }

        return $normalized;
    }
}
