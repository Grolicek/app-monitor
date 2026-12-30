<?php

declare(strict_types=1);

namespace App\Modules\Setup\Hints;

use App\Core\Languages;
use DateTimeZone;

/**
 * What the installer found out about the host. It is text from outside, so a value of a wrong shape counts as missing.
 */
final readonly class HostHints
{
    private const string LABEL = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';

    private const int LONGEST_NAME = 253;

    public function timezone(): ?string
    {
        $zone = $this->text('timezone');

        return in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $zone : null;
    }

    public function locale(): ?string
    {
        $locale = explode('.', $this->text('locale'))[0];

        return preg_match('/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/D', $locale) === 1 ? Languages::closest([$locale]) : null;
    }

    public function domain(): ?string
    {
        return $this->domainName($this->text('domain'));
    }

    /**
     * The whole name of the host, when the installer knows enough of it.
     */
    public function fullHostname(): ?string
    {
        $hostname = strtolower($this->text('hostname'));

        if (str_contains($hostname, '.')) {
            return $this->domainName($hostname);
        }

        $domain = $this->domain();

        return $domain === null ? null : $this->domainName("{$hostname}.{$domain}");
    }

    public function engine(): ?string
    {
        $engine = $this->text('engine');

        return in_array($engine, ['quadlet', 'compose'], true) ? $engine : null;
    }

    /**
     * The owner and the name of the repository, with or without the registry in front.
     */
    public function repository(): ?string
    {
        $repository = (string) preg_replace('~^ghcr\.io/~', '', $this->text('repository'));

        return preg_match('~^[A-Za-z0-9][A-Za-z0-9-]{0,38}/[A-Za-z0-9_][A-Za-z0-9._-]{0,99}$~D', $repository) === 1 ? $repository : null;
    }

    private function domainName(string $name): ?string
    {
        $name = strtolower(rtrim($name, '.'));
        $isDomain = strlen($name) <= self::LONGEST_NAME && preg_match('/^('.self::LABEL.'\.)+'.self::LABEL.'$/D', $name) === 1;

        return $isDomain && filter_var($name, FILTER_VALIDATE_IP) === false ? $name : null;
    }

    private function text(string $name): string
    {
        $value = config("monitor.hints.{$name}");

        return is_string($value) ? trim($value) : '';
    }
}
