<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Http\Api\Resources\AccountResource;
use App\Modules\Account\Actions\InstallFirstWorkspace;
use App\Modules\Account\Oidc\OidcSettings;
use App\Modules\Account\Support\MailDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SessionController
{
    public function __construct(private InstallFirstWorkspace $installer, private OidcSettings $oidc) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        return new JsonResponse([
            'product' => [
                'name' => config('monitor.product.name'),
                'slug' => config('monitor.product.slug'),
            ],
            'user' => $user === null ? null : AccountResource::user($user),
            'workspaces' => $user === null ? [] : AccountResource::workspaces($user),
            'oidc' => ['enabled' => $this->oidc->isEnabled(), 'label' => $this->oidc->label],
            'mailEnabled' => MailDelivery::isConfigured(),
            'setupRequired' => $user === null && $this->installer->isRequired(),
        ]);
    }
}
