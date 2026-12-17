<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Highlight;

/**
 * Turns terminal output containing ANSI escape sequences into lines of styled text segments.
 *
 * Only what a log needs is interpreted. Colours and text styles (SGR: 16 colours, the 256-colour palette, 24-bit colour, bold, dim,
 * italic, underline, strike-through) become classes (`arch-ansi-fg-N`, `arch-ansi-bg-N`, `arch-ansi-bold` …) or, for the colours
 * outside the 16 themed ones, a validated `#rrggbb` inline style. A carriage return or backspace moves the cursor so later text
 * overwrites earlier text on the line (progress bars), and "erase in line" is honoured. Every other escape sequence (cursor
 * movement, window titles, hyperlinks, modes) is removed, and so are other control characters: nothing here can produce markup.
 *
 * A segment is `['text' => string, 'class' => ?string, 'style' => ?string]`; a line is a list of segments. The JavaScript twin in
 * `resources/js/components/architectAnsi.js` follows the same rules for streamed output, and both are checked against the shared
 * cases in `tests/fixtures/ansi-cases.json`.
 */
final class Ansi
{
    private const LEVELS = [0, 95, 135, 175, 215, 255];

    /**
     * @return list<list<array{text: string, class: ?string, style: ?string}>>
     */
    public static function parse(string $text): array
    {
        $chars = preg_split('//u', mb_scrub($text, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);
        /** @var list<array{c: array<int, string>, s: array<int, string>}> $lines finished lines */
        $lines = [];
        // The line being written: its characters and, at the same index, each one's style key.
        /** @var array<int, string> $lineChars */
        $lineChars = [];
        /** @var array<int, string> $lineStyles */
        $lineStyles = [];
        $cursor = 0;
        $style = self::reset();
        $key = self::key($style);

        for ($i = 0; $i < $count; $i++) {
            $char = $chars[$i];

            if ($char === "\x1b") {
                $next = $chars[$i + 1] ?? null;
                if ($next === '[') {
                    $params = '';
                    $j = $i + 2;
                    while ($j < $count && preg_match('/^[\x30-\x3f\x20-\x2f]$/', $chars[$j]) === 1) {
                        $params .= $chars[$j++];
                    }
                    $final = $chars[$j] ?? null;
                    if ($final === 'm') {
                        $style = self::sgr($style, $params);
                        $key = self::key($style);
                    } elseif ($final === 'K') {
                        $mode = $params === '' ? 0 : (int) $params;
                        if ($mode === 0) {
                            $lineChars = array_slice($lineChars, 0, $cursor, true);
                            $lineStyles = array_slice($lineStyles, 0, $cursor, true);
                        } elseif ($mode === 2) {
                            $lineChars = [];
                            $lineStyles = [];
                        } elseif ($mode === 1) {
                            for ($k = 0, $stop = min($cursor, count($lineChars)); $k < $stop; $k++) {
                                $lineChars[$k] = ' ';
                            }
                        }
                    }
                    $i = $j;
                } elseif ($next === ']') {
                    $j = $i + 2;
                    while ($j < $count && $chars[$j] !== "\x07" && ! ($chars[$j] === "\x1b" && ($chars[$j + 1] ?? null) === '\\')) {
                        $j++;
                    }
                    $i = $j < $count && $chars[$j] === "\x1b" ? $j + 1 : $j;
                } elseif ($next !== null && in_array($next, ['(', ')', '*', '+'], true)) {
                    $i += 2;
                } else {
                    $i++;
                }

                continue;
            }

            if ($char === "\n") {
                $lines[] = ['c' => $lineChars, 's' => $lineStyles];
                $lineChars = [];
                $lineStyles = [];
                $cursor = 0;
            } elseif ($char === "\r") {
                $cursor = 0;
            } elseif ($char === "\x08") {
                $cursor = max(0, $cursor - 1);
            } elseif ($char === "\t" || preg_match('/^[\x00-\x1f\x7f\x{80}-\x{9f}]$/u', $char) !== 1) {
                while (count($lineChars) < $cursor) {
                    $lineChars[] = ' ';
                    $lineStyles[] = $key;
                }
                $lineChars[$cursor] = $char;
                $lineStyles[$cursor] = $key;
                $cursor++;
            }
        }

        $lines[] = ['c' => $lineChars, 's' => $lineStyles];

        while (count($lines) > 1 && $lines[count($lines) - 1]['c'] === []) {
            array_pop($lines);
        }

        return array_map(static fn (array $line): array => self::segments($line['c'], $line['s']), $lines);
    }

    /**
     * Applies one SGR parameter string to a style.
     *
     * @param  array{fg: ?string, bg: ?string, bold: bool, dim: bool, italic: bool, underline: bool, strike: bool}  $style
     * @return array{fg: ?string, bg: ?string, bold: bool, dim: bool, italic: bool, underline: bool, strike: bool}
     */
    private static function sgr(array $style, string $params): array
    {
        $codes = $params === '' ? [0] : array_map(static fn (string $p): int => $p === '' ? 0 : (int) $p, preg_split('/[;:]/', $params) ?: []);

        for ($i = 0, $n = count($codes); $i < $n; $i++) {
            $code = $codes[$i];
            if ($code === 0) {
                $style = self::reset();
            } elseif ($code === 1) {
                $style['bold'] = true;
            } elseif ($code === 2) {
                $style['dim'] = true;
            } elseif ($code === 3) {
                $style['italic'] = true;
            } elseif ($code === 4) {
                $style['underline'] = true;
            } elseif ($code === 9) {
                $style['strike'] = true;
            } elseif ($code === 22) {
                $style['bold'] = $style['dim'] = false;
            } elseif ($code === 23) {
                $style['italic'] = false;
            } elseif ($code === 24) {
                $style['underline'] = false;
            } elseif ($code === 29) {
                $style['strike'] = false;
            } elseif ($code >= 30 && $code <= 37) {
                $style['fg'] = (string) ($code - 30);
            } elseif ($code >= 90 && $code <= 97) {
                $style['fg'] = (string) ($code - 90 + 8);
            } elseif ($code === 39) {
                $style['fg'] = null;
            } elseif ($code >= 40 && $code <= 47) {
                $style['bg'] = (string) ($code - 40);
            } elseif ($code >= 100 && $code <= 107) {
                $style['bg'] = (string) ($code - 100 + 8);
            } elseif ($code === 49) {
                $style['bg'] = null;
            } elseif ($code === 38 || $code === 48) {
                $target = $code === 38 ? 'fg' : 'bg';
                $mode = $codes[$i + 1] ?? null;
                if ($mode === 5 && isset($codes[$i + 2])) {
                    $color = self::palette($codes[$i + 2]);
                    $i += 2;
                } elseif ($mode === 2 && isset($codes[$i + 4])) {
                    $channels = [$codes[$i + 2], $codes[$i + 3], $codes[$i + 4]];
                    $inRange = array_filter($channels, static fn (int $channel): bool => $channel >= 0 && $channel <= 255) === $channels;
                    $color = $inRange ? sprintf('#%02x%02x%02x', ...$channels) : null;
                    $i += 4;
                } else {
                    break;
                }
                if ($color !== null) {
                    $style[$target] = $color;
                }
            }
        }

        return $style;
    }

    /** A palette index as a themed colour number (0-15), a hex colour, or null when out of range. */
    private static function palette(int $n): ?string
    {
        if ($n < 0 || $n > 255) {
            return null;
        }
        if ($n < 16) {
            return (string) $n;
        }
        if ($n < 232) {
            $n -= 16;

            return sprintf('#%02x%02x%02x', self::LEVELS[intdiv($n, 36)], self::LEVELS[intdiv($n % 36, 6)], self::LEVELS[$n % 6]);
        }
        $level = 8 + 10 * ($n - 232);

        return sprintf('#%02x%02x%02x', $level, $level, $level);
    }

    /** @return array{fg: ?string, bg: ?string, bold: bool, dim: bool, italic: bool, underline: bool, strike: bool} */
    private static function reset(): array
    {
        return ['fg' => null, 'bg' => null, 'bold' => false, 'dim' => false, 'italic' => false, 'underline' => false, 'strike' => false];
    }

    /**
     * The style as "classes\x1finline style", the form stored per character and compared when merging runs.
     *
     * @param  array{fg: ?string, bg: ?string, bold: bool, dim: bool, italic: bool, underline: bool, strike: bool}  $style
     */
    private static function key(array $style): string
    {
        $classes = [];
        $inline = [];
        foreach (['fg' => 'color', 'bg' => 'background-color'] as $name => $property) {
            $value = $style[$name];
            if ($value === null) {
                continue;
            }
            if ($value[0] === '#') {
                $inline[] = "{$property}:{$value}";
            } else {
                $classes[] = "arch-ansi-{$name}-{$value}";
            }
        }
        foreach (['bold', 'dim', 'italic', 'underline', 'strike'] as $flag) {
            if ($style[$flag]) {
                $classes[] = "arch-ansi-{$flag}";
            }
        }

        return implode(' ', $classes)."\x1f".implode(';', $inline);
    }

    /**
     * @param  array<int, string>  $chars
     * @param  array<int, string>  $styles
     * @return list<array{text: string, class: ?string, style: ?string}>
     */
    private static function segments(array $chars, array $styles): array
    {
        $segments = [];
        $text = '';
        $last = null;
        foreach ($chars as $index => $char) {
            $key = $styles[$index];
            if ($last !== null && $key !== $last) {
                $segments[] = self::segment($text, $last);
                $text = '';
            }
            $text .= $char;
            $last = $key;
        }
        if ($last !== null) {
            $segments[] = self::segment($text, $last);
        }

        return $segments;
    }

    /** @return array{text: string, class: ?string, style: ?string} */
    private static function segment(string $text, string $key): array
    {
        [$class, $inline] = explode("\x1f", $key, 2) + [1 => ''];

        return ['text' => $text, 'class' => $class === '' ? null : $class, 'style' => $inline === '' ? null : $inline];
    }
}
