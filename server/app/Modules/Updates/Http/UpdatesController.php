<?php

declare(strict_types=1);

namespace App\Modules\Updates\Http;

use App\Http\Api\Support\Answer;
use App\Modules\Updates\UpdateDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class UpdatesController
{
    public function __construct(private UpdateDesk $desk, private UpdatesResource $resource) {}

    public function show(): JsonResponse
    {
        return Answer::record($this->resource->toArray());
    }

    public function check(): JsonResponse
    {
        $this->desk->askForCheck();

        return $this->show();
    }

    public function install(Request $request): JsonResponse
    {
        $input = $request->validate(['version' => ['required', 'string', 'max:64']], attributes: ['version' => __('fields.version')]);
        $this->desk->install($input['version'], $request->user());

        return $this->show();
    }

    public function cancel(): JsonResponse
    {
        $this->desk->cancel();

        return $this->show();
    }
}
