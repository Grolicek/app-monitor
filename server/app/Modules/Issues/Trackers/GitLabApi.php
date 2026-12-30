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

        return rtrim((string) $config['baseUrl'], '/')."/api/v4/projects/{$project}/{$path}";
    }
}
