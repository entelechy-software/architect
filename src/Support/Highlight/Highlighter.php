<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Highlight;

/**
 * A small, dependency-free syntax highlighter that turns source code into lines of classed text segments.
 *
 * It is a lexical highlighter, not a parser: ordered regular-expression rules mark comments, strings, keywords, numbers,
 * functions, variables, types and so on, which is right for documentation and chat snippets and is not a substitute for an
 * editor's grammar. Output is text with classes (`arch-token--keyword` …) and never markup, so it is safe for untrusted code.
 * Code longer than {@see self::MAX_LENGTH} characters, an unknown language or a failed match is returned unhighlighted (null).
 *
 * A segment is `['text' => string, 'class' => ?string, 'style' => null]`, the same shape as {@see Ansi} produces.
 */
final class Highlighter
{
    public const MAX_LENGTH = 100000;

    private const ALIASES = [
        'php' => 'php',
        'js' => 'js', 'javascript' => 'js', 'jsx' => 'js', 'mjs' => 'js', 'ts' => 'js', 'typescript' => 'js', 'tsx' => 'js',
        'json' => 'json', 'jsonc' => 'json',
        'sh' => 'bash', 'bash' => 'bash', 'shell' => 'bash', 'zsh' => 'bash', 'console' => 'bash',
        'sql' => 'sql', 'mysql' => 'sql', 'pgsql' => 'sql', 'postgresql' => 'sql',
        'css' => 'css',
        'html' => 'html', 'xml' => 'html', 'svg' => 'html',
        'yaml' => 'yaml', 'yml' => 'yaml',
        'python' => 'python', 'py' => 'python',
    ];

    private const NUMBER = '\b(?:0[xX][0-9a-fA-F_]+|0[bB][01_]+|\d[\d_]*(?:\.\d+)?(?:[eE][+-]?\d+)?)\b';

    /** @var array<string, string> */
    private static array $compiled = [];

    /** @return list<string> The language names and aliases that are highlighted. */
    public static function languages(): array
    {
        return array_keys(self::ALIASES);
    }

    public static function supports(string $language): bool
    {
        return isset(self::ALIASES[strtolower($language)]);
    }

    /**
     * @return list<list<array{text: string, class: ?string, style: null}>>|null
     */
    public static function tokenize(string $code, string $language): ?array
    {
        $grammar = self::ALIASES[strtolower($language)] ?? null;
        $code = mb_scrub((string) preg_replace('/\R/u', "\n", rtrim($code, "\r\n")), 'UTF-8');
        if ($grammar === null || mb_strlen($code) > self::MAX_LENGTH) {
            return null;
        }

        $tokens = self::scan($code, $grammar);

        return $tokens === null ? null : self::lines($tokens);
    }

    /**
     * @return list<array{string, ?string}>|null [text, type] pairs covering the whole code, or null when matching failed
     */
    private static function scan(string $code, string $grammar): ?array
    {
        $rules = self::rules($grammar);
        $pattern = self::$compiled[$grammar] ??= '~'.implode('|', array_map(static fn (array $rule, int $i): string => "(?<r{$i}>{$rule[1]})", $rules, array_keys($rules))).'~su';
        if (@preg_match_all($pattern, $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL) === false) {
            return null;
        }

        $tokens = [];
        $position = 0;
        foreach ($found as $match) {
            foreach ($rules as $i => $rule) {
                if (($match["r{$i}"][0] ?? null) === null) {
                    continue;
                }
                [$text, $offset] = $match["r{$i}"];
                if ($text === '') {
                    break;
                }
                if ($offset > $position) {
                    $tokens[] = [substr($code, $position, $offset - $position), null];
                }
                if (str_starts_with($rule[0], 'expand:')) {
                    $inner = self::scan($text, substr($rule[0], 7));
                    $tokens = array_merge($tokens, $inner ?? [[$text, null]]);
                } else {
                    $tokens[] = [$text, $rule[0]];
                }
                $position = $offset + strlen($text);
                break;
            }
        }
        if ($position < strlen($code)) {
            $tokens[] = [substr($code, $position), null];
        }

        return $tokens;
    }

    /**
     * Splits tokens at line breaks, merging neighbours of the same type.
     *
     * @param  list<array{string, ?string}>  $tokens
     * @return list<list<array{text: string, class: ?string, style: null}>>
     */
    private static function lines(array $tokens): array
    {
        $lines = [];
        /** @var list<array{text: string, class: ?string, style: null}> $line */
        $line = [];
        foreach ($tokens as [$text, $type]) {
            foreach (explode("\n", $text) as $index => $part) {
                if ($index > 0) {
                    $lines[] = $line;
                    $line = [];
                }
                if ($part === '') {
                    continue;
                }
                $class = $type === null ? null : "arch-token--{$type}";
                $last = count($line) - 1;
                if ($last >= 0 && $line[$last]['class'] === $class) {
                    $line[$last]['text'] .= $part;
                } else {
                    $line[] = ['text' => $part, 'class' => $class, 'style' => null];
                }
            }
        }
        $lines[] = $line;

        return $lines;
    }

    /**
     * Ordered [type, pattern] rules. The pattern is a fragment of a PCRE pattern compiled with the `s` and `u` flags; the earliest
     * match in the text wins and, at the same position, the earlier rule.
     *
     * @return list<array{string, string}>
     */
    private static function rules(string $grammar): array
    {
        $dq = '"(?:[^"\\\\]|\\\\.)*+(?:"|\z)';
        $sq = "'(?:[^'\\\\]|\\\\.)*+(?:'|\\z)";
        $block = '/\*.*?(?:\*/|\z)';
        $line = '[^\n]*';
        // A word after `.`, `->` or `$` is a member or variable name, not a keyword.
        $keywords = static fn (string $words, string $flags = ''): string => "(?<![.>$])\\b(?{$flags}:{$words})\\b";

        return match ($grammar) {
            'php' => [
                ['comment', "//{$line}|#(?!\\[){$line}|{$block}"],
                ['string', "{$dq}|{$sq}"],
                ['tag', '<\?php|<\?=|\?>'],
                ['variable', '\$[\p{L}_][\p{L}\p{N}_]*'],
                ['keyword', $keywords('abstract|and|array|as|break|callable|case|catch|class|clone|const|continue|declare|default|do|echo|else|elseif|empty|enddeclare|endfor|endforeach|endif|endswitch|endwhile|enum|extends|final|finally|fn|for|foreach|function|global|goto|if|implements|include|include_once|instanceof|insteadof|interface|isset|list|match|namespace|new|or|print|private|protected|public|readonly|require|require_once|return|static|switch|throw|trait|try|unset|use|var|while|xor|yield', 'i')],
                ['literal', $keywords('true|false|null|self|parent', 'i')],
                ['number', self::NUMBER],
                ['function', '\b[A-Za-z_]\w*(?=\s*\()'],
                ['type', '\b[A-Z][A-Za-z0-9_]*\b'],
            ],
            'js' => [
                ['comment', "//{$line}|{$block}"],
                ['string', "{$dq}|{$sq}|`(?:[^`\\\\]|\\\\.)*+(?:`|\\z)"],
                ['keyword', $keywords('abstract|as|async|await|break|case|catch|class|const|continue|debugger|declare|default|delete|do|else|enum|export|extends|finally|for|function|if|implements|import|in|instanceof|interface|keyof|let|namespace|new|private|protected|public|readonly|return|static|super|switch|throw|try|typeof|var|void|while|with|yield')],
                ['literal', $keywords('true|false|null|undefined|NaN|Infinity|this')],
                ['number', self::NUMBER],
                ['function', '\b[A-Za-z_$][\w$]*(?=\s*\()'],
                ['type', '\b[A-Z][\w$]*\b'],
            ],
            'json' => [
                ['property', '"(?:[^"\\\\]|\\\\.)*+"(?=\s*:)'],
                ['string', $dq],
                ['literal', $keywords('true|false|null')],
                ['number', '-?\b\d+(?:\.\d+)?(?:[eE][+-]?\d+)?\b'],
            ],
            'bash' => [
                ['comment', "(?<![^\\s;|&(])#{$line}"],
                ['string', "{$dq}|'[^']*+(?:'|\\z)"],
                ['variable', '\$(?:\{[^}\n]*\}|[A-Za-z_]\w*|[0-9@#?*$!-])'],
                ['keyword', $keywords('if|then|else|elif|fi|for|while|until|do|done|case|esac|in|function|select|return|exit|local|export|readonly|declare|unset|source|alias|set|shift|break|continue|trap|eval|exec')],
                ['attr', '(?<=\s)--?[A-Za-z][\w-]*'],
            ],
            'sql' => [
                ['comment', "--{$line}|{$block}"],
                ['string', "'(?:[^']|'')*+(?:'|\\z)"],
                ['property', '`[^`\n]*+`?|"[^"\n]*+"?'],
                ['keyword', $keywords('add|all|alter|and|as|asc|between|by|case|check|column|constraint|create|cross|database|default|delete|desc|distinct|drop|else|end|exists|foreign|from|full|group|having|if|in|index|inner|insert|into|is|join|key|left|like|limit|not|null|offset|on|or|order|outer|primary|references|right|select|set|table|then|truncate|union|unique|update|values|view|when|where|with', 'i')],
                ['literal', $keywords('true|false', 'i')],
                ['number', self::NUMBER],
                ['function', '\b[A-Za-z_]\w*(?=\s*\()'],
            ],
            'css' => [
                ['comment', $block],
                ['string', "{$dq}|{$sq}"],
                ['keyword', '@[\w-]+|!important'],
                ['number', '#[0-9a-fA-F]{3,8}\b|-?\d*\.?\d+(?:%|[a-zA-Z]+)?'],
                ['property', '-?[A-Za-z][\w-]*(?=\s*:\s*[^;{}]*[;}])'],
                ['function', '[A-Za-z-]+(?=\()'],
                ['type', '[.#][A-Za-z_][\w-]*'],
            ],
            'html' => [
                ['comment', '<!--.*?(?:-->|\z)'],
                ['keyword', '<![A-Za-z][^>]*>?'],
                ['expand:html-tag', '</?[A-Za-z][\w:.-]*(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>?'],
            ],
            'html-tag' => [
                ['string', '"[^"]*"|\'[^\']*\''],
                ['tag', '</?[\w:.-]+|/?>'],
                ['attr', '[^\s=/>"\']+(?==)'],
            ],
            'yaml' => [
                ['comment', "(?<![^\\s])#{$line}"],
                ['string', "{$dq}|'(?:[^']|'')*+(?:'|\\z)"],
                ['property', '(?<![^\s-])[^\s#:\'"\-][^:#\n]*(?=:(?:\s|\z))'],
                ['type', '[&*][\w-]+'],
                ['literal', $keywords('true|false|null|yes|no|on|off', 'i')],
                ['number', '-?\b\d+(?:\.\d+)?\b'],
            ],
            'python' => [
                ['comment', "#{$line}"],
                ['string', '[rRbBfFuU]{0,2}(?:"""(?:[^\\\\]|\\\\.)*?(?:"""|\z)|\'\'\'(?:[^\\\\]|\\\\.)*?(?:\'\'\'|\z)|"(?:[^"\\\\\n]|\\\\.)*+"?|\'(?:[^\'\\\\\n]|\\\\.)*+\'?)'],
                ['keyword', $keywords('and|as|assert|async|await|break|class|continue|def|del|elif|else|except|finally|for|from|global|if|import|in|is|lambda|nonlocal|not|or|pass|raise|return|try|while|with|yield')],
                ['literal', $keywords('True|False|None|self|cls')],
                ['attr', '@[\w.]+'],
                ['number', self::NUMBER],
                ['function', '\b[A-Za-z_]\w*(?=\s*\()'],
                ['type', '\b[A-Z]\w*\b'],
            ],
            default => throw new \LogicException("There is no highlighting grammar named '{$grammar}'."),
        };
    }
}
