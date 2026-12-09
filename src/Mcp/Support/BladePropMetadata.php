<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use ParseError;
use PhpToken;
use RuntimeException;

final class BladePropMetadata
{
    /**
     * @return list<array{name: string, required: bool, type: ?string, has_default: bool, default_expression: ?string}>
     */
    public function parse(string $source): array
    {
        $props = [];
        $offset = 0;
        while (($directive = strpos($source, '@props', $offset)) !== false) {
            $open = $directive + strlen('@props');
            while (isset($source[$open]) && ctype_space($source[$open])) {
                $open++;
            }
            if (($source[$open] ?? null) !== '(') {
                $offset = $open;

                continue;
            }
            $expression = $this->directiveExpression($source, $open);
            $props = [...$props, ...$this->arrayProps($expression)];
            $offset = $open + strlen($expression) + 2;
        }

        $names = [];
        foreach ($props as $prop) {
            if (isset($names[$prop['name']])) {
                throw new RuntimeException("Duplicate Blade component prop '{$prop['name']}'.");
            }
            $names[$prop['name']] = true;
        }

        return $props;
    }

    private function directiveExpression(string $source, int $open): string
    {
        $start = $open + 1;
        $parentheses = 1;
        $quote = null;
        $escaped = false;
        $lineComment = false;
        $blockComment = false;
        for ($index = $start, $length = strlen($source); $index < $length; $index++) {
            $character = $source[$index];
            $next = $source[$index + 1] ?? '';
            if ($lineComment) {
                if ($character === "\n") {
                    $lineComment = false;
                }

                continue;
            }
            if ($blockComment) {
                if ($character === '*' && $next === '/') {
                    $blockComment = false;
                    $index++;
                }

                continue;
            }
            if ($quote !== null) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === $quote) {
                    $quote = null;
                }

                continue;
            }
            if ($character === "'" || $character === '"') {
                $quote = $character;
            } elseif ($character === '/' && $next === '*') {
                $blockComment = true;
                $index++;
            } elseif (($character === '/' && $next === '/') || $character === '#') {
                $lineComment = true;
            } elseif ($character === '(') {
                $parentheses++;
            } elseif ($character === ')' && --$parentheses === 0) {
                return trim(substr($source, $start, $index - $start));
            }
        }

        throw new RuntimeException('Cannot find the end of a Blade @props directive.');
    }

    /**
     * @return list<array{name: string, required: bool, type: ?string, has_default: bool, default_expression: ?string}>
     */
    private function arrayProps(string $expression): array
    {
        try {
            $tokens = array_values(PhpToken::tokenize('<?php '.$expression.';', TOKEN_PARSE));
        } catch (ParseError $exception) {
            throw new RuntimeException('Cannot parse a Blade @props array declaration.', previous: $exception);
        }
        $significant = array_values(array_filter($tokens, static fn (PhpToken $token): bool => ! $token->isIgnorable()));
        if (! isset($significant[0]) || ! $significant[0]->is('[')) {
            throw new RuntimeException('Blade @props must contain a literal PHP array.');
        }
        $entries = [];
        $segment = [];
        $brackets = 1;
        $parentheses = 0;
        $braces = 0;
        for ($index = 1, $count = count($significant); $index < $count; $index++) {
            $token = $significant[$index];
            if ($token->is('[')) {
                $brackets++;
            } elseif ($token->is(']')) {
                $brackets--;
                if ($brackets === 0) {
                    $this->appendProp($entries, $segment);
                    break;
                }
            } elseif ($token->is('(')) {
                $parentheses++;
            } elseif ($token->is(')')) {
                $parentheses--;
            } elseif ($token->is('{')) {
                $braces++;
            } elseif ($token->is('}')) {
                $braces--;
            }
            if ($token->is(',') && $brackets === 1 && $parentheses === 0 && $braces === 0) {
                $this->appendProp($entries, $segment);
                $segment = [];

                continue;
            }
            $segment[] = $token;
        }
        if ($brackets !== 0 || ! isset($significant[$index]) || ! $significant[$index]->is(']')) {
            throw new RuntimeException('Blade @props must contain a closed literal PHP array.');
        }
        if (count($significant) !== $index + 2 || ! $significant[$index + 1]->is(';')) {
            throw new RuntimeException('Unexpected expression after a Blade @props array.');
        }

        return $entries;
    }

    /**
     * @param  list<array{name: string, required: bool, type: ?string, has_default: bool, default_expression: ?string}>  $entries
     * @param  list<PhpToken>  $segment
     */
    private function appendProp(array &$entries, array $segment): void
    {
        if ($segment === []) {
            return;
        }
        $separator = null;
        $brackets = 0;
        $parentheses = 0;
        $braces = 0;
        foreach ($segment as $index => $token) {
            if ($token->is('[')) {
                $brackets++;
            } elseif ($token->is(']')) {
                $brackets--;
            } elseif ($token->is('(')) {
                $parentheses++;
            } elseif ($token->is(')')) {
                $parentheses--;
            } elseif ($token->is('{')) {
                $braces++;
            } elseif ($token->is('}')) {
                $braces--;
            } elseif ($token->is('=>') && $brackets === 0 && $parentheses === 0 && $braces === 0) {
                $separator = $index;
                break;
            }
        }
        $keyTokens = array_values(array_filter(
            array_slice($segment, 0, $separator),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        if (count($keyTokens) !== 1 || $keyTokens[0]->id !== T_CONSTANT_ENCAPSED_STRING) {
            throw new RuntimeException('Blade @props keys must be literal strings.');
        }
        $rawKey = $keyTokens[0]->text;
        $name = stripcslashes(substr($rawKey, 1, -1));
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_-]*$/D', $name) !== 1) {
            throw new RuntimeException('Blade @props contains an invalid prop name.');
        }
        $hasDefault = $separator !== null;
        $expressionTokens = $hasDefault ? array_slice($segment, $separator + 1) : [];
        $defaultExpression = $hasDefault ? trim(implode('', array_map(static fn (PhpToken $token): string => $token->text, $expressionTokens))) : null;
        if ($hasDefault && $defaultExpression === '') {
            throw new RuntimeException("Blade @props default for '{$name}' is empty.");
        }
        $type = $hasDefault ? $this->literalType($expressionTokens) : null;
        $entries[] = [
            'name' => $name,
            'required' => ! $hasDefault,
            'type' => $type,
            'has_default' => $hasDefault,
            'default_expression' => $defaultExpression,
        ];
    }

    /** @param  list<PhpToken>  $tokens */
    private function literalType(array $tokens): ?string
    {
        $tokens = array_values(array_filter($tokens, static fn (PhpToken $token): bool => ! $token->isIgnorable()));
        if (count($tokens) === 1 && $tokens[0]->id === T_CONSTANT_ENCAPSED_STRING) {
            return 'string';
        }
        if (count($tokens) === 1) {
            $literalType = match (strtolower($tokens[0]->text)) {
                'true', 'false' => 'bool',
                'null' => 'null',
                default => null,
            };
            if ($literalType !== null) {
                return $literalType;
            }
            if ($tokens[0]->id === T_LNUMBER) {
                return 'int';
            }
            if ($tokens[0]->id === T_DNUMBER) {
                return 'float';
            }
        }
        if (count($tokens) === 2 && $tokens[0]->is('[') && $tokens[1]->is(']')) {
            return 'array';
        }
        if (count($tokens) === 2 && $tokens[0]->is('-') && $tokens[1]->id === T_LNUMBER) {
            return 'int';
        }
        if (count($tokens) === 2 && $tokens[0]->is('-') && $tokens[1]->id === T_DNUMBER) {
            return 'float';
        }

        return null;
    }
}
