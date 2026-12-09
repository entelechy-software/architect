<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use PhpToken;
use ReflectionMethod;
use RuntimeException;

final class SourceMethodDefaults
{
    /** @var array<string, list<string>> */
    private array $files = [];

    /** @return array<string, string> */
    public function read(ReflectionMethod $method): array
    {
        if ($method->isInternal()) {
            $defaults = [];
            foreach ($method->getParameters() as $parameter) {
                if ($parameter->isDefaultValueAvailable()) {
                    $defaults[$parameter->getName()] = '[internal default unavailable]';
                }
            }

            return $defaults;
        }
        $file = $method->getFileName();
        $start = $method->getStartLine();
        $end = $method->getEndLine();
        if ($file === false || $start === false || $end === false || ! is_readable($file)) {
            throw new RuntimeException("Cannot read source defaults for {$method->getDeclaringClass()->getName()}::{$method->getName()}.");
        }
        if (! isset($this->files[$file])) {
            $lines = file($file);
            if ($lines === false) {
                throw new RuntimeException("Cannot read source defaults for {$method->getDeclaringClass()->getName()}::{$method->getName()}.");
            }
            $this->files[$file] = $lines;
        }
        $source = implode('', array_slice($this->files[$file], $start - 1, $end - $start + 1));
        $tokens = array_values(PhpToken::tokenize('<?php '.$source));
        $methodName = $method->getName();
        foreach ($method->getDeclaringClass()->getTraitAliases() as $alias => $original) {
            if (strcasecmp($alias, $methodName) === 0) {
                $separator = strrpos($original, '::');
                if ($separator === false) {
                    throw new RuntimeException("Cannot resolve trait alias {$methodName}.");
                }
                $methodName = substr($original, $separator + 2);
                break;
            }
        }
        $open = null;
        foreach ($tokens as $index => $token) {
            if ($token->id !== T_FUNCTION) {
                continue;
            }
            $index++;
            while (isset($tokens[$index]) && ($tokens[$index]->isIgnorable() || $tokens[$index]->text === '&')) {
                $index++;
            }
            if (! isset($tokens[$index]) || strcasecmp($tokens[$index]->text, $methodName) !== 0) {
                continue;
            }
            while (isset($tokens[++$index]) && ! $tokens[$index]->is('(')) {
                // Skip whitespace between the method name and its parameters.
            }
            $open = isset($tokens[$index]) ? $index : null;
            break;
        }
        if ($open === null) {
            throw new RuntimeException("Cannot locate source signature for {$method->getDeclaringClass()->getName()}::{$method->getName()}.");
        }

        $defaults = [];
        $name = null;
        $expression = '';
        $collecting = false;
        $parentheses = 1;
        $brackets = 0;
        $braces = 0;
        for ($i = $open + 1, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];
            $topLevel = $parentheses === 1 && $brackets === 0 && $braces === 0;
            if ($topLevel && $token->is([',', ')'])) {
                if ($name !== null && $collecting) {
                    $defaults[$name] = trim($expression);
                }
                $name = null;
                $expression = '';
                $collecting = false;
                if ($token->is(')')) {
                    return $defaults;
                }

                continue;
            }
            if ($topLevel && ! $collecting) {
                if ($token->id === T_VARIABLE) {
                    $name = substr($token->text, 1);
                } elseif ($token->is('=') && $name !== null) {
                    $collecting = true;

                    continue;
                }
            }
            if ($collecting) {
                $expression .= $token->text;
            }
            if ($token->is('(')) {
                $parentheses++;
            } elseif ($token->is(')')) {
                $parentheses--;
            } elseif ($token->is(['[', T_ATTRIBUTE])) {
                $brackets++;
            } elseif ($token->is(']')) {
                $brackets--;
            } elseif ($token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $braces++;
            } elseif ($token->is('}')) {
                $braces--;
            }
        }

        throw new RuntimeException("Cannot parse source signature for {$method->getDeclaringClass()->getName()}::{$method->getName()}.");
    }
}
