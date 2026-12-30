<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Models\Environment;

final class PlaceResource
{
    /** @return array{projectSlug: string, projectName: string, environmentId: int, environmentName: string, isProduction: bool} */
    public static function of(Environment $environment): array
    {
        return [
            'projectSlug' => $environment->project->slug,
            'projectName' => $environment->project->name,
            'environmentId' => $environment->id,
            'environmentName' => $environment->name,
            'isProduction' => $environment->is_production,
        ];
    }
}
