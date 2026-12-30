<?php

declare(strict_types=1);

namespace App\Modules\Account\Http;

use App\Http\Api\Resources\AccountResource;
use App\Modules\Account\Actions\InstallFirstWorkspace;
use App\Modules\Account\Directory\DirectorySettings;
use App\Modules\Account\Oidc\OidcSettings;
use App\Modules\Account\Support\MailDelivery;
use App\Modules\Account\Support\PasswordPlace;
use App\Modules\Account\Support\PasswordPolicy;
use App\Modules\Setup\Hints\HostHints;
use App\Modules\Setup\SetupProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class SessionController
{
    public function __construct(private InstallFirstWorkspace $installer, private OidcSettings $oidc, private DirectorySettings $directory, private SetupProgress $setup, private HostHints $hints) {}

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
            'oidc' => ['enabled' => $this->oidc->isEnabled(), 'label' => $this->oidc->label, 'passwordUrl' => PasswordPlace::provider()->url],
            'signIn' => [
                'password' => PasswordPolicy::isOpenToEverybody(),
                'directory' => ['enabled' => $this->directory->isEnabled, 'label' => $this->directory->label, 'passwordUrl' => PasswordPlace::directory()->url],
                'usesUsername' => $this->directory->isEnabled,
            ],
            'mailEnabled' => MailDelivery::isConfigured(),
            'setupRequired' => $user === null && $this->installer->isRequired(),
            'isSetupOpen' => $user?->is_administrator === true && $this->setup->isOpen(),
            'repository' => $user === null ? null : $this->hints->repository(),
        ]);
    }
}
