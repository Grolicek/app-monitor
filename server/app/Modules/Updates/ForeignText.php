<?php

declare(strict_types=1);

namespace App\Modules\Updates;

/**
 * Makes text of the updater harmless. It stays readable, and what is too long is cut.
 */
final class ForeignText
{
    private const int LONGEST_LINE = 2_000;

    private const int LONGEST_NOTES = 20_000;

    public static function message(?string $text): ?string
    {
        $clean = self::plain((string) $text, self::LONGEST_LINE);

        return $clean === '' ? null : $clean;
    }

    /**
     * Keeps a small part of Markdown and drops HTML, pictures and links to anything but web pages.
     */
    public static function notes(?string $text): string
    {
        $steps = [
            '~<(https?://[^<>\s]+)>~i' => '$1',
            '~<[a-z/!?][^<>]*>~i' => '',
            '~<+(?=[a-z/!?])~i' => '',
            '~!+(?=\[)~' => '',
            '~\[([^\[\]]*)\]\((?!https?://)[^()]*\)~i' => '$1',
        ];

        return self::plain((string) preg_replace(array_keys($steps), array_values($steps), (string) $text), self::LONGEST_NOTES);
    }

    private static function plain(string $text, int $longest): string
    {
        $lines = str_replace(["\r\n", "\r"], "\n", $text);
        $visible = (string) preg_replace('/[^\P{C}\n\t]+/u', '', $lines);

        return trim(mb_substr(trim($visible), 0, $longest));
    }
}
