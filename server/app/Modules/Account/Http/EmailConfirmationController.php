<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Modules\Account\Actions\EmailConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class EmailConfirmationController
{
    public function __construct(private EmailConfirmation $confirmation) {}

    public function confirm(Request $request): JsonResponse
    {
        $this->confirmation->confirm($request->user(), (string) $request->query('address'));

        return new JsonResponse(null, 204);
    }

    public function sendAgain(Request $request): JsonResponse
    {
        $this->confirmation->sendAgain($request->user());

        return new JsonResponse(null, 204);
    }

    public function cancel(Request $request): JsonResponse
    {
        $this->confirmation->cancelChange($request->user());

        return new JsonResponse(null, 204);
    }
}
