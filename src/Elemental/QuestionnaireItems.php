<?php

declare(strict_types=1);

namespace Entelechy\Architect\Elemental;

use InvalidArgumentException;

/**
 * Validates the questions of <x-architect::questionnaire>.
 *
 * A question has a unique `name`, a `prompt` and a `type` of `single`, `multiple` or `text`. Choice questions need `choices`
 * (`value`, `label`, optional `description`) and may allow a free-text alternative with `other` (`['label' => …, 'placeholder' => …]`).
 * Optional: `description`, `required`, and for text questions `placeholder` and `maxLength`.
 */
final class QuestionnaireItems
{
    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $items): array
    {
        if (! array_is_list($items) || $items === [] || count($items) > 30) {
            throw new InvalidArgumentException('A questionnaire requires a list of one to 30 questions.');
        }
        $names = [];

        return array_map(static function (mixed $item) use (&$names): array {
            if (! is_array($item) || array_diff(array_keys($item), ['name', 'prompt', 'description', 'type', 'required', 'choices', 'other', 'placeholder', 'maxLength']) !== []) {
                throw new InvalidArgumentException('A question must be an array using only name, prompt, description, type, required, choices, other, placeholder and maxLength.');
            }
            if (! isset($item['name']) || ! is_string($item['name']) || preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $item['name']) !== 1 || in_array($item['name'], $names, true)) {
                throw new InvalidArgumentException('Every question needs a unique name of letters, digits, hyphens and underscores, starting with a letter.');
            }
            $names[] = $item['name'];
            foreach (['prompt', 'description', 'placeholder'] as $text) {
                if (isset($item[$text]) && (! is_string($item[$text]) || trim($item[$text]) === '' || strlen($item[$text]) > 500)) {
                    throw new InvalidArgumentException("A question {$text} must be a short non-empty string.");
                }
            }
            if (! isset($item['prompt'])) {
                throw new InvalidArgumentException('Every question needs a prompt.');
            }
            $type = $item['type'] ?? 'single';
            if (! in_array($type, ['single', 'multiple', 'text'], true)) {
                throw new InvalidArgumentException('A question type must be single, multiple or text.');
            }
            if (isset($item['required']) && ! is_bool($item['required'])) {
                throw new InvalidArgumentException('A question required flag must be true or false.');
            }
            if (isset($item['maxLength']) && (! is_int($item['maxLength']) || $item['maxLength'] < 1 || $item['maxLength'] > 10000)) {
                throw new InvalidArgumentException('A question maxLength must be an integer from 1 to 10000.');
            }
            $choices = [];
            if ($type === 'text') {
                if (isset($item['choices']) || isset($item['other'])) {
                    throw new InvalidArgumentException('A text question cannot have choices or an other answer.');
                }
            } else {
                if (! isset($item['choices']) || ! is_array($item['choices']) || ! array_is_list($item['choices']) || $item['choices'] === [] || count($item['choices']) > 30) {
                    throw new InvalidArgumentException('A choice question requires one to 30 choices.');
                }
                $values = [];
                foreach ($item['choices'] as $choice) {
                    if (! is_array($choice) || array_diff(array_keys($choice), ['value', 'label', 'description']) !== []
                        || ! isset($choice['value'], $choice['label']) || ! is_string($choice['value']) || $choice['value'] === '' || $choice['value'] === '__other__'
                        || ! is_string($choice['label']) || trim($choice['label']) === '' || in_array($choice['value'], $values, true)
                        || (isset($choice['description']) && ! is_string($choice['description']))) {
                        throw new InvalidArgumentException('Each choice needs a unique non-empty value and a label, and may have a description.');
                    }
                    $values[] = $choice['value'];
                    $choices[] = ['value' => $choice['value'], 'label' => $choice['label'], 'description' => $choice['description'] ?? null];
                }
            }
            $other = null;
            if (isset($item['other'])) {
                if (! is_array($item['other']) || array_diff(array_keys($item['other']), ['label', 'placeholder']) !== []
                    || ! isset($item['other']['label']) || ! is_string($item['other']['label']) || trim($item['other']['label']) === '') {
                    throw new InvalidArgumentException('A question other answer needs a label and may have a placeholder.');
                }
                $other = ['label' => $item['other']['label'], 'placeholder' => $item['other']['placeholder'] ?? null];
            }

            return [
                'name' => $item['name'],
                'prompt' => $item['prompt'],
                'description' => $item['description'] ?? null,
                'type' => $type,
                'required' => $item['required'] ?? false,
                'choices' => $choices,
                'other' => $other,
                'placeholder' => $item['placeholder'] ?? null,
                'maxLength' => $item['maxLength'] ?? null,
            ];
        }, $items);
    }
}
