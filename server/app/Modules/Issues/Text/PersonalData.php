<?php

declare(strict_types=1);

namespace App\Modules\Issues\Text;

final class PersonalData
{
    private const array REPLACEMENTS = [
        '/\bSQL:.*/su' => 'SQL: [removed]',
        '/(Key \([^)]*\)=)\(.*?\)/su' => '$1([removed])',
        '/(Failing row contains) \(.*?\)/su' => '$1 ([removed])',
        '/(Duplicate entry) \'.*?\' (for key)/su' => '$1 [removed] $2',
        '#\b([a-z][a-z0-9+.-]*://)[^/\s@]+@#iu' => '$1',
        '#\b([a-z][a-z0-9+.-]*://[^\s?\#"\'<>]+)[?\#][^\s"\'<>]*#iu' => '$1',
        '/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/iu' => '$1 [secret]',
        '/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]*/u' => '[secret]',
        '/\b([\w-]*(?:password|passwd|pwd|secret|token|api[_-]?key|authorization|cookie|session)[\w-]*["\']?\s*(?:=>|=|:)\s*)(?!:)("[^"]*"|\'[^\']*\'|[^\s,;&)}\]]+)/iu' => '$1[secret]',
        '/[\p{L}\p{N}._%+\'-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+/u' => '[email]',
        '#((?:/home/|/Users/|\\\\Users\\\\))[^/\\\\\s:]+#u' => '$1[user]',
        '/(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?![\d.])/u' => '[address]',
        '/(?<![\w:])(?=[0-9a-f:]*\d)(?:(?:[0-9a-f]{1,4}:){7}[0-9a-f]{1,4}|(?=[0-9a-f:]*::)[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7})(?![\w:])/iu' => '[address]',
        '/(?<![\w+])\+\d[\d ()\/-]{7,}\d/u' => '[number]',
        '/(?<![\w-])\d(?:[ -]?\d){12,}(?![\w-])/u' => '[number]',
    ];

    public static function remove(string $text): string
    {
        $cleaned = preg_replace(array_keys(self::REPLACEMENTS), array_values(self::REPLACEMENTS), $text);

        return $cleaned ?? '[removed]';
    }
}
