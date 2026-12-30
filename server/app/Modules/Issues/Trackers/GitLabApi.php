<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

final class GitLabApi
{
    /**
     * @param  array<string, mixed>  $config
     */
    public static function projectUrl(array $config, string $path): string
    {
        $project = rawurlencode((string) $config['project']);

        return self::baseUrl($config)."/projects/{$project}/{$path}";
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public static function baseUrl(array $config): string
    {
        return rtrim((string) $config['baseUrl'], '/').'/api/v4';
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, string>
     */
    public static function headers(array $config): array
    {
        return ['PRIVATE-TOKEN' => (string) $config['token']];
    }
}
