<?php

declare(strict_types=1);

namespace App\Modules\Setup\Reach;

use Illuminate\Http\JsonResponse;

final class AddressProofController
{
    public function __invoke(string $nonce): JsonResponse
    {
        return new JsonResponse(['proof' => AddressProof::of($nonce)]);
    }
}
