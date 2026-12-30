<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Http\Controllers;

use App\Modules\Ingest\Http\Middleware\AuthenticateMachine;
use App\Modules\Ingest\Http\Middleware\DecodeBody;
use App\Modules\Ingest\Reading\Fields;
use App\Modules\Ingest\Recording\Deployment;
use App\Modules\Ingest\Recording\ReleaseRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class DeploymentController
{
    public function __construct(private ReleaseRecorder $releases) {}

    public function __invoke(Request $request): JsonResponse
    {
        $deployment = Deployment::from(new Fields(DecodeBody::body($request)));
        $release = $this->releases->announce(AuthenticateMachine::environment($request), $deployment);

        return new JsonResponse(['data' => ['id' => $release->id, 'version' => $release->version]], 202);
    }
}
