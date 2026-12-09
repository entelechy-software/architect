<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields;

use Closure;
use InvalidArgumentException;

/**
 * Free-text entry assisted by local or remote suggestions. The submitted value is always the text in the
 * input, so values that are not in the suggestion list are valid. A remote source receives `?q=` and returns
 * a JSON list of strings or {value, label?, description?} objects (optionally wrapped in {"results": [...]});
 * only the newest response is shown, so slow earlier responses cannot overwrite later ones.
 */
class SuggestTextField extends Field
{
    /** @var array<int|string, mixed>|Closure(Closure(string): mixed): array<int|string, mixed> */
    private array|Closure $suggestions = [];

    private ?string $sourceUrl = null;

    private int $minChars = 1;

    private int $limit = 8;

    private int $debounce = 250;

    private ?int $maxLength = null;

    /** @param array<int|string, mixed>|Closure(Closure(string): mixed): array<int|string, mixed> $suggestions */
    public function suggestions(array|Closure $suggestions): static
    {
        $clone = clone $this;
        $clone->suggestions = $suggestions;

        return $clone;
    }

    public function source(string $url): static
    {
        if (trim($url) === '') {
            throw new InvalidArgumentException('A suggestion source URL must not be empty.');
        }

        $clone = clone $this;
        $clone->sourceUrl = $url;

        return $clone;
    }

    public function minChars(int $characters): static
    {
        if ($characters < 0) {
            throw new InvalidArgumentException('Minimum characters must not be negative.');
        }

        $clone = clone $this;
        $clone->minChars = $characters;

        return $clone;
    }

    public function limit(int $limit): static
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('The suggestion limit must be between 1 and 100.');
        }

        $clone = clone $this;
        $clone->limit = $limit;

        return $clone;
    }

    public function debounce(int $milliseconds): static
    {
        if ($milliseconds < 0) {
            throw new InvalidArgumentException('Debounce must not be negative.');
        }

        $clone = clone $this;
        $clone->debounce = $milliseconds;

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

    /**
     * Local suggestions as a list. Associative arrays use their values as suggestions, so `key => label` option
     * arrays suggest the label text that will be stored.
     *
     * @return list<mixed>
     */
    public function getSuggestions(Closure $get): array
    {
        $suggestions = $this->suggestions instanceof Closure ? ($this->suggestions)($get) : $this->suggestions;

        return array_is_list($suggestions) ? $suggestions : array_values($suggestions);
    }

    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function getMinChars(): int
    {
        return $this->minChars;
    }

    public function getLimit(): int
    {
        return $this->limit;
    }

    public function getDebounce(): int
    {
        return $this->debounce;
    }

    public function getMaxLength(): ?int
    {
        return $this->maxLength;
    }

    public function getViewName(): string
    {
        return 'architect::forms.fields.suggest-text';
    }

    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules[] = 'string';

        if ($this->maxLength !== null) {
            $rules[] = "max:{$this->maxLength}";
        }

        return $rules;
    }
}
