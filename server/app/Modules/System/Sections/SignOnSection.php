<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\ConvertsSettings;
use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use App\Core\Contracts\TestsSettings;
use App\Core\Data\TestOutcome;
use App\Modules\Account\Oidc\OidcDiscovery;
use App\Modules\Account\Oidc\OidcException;
use App\Modules\Account\Oidc\OidcSettings;
use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\RequestException;

final readonly class SignOnSection implements ConvertsSettings, DescribesFields, SystemSection, TestsSettings
{
    private const string DEFAULT_SCOPES = 'openid email profile';

    public function __construct(private Factory $http) {}

    public static function key(): string
    {
        return 'sso';
    }

    public static function rules(): array
    {
        $whenEnabled = new RequiredWhen(['isEnabled' => true]);

        return [
            'isEnabled' => ['required', 'boolean'],
            'label' => ['nullable', $whenEnabled, 'string', 'max:60'],
            'passwordUrl' => ['nullable', 'string', 'max:500', 'url:http,https'],
            'issuer' => ['nullable', $whenEnabled, 'string', 'max:500', 'url:http,https', 'regex:~^(https://|http://(localhost|127\.0\.0\.1)([:/]|$))[^?#@\s]*$~i'],
            'clientId' => ['nullable', $whenEnabled, 'string', 'max:255'],
            'clientSecret' => ['nullable', $whenEnabled, 'string', 'max:1000'],
            'scopes' => ['nullable', 'string', 'max:500', 'regex:/(^| )openid( |$)/'],
        ];
    }

    public static function fields(): array
    {
        return [
            'isEnabled' => ['default' => false],
            'label' => ['default' => 'OpenID Connect'],
            'scopes' => ['default' => self::DEFAULT_SCOPES],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'isEnabled' => 'services.oidc.enabled',
            'label' => 'services.oidc.label',
            'passwordUrl' => 'services.oidc.password_url',
            'issuer' => 'services.oidc.issuer',
            'clientId' => 'services.oidc.client_id',
            'clientSecret' => 'services.oidc.client_secret',
        ];
    }

    public static function toConfig(array $values): array
    {
        $scopes = trim((string) ($values['scopes'] ?? ''));

        return [
            'services.oidc.label' => (string) ($values['label'] ?? ''),
            'services.oidc.issuer' => rtrim((string) ($values['issuer'] ?? ''), '/'),
            'services.oidc.client_id' => (string) ($values['clientId'] ?? ''),
            'services.oidc.scopes' => preg_split('/\s+/', $scopes === '' ? self::DEFAULT_SCOPES : $scopes),
            'services.oidc.client_secret' => (string) ($values['clientSecret'] ?? ''),
        ];
    }

    public static function fromConfig(Closure $server): array
    {
        return ['scopes' => implode(' ', (array) $server('services.oidc.scopes'))];
    }

    public function test(array $input): TestOutcome
    {
        $settings = OidcSettings::fromConfig();

        if ($settings->issuer === '') {
            return TestOutcome::failed(__('Enter the address of the identity provider first.'));
        }

        $discovery = new OidcDiscovery($settings, $this->http, new Repository(new ArrayStore));

        try {
            $details = [
                ['label' => __('Sign in page'), 'value' => $discovery->endpoint('authorization_endpoint')],
                ['label' => __('Token address'), 'value' => $discovery->endpoint('token_endpoint')],
            ];
            $keys = $discovery->keys()['keys'] ?? [];
        } catch (ConnectionException) {
            return TestOutcome::failed(__('The identity provider did not answer. Check the address and the network.'));
        } catch (RequestException $exception) {
            return TestOutcome::failed(__('The identity provider answered with status :status. Check the address.', ['status' => $exception->response->status()]));
        } catch (OidcException) {
            return TestOutcome::failed(__('This address does not describe an identity provider of this name. Check the address.'));
        }

        if (! is_array($keys) || $keys === []) {
            return TestOutcome::failed(__('The identity provider publishes no keys for its signatures.'), $details);
        }

        return TestOutcome::passed(__('The identity provider answers. The client ID and the secret are proven only by a sign in.'), $details);
    }
}
