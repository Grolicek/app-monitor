<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use SensitiveParameter;

final readonly class OidcSettings
{
    /** @param  list<string>  $scopes */
    public function __construct(
        public string $issuer,
        public string $clientId,
        #[SensitiveParameter] public string $clientSecret,
        public string $label,
        public array $scopes,
        public bool $isAllowed = true,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.oidc.issuer'),
            config('services.oidc.client_id'),
            config('services.oidc.client_secret'),
            config('services.oidc.label'),
            config('services.oidc.scopes'),
            (bool) config('services.oidc.enabled', true),
        );
    }

    public function isEnabled(): bool
    {
        return $this->isAllowed && $this->issuer !== '' && $this->clientId !== '' && $this->clientSecret !== '';
    }
}
