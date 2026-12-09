<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Validation;

use Closure;
use Entelechy\Architect\Forms\Support\MentionText;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Plain text with encoded mentions. Each mention's key must be known to the server and its stored label must
 * match the server's label, so a browser cannot store a misleading display name for a real key.
 */
final class MentionTextValue implements ValidationRule
{
    /** @param array<string, Closure(list<string>): array<string, string>> $resolvers trigger => keys => labels */
    public function __construct(
        private readonly array $resolvers,
        private readonly bool $multiline,
        private readonly ?int $maxLength,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(__('architect::architect.forms_mention_invalid'));

            return;
        }

        $controls = $this->multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x08\x0A-\x1F\x7F]/u';
        if (preg_match($controls, $value) === 1 || preg_match('//u', $value) !== 1) {
            $fail(__('architect::architect.forms_mention_invalid'));

            return;
        }

        $parsed = MentionText::parse($value, array_keys($this->resolvers));
        if ($this->maxLength !== null && mb_strlen($parsed['text']) > $this->maxLength) {
            $fail(__('validation.max.string', ['max' => $this->maxLength]));

            return;
        }

        $byTrigger = [];
        foreach ($parsed['mentions'] as $mention) {
            $byTrigger[$mention['trigger']][] = $mention;
        }

        foreach ($byTrigger as $trigger => $mentions) {
            $known = ($this->resolvers[$trigger])(array_values(array_unique(array_column($mentions, 'key'))));
            foreach ($mentions as $mention) {
                if (! isset($known[$mention['key']]) || (string) $known[$mention['key']] !== $mention['label']) {
                    $fail(__('architect::architect.forms_mention_unknown'));

                    return;
                }
            }
        }
    }
}
