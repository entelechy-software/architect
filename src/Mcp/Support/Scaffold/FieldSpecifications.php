<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support\Scaffold;

use InvalidArgumentException;

final class FieldSpecifications
{
    /** @var array<string, array{class: string, column: string, migration: string, rule: string}> */
    public const TYPES = [
        'text' => ['class' => 'TextField', 'column' => 'text', 'migration' => 'string', 'rule' => 'string|max:255'],
        'textarea' => ['class' => 'TextareaField', 'column' => 'textarea', 'migration' => 'text', 'rule' => 'string'],
        'integer' => ['class' => 'IntegerField', 'column' => 'number', 'migration' => 'integer', 'rule' => 'integer'],
        'decimal' => ['class' => 'DecimalField', 'column' => 'number', 'migration' => 'decimal', 'rule' => 'numeric'],
        'date' => ['class' => 'DateField', 'column' => 'date', 'migration' => 'date', 'rule' => 'date'],
        'datetime' => ['class' => 'DateTimeField', 'column' => 'datetime', 'migration' => 'dateTime', 'rule' => 'date'],
        'checkbox' => ['class' => 'CheckboxField', 'column' => 'checkbox', 'migration' => 'boolean', 'rule' => 'boolean'],
        'select' => ['class' => 'SelectField', 'column' => 'select', 'migration' => 'string', 'rule' => 'string|max:255'],
    ];

    /**
     * @return list<array{name: string, type: string, label: string, required: bool, sortable: bool, options: array<string, string>}>
     */
    public static function normalise(mixed $fields): array
    {
        if (! is_array($fields) || ! array_is_list($fields) || count($fields) < 1 || count($fields) > 40) {
            throw new InvalidArgumentException('fields must be a list of 1–40 field specifications.');
        }
        $result = [];
        $names = [];
        foreach ($fields as $field) {
            if (! is_array($field)) {
                throw new InvalidArgumentException('Each field must be an object.');
            }
            $name = $field['name'] ?? null;
            $type = $field['type'] ?? null;
            $label = $field['label'] ?? $name;
            $required = $field['required'] ?? true;
            $sortable = $field['sortable'] ?? false;
            if (! is_string($name) || ! preg_match('/^[a-z][a-z0-9_]{0,62}$/', $name)
                || in_array($name, ['id', 'created_at', 'updated_at', 'deleted_at'], true) || isset($names[$name])) {
                throw new InvalidArgumentException('Field names must be unique snake_case identifiers, excluding id and timestamp columns.');
            }
            if (! is_string($type) || ! isset(self::TYPES[$type])) {
                throw new InvalidArgumentException('Unsupported field type. Choose: '.implode(', ', array_keys(self::TYPES)).'.');
            }
            if (! is_string($label) || $label === '' || strlen($label) > 200 || ! is_bool($required) || ! is_bool($sortable)) {
                throw new InvalidArgumentException('Each label must be a non-empty string of at most 200 bytes; required and sortable must be boolean.');
            }
            $options = $field['options'] ?? [];
            if (! is_array($options)) {
                throw new InvalidArgumentException("Options for '{$name}' must be an object mapping values to labels.");
            }
            if ($type === 'select' && $options === []) {
                throw new InvalidArgumentException("Select field '{$name}' requires non-empty options mapping values to labels.");
            }
            if ($type !== 'select' && $options !== []) {
                throw new InvalidArgumentException('Options are only supported on select fields.');
            }
            foreach ($options as $key => $option) {
                if (! is_string($option) || strlen((string) $key) > 255 || strlen($option) > 255) {
                    throw new InvalidArgumentException("Options for '{$name}' must map short scalar values to string labels.");
                }
            }
            $names[$name] = true;
            $result[] = compact('name', 'type', 'label', 'required', 'sortable', 'options');
        }

        return $result;
    }

    public static function literal(string $value): string
    {
        return var_export($value, true);
    }

    public static function validPhpClass(string $name): bool
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9_]{0,79}$/', $name)) {
            return false;
        }

        try {
            return token_get_all('<?php class '.$name.' {}', TOKEN_PARSE) !== [];
        } catch (\ParseError) {
            return false;
        }
    }

    public static function validAppNamespace(string $namespace): bool
    {
        if (! preg_match('/^App(?:\\\\[A-Z][A-Za-z0-9_]{0,79})+$/', $namespace)) {
            return false;
        }

        try {
            return token_get_all('<?php namespace '.$namespace.'; class ScaffoldProbe {}', TOKEN_PARSE) !== [];
        } catch (\ParseError) {
            return false;
        }
    }
}
