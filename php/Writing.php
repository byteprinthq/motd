<?php

declare(strict_types=1);

namespace ServerList;

/**
 * Texts as people write them: colours as "§a", "§l" or "§#ff8800", values as {name}, and parts in [[ ]] that are left out when
 * a value in them is not known. src/writing.ts does the same for the preview; tests/writing.json keeps the two together.
 */
final class Writing
{
    public const array VALUES = ['name', 'next_start', 'reason', 'player'];

    private const array COLOURS = [
        '0' => 'black', '1' => 'dark_blue', '2' => 'dark_green', '3' => 'dark_aqua', '4' => 'dark_red', '5' => 'dark_purple', '6' => 'gold', '7' => 'gray',
        '8' => 'dark_gray', '9' => 'blue', 'a' => 'green', 'b' => 'aqua', 'c' => 'red', 'd' => 'light_purple', 'e' => 'yellow', 'f' => 'white',
    ];

    private const array STYLES = ['k' => 'obfuscated', 'l' => 'bold', 'm' => 'strikethrough', 'n' => 'underlined', 'o' => 'italic'];

    /** The program on the node takes 8192 bytes. */
    private const int BYTES = 8000;

    /** @param array<string, string> $values */
    public static function fill(string $text, array $values): string
    {
        $text = (string) preg_replace_callback('/\[\[(.*?)\]\]/su', static function (array $part) use ($values): string {
            preg_match_all('/\{(\w+)\}/', $part[1], $names);
            foreach (array_intersect($names[1], self::VALUES) as $name) {
                if (($values[$name] ?? '') === '') {
                    return '';
                }
            }

            return $part[1];
        }, $text);

        return (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $found): string => in_array($found[1], self::VALUES, true) ? self::plain($values[$found[1]] ?? '') : $found[0], $text);
    }

    /** Without colours. Values never bring colours of their own along. */
    public static function plain(string $text): string
    {
        return str_replace('§', '', (string) preg_replace('/§(#[0-9a-f]{6}|[0-9a-fk-or])/iu', '', $text));
    }

    /** Names and the like: without signs nobody sees, and without those that turn the direction of what follows. */
    public static function clean(string $text): string
    {
        // Two of them join letters in Persian and pictures of people; they stay.
        return trim((string) preg_replace(['/[\p{Zl}\p{Zp}\p{Cc}]+/u', '/(?![\x{200C}\x{200D}])\p{Cf}/u'], [' ', ''], mb_scrub($text)));
    }

    /** What is left of too many lines goes. */
    public static function lines(string $text, int $most): string
    {
        return implode("\n", array_slice(explode("\n", str_replace("\r", '', $text)), 0, $most));
    }

    /** @return list<array<string, string|bool>> pieces with one look each */
    public static function pieces(string $text): array
    {
        $pieces = [];
        $look = [];
        foreach (preg_split('/(§(?:#[0-9a-f]{6}|[0-9a-fk-or]))/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            if (preg_match('/^§(#[0-9a-f]{6}|[0-9a-fk-or])$/iu', $part, $code) !== 1) {
                $pieces[] = ['text' => $part] + $look;

                continue;
            }
            $code = strtolower($code[1]);
            // A colour ends bold and the like, as in the game.
            $look = match (true) {
                $code === 'r' => [],
                isset(self::STYLES[$code]) => [self::STYLES[$code] => true] + $look,
                default => ['color' => self::COLOURS[$code] ?? $code],
            };
        }

        return $pieces;
    }

    /** @return array<string, mixed> as the game takes it */
    public static function component(string $text): array
    {
        $made = ['text' => '', 'extra' => self::pieces($text)];

        return self::fits($made) ? $made : ['text' => mb_strcut(self::plain($text), 0, 2000)];
    }

    /** @param array<string, mixed> $component */
    public static function fits(array $component): bool
    {
        return strlen((string) json_encode($component)) <= self::BYTES;
    }
}
