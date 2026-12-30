<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * One answer for known and unknown addresses, so the endpoint never reveals who has an account.
 */
final class ResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    public function toResponse($request): JsonResponse
    {
        return new JsonResponse(['message' => __('passwords.sent')]);
    }
}
