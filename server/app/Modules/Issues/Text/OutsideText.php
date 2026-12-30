<?php

declare(strict_types=1);

namespace App\Modules\Issues\Text;

use Illuminate\Support\Str;

/**
 * Makes text of a monitored application safe to place in Markdown of a tracker. A code block and a code span take away
 * the meaning of mentions, links, quick actions and HTML on both supported platforms.
 */
final class OutsideText
{
    private const string UNSAFE_CHARACTERS = '/[\x{00}-\x{08}\x{0B}-\x{1F}\x{7F}-\x{9F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u';

    private const string ZERO_WIDTH_SPACE = "\u{200B}";

    public static function clean(string $text, int $maximumLength): string
    {
        $bounded = mb_substr(mb_scrub($text, 'UTF-8'), 0, $maximumLength * 4);
        $lines = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}", "\u{0085}"], "\n", $bounded);
        $printable = (string) preg_replace(self::UNSAFE_CHARACTERS, '', $lines);

        return Str::limit(trim(PersonalData::remove($printable)), $maximumLength, '...');
    }

    public static function line(string $text, int $maximumLength): string
    {
        return Str::limit((string) preg_replace('/\s+/u', ' ', self::clean($text, $maximumLength)), $maximumLength, '...');
    }

    public static function block(string $text, int $maximumLength): string
    {
        $content = self::clean($text, $maximumLength);
        $fence = str_repeat('`', max(3, self::longestRunOfBackticks($content) + 1));

        return "{$fence}text\n{$content}\n{$fence}";
    }

    public static function code(string $text, int $maximumLength = 200): string
    {
        $content = str_replace('`', "'", self::line($text, $maximumLength));

        return $content === '' ? '`unknown`' : "`{$content}`";
    }

    public static function title(string $text, int $maximumLength = 180): string
    {
        $content = str_replace(['`', '<', '>'], ["'", '(', ')'], self::line($text, $maximumLength));

        return (string) preg_replace('/([@#!$%&~\/\[*]|GH-)(?=\S)/u', '$1'.self::ZERO_WIDTH_SPACE, $content);
    }

    private static function longestRunOfBackticks(string $text): int
    {
        preg_match_all('/`+/', $text, $matches);

        return max([0, ...array_map(strlen(...), $matches[0])]);
    }
}
