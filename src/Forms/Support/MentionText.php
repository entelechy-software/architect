<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Support;

use InvalidArgumentException;

/**
 * The MentionTextField storage format. Mentions are stored as `{trigger}[{label}]({key})`; in plain text a
 * backslash is stored as `\\` and a literal `{trigger}[` as `\{trigger}[`. Values are plain text, never HTML:
 * escape them when rendering.
 */
final class MentionText
{
    public const KEY_PATTERN = '/^[A-Za-z0-9_.:-]{1,100}$/';

    /**
     * @param  list<string>  $triggers
     * @return array{text: string, mentions: list<array{trigger: string, label: string, key: string, start: int, end: int}>}
     */
    public static function parse(string $value, array $triggers): array
    {
        self::assertTriggers($triggers);
        $characters = mb_str_split($value);
        $count = count($characters);
        $text = '';
        $length = 0;
        $mentions = [];

        for ($index = 0; $index < $count; $index++) {
            $character = $characters[$index];
            $next = $characters[$index + 1] ?? null;

            if ($character === '\\' && $next !== null
                && ($next === '\\' || (in_array($next, $triggers, true) && ($characters[$index + 2] ?? null) === '['))) {
                $text .= $next;
                $length++;
                $index++;

                continue;
            }

            if (in_array($character, $triggers, true) && $next === '['
                && preg_match('/^\[([^\]\n\r]{1,100})\]\(([A-Za-z0-9_.:-]{1,100})\)/u', implode('', array_slice($characters, $index + 1, 210)), $match) === 1) {
                $display = $character.$match[1];
                $displayLength = mb_strlen($display);
                $mentions[] = ['trigger' => $character, 'label' => $match[1], 'key' => $match[2], 'start' => $length, 'end' => $length + $displayLength];
                $text .= $display;
                $length += $displayLength;
                $index += mb_strlen($match[0]);

                continue;
            }

            $text .= $character;
            $length++;
        }

        return ['text' => $text, 'mentions' => $mentions];
    }

    /**
     * @param  list<array{trigger: string, label: string, key: string, start: int, end: int}>  $mentions
     * @param  list<string>  $triggers
     */
    public static function serialize(string $text, array $mentions, array $triggers): string
    {
        self::assertTriggers($triggers);
        usort($mentions, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);
        $result = '';
        $cursor = 0;

        foreach ($mentions as $mention) {
            if (! in_array($mention['trigger'], $triggers, true) || preg_match(self::KEY_PATTERN, $mention['key']) !== 1
                || preg_match('/^[^\]\n\r]{1,100}$/u', $mention['label']) !== 1 || $mention['start'] < $cursor) {
                throw new InvalidArgumentException('Mentions must use configured triggers, valid keys and non-overlapping ranges.');
            }
            $result .= self::escape(mb_substr($text, $cursor, $mention['start'] - $cursor), $triggers);
            $result .= $mention['trigger'].'['.$mention['label'].']('.$mention['key'].')';
            $cursor = $mention['end'];
        }

        return $result.self::escape(mb_substr($text, $cursor), $triggers);
    }

    /** @param array<int, mixed> $triggers Checked at runtime because triggers come from host configuration. */
    public static function assertTriggers(array $triggers): void
    {
        foreach ($triggers as $trigger) {
            if (! is_string($trigger) || preg_match('/^[@#:+!\/$%^&*~]$/', $trigger) !== 1) {
                throw new InvalidArgumentException('A mention trigger must be one of @ # : + ! / $ % ^ & * ~.');
            }
        }
    }

    /** @param list<string> $triggers */
    private static function escape(string $text, array $triggers): string
    {
        $characters = mb_str_split($text);
        $result = '';

        foreach ($characters as $index => $character) {
            if ($character === '\\') {
                $result .= '\\\\';
            } elseif (in_array($character, $triggers, true) && ($characters[$index + 1] ?? null) === '[') {
                $result .= '\\'.$character;
            } else {
                $result .= $character;
            }
        }

        return $result;
    }
}
