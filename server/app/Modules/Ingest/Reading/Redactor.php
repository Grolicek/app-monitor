<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

/**
 * Removes secrets and personal data from texts written by monitored applications.
 */
final class Redactor
{
    private const string MARK = '[redacted]';

    private const string SENSITIVE_WORD = 'password|passwd|passphrase|\bpass(?![a-z])|pwd|secret|token|api[_-]?key|access[_-]?key|private[_-]?key|authorization|credentials?|cookie|session[_-]?id|signature';

    private const array PATTERNS = [
        '/-----BEGIN [A-Z ]{0,40}PRIVATE KEY-----.*?(?:-----END [A-Z ]{0,40}PRIVATE KEY-----|\z)/s' => self::MARK,
        '/\b(Bearer|Basic|Digest)\s+[A-Za-z0-9._~+\/=-]{6,}/i' => '$1 '.self::MARK,
        '/\beyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{4,}(?:\.[A-Za-z0-9_-]*)?/' => self::MARK,
        '/\b(?:gh[pousr]_|github_pat_|glpat-|sk_live_|sk_test_|rk_live_|sk-|xox[abeprs]-|AKIA|AIza)[A-Za-z0-9_-]{8,}/' => self::MARK,
        '/([a-z][a-z0-9+.-]{1,20}:\/\/)[^\s\/@:]{0,200}:[^\s\/@]{1,200}@/i' => '$1'.self::MARK.'@',
        '/((?:'.self::SENSITIVE_WORD.')["\']?\s{0,3}(?:=>|[:=])\s{0,3})(?:"[^"]{0,2000}"?|\'[^\']{0,2000}\'?|(?!\[redacted\]|(?:Bearer|Basic|Digest) )[^\s,;&)\]}"\']{1,2000})/i' => '$1'.self::MARK,
        '/(--(?:'.self::SENSITIVE_WORD.')\s+)[^\s-][^\s]{0,500}/i' => '$1'.self::MARK,
        '/(\bSQL: ).*/s' => '$1'.self::MARK,
        '/(\bDuplicate entry )\'[^\']{0,1000}\'/' => '$1'.self::MARK,
        '/(\bKey \([^)]{1,200}\)=\()[^)]{0,1000}\)/' => '$1'.self::MARK.')',
        '/[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9-]{1,63}(?:\.[A-Za-z0-9-]{1,63}){1,5}/' => '[email]',
    ];

    private const string UNREADABLE = '[unreadable]';

    private const string UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private const string LONG_SEGMENT = '/^[A-Za-z0-9_:~%=-]{24,}$/';

    public function text(?string $text, int $maximumLength = 2000): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        $text = Fields::shorten($text, $maximumLength);
        $text = preg_replace_callback('/\bhttps?:\/\/[^\s"\'<>)\]]{1,2000}/i', fn (array $match): string => $this->url($match[0]), $text);
        $text = $text === null ? null : preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);
        $text = $text === null ? null : preg_replace_callback('/(?<![\d.])\d{1,3}(?:\.\d{1,3}){3}(?![\d.])/', $this->publicAddress(...), $text);

        return $text === null ? self::UNREADABLE : mb_scrub($text, 'UTF-8');
    }

    /**
     * Keep the address and the names of the query parameters, and drop their values and everything that looks secret.
     */
    public function url(string $url): string
    {
        $url = explode('#', $url, 2)[0];
        [$address, $query] = [...explode('?', $url, 2), ''];
        $address = preg_replace('/^([a-z][a-z0-9+.-]{0,20}:\/\/)[^\/@]{0,500}@/i', '$1', $address) ?? self::UNREADABLE;
        $segments = array_map($this->segment(...), explode('/', $address));

        return implode('/', $segments).$this->parameterNames($query);
    }

    public function isSensitiveName(string $name): bool
    {
        return preg_match('/'.self::SENSITIVE_WORD.'/i', $name) === 1;
    }

    /**
     * Keep a numeric or generated id and turn anything readable, such as a mail address, into a keyed hash.
     */
    public function opaqueUser(?string $user): ?string
    {
        if ($user === null || preg_match('/^\d{1,20}$/', $user) === 1 || preg_match(self::UUID, $user) === 1) {
            return $user;
        }

        return substr(hash_hmac('sha256', $user, (string) config('app.key')), 0, 16);
    }

    private function segment(string $segment): string
    {
        if (str_contains($segment, '@')) {
            return '[email]';
        }

        $looksSecret = preg_match(self::LONG_SEGMENT, $segment) === 1
            && preg_match('/\d/', $segment) === 1
            && preg_match(self::UUID, $segment) !== 1;

        return $looksSecret ? self::MARK : $segment;
    }

    private function parameterNames(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $names = [];

        foreach (array_slice(explode('&', $query), 0, 20) as $parameter) {
            $names[] = explode('=', $parameter, 2)[0].'=';
        }

        return '?'.implode('&', $names);
    }

    /**
     * @param  array<array-key, string>  $match
     */
    private function publicAddress(array $match): string
    {
        $isPublic = filter_var($match[0], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;

        return $isPublic ? '[address]' : $match[0];
    }
}
