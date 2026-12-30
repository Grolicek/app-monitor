<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

final class GitHubApi
{
    public const string DEFAULT_BASE_URL = 'https://api.github.com';

    /**
     * @param  array<string, mixed>  $config
     */
    public static function repositoryUrl(array $config, string $path): string
    {
        $repository = implode('/', array_map(rawurlencode(...), explode('/', (string) $config['repository'])));

        return self::baseUrl($config)."/repos/{$repository}/{$path}";
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function webUrl(array $config, string $path): string
    {
        $baseUrl = self::baseUrl($config);
        $site = $baseUrl === self::DEFAULT_BASE_URL ? 'https://github.com' : (string) preg_replace('#/api/v3$#', '', $baseUrl);

        return "{$site}/{$config['repository']}/{$path}";
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public static function headers(array $config): array
    {
        return [
            'Authorization' => 'Bearer '.$config['token'],
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function baseUrl(array $config): string
    {
        return rtrim((string) ($config['baseUrl'] ?? self::DEFAULT_BASE_URL), '/');
    }
}
