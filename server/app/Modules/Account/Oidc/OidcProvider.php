<?php

declare(strict_types=1);

namespace App\Modules\Account\Oidc;

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;
use SensitiveParameter;

final class OidcProvider extends AbstractProvider implements ProviderInterface
{
    private const string NONCE_KEY = 'oidc_nonce';

    private const int TIMEOUT_SECONDS = 10;

    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    public function __construct(
        Request $request,
        string $redirectUrl,
        private readonly OidcSettings $settings,
        private readonly OidcDiscovery $discovery,
        private readonly IdTokenVerifier $verifier,
        private readonly Factory $http,
    ) {
        parent::__construct($request, $settings->clientId, $settings->clientSecret, $redirectUrl);
        $this->scopes = $settings->scopes;
    }

    public function redirect()
    {
        $this->request->session()->put(self::NONCE_KEY, Str::random(40));

        return parent::redirect();
    }

    public function user()
    {
        if ($this->hasInvalidState()) {
            throw new InvalidStateException;
        }

        $nonce = (string) $this->request->session()->pull(self::NONCE_KEY);
        $code = $this->request->input('code');

        if (! is_string($code) || $code === '') {
            throw new OidcException('The identity provider refused the sign in');
        }

        $tokens = $this->getAccessTokenResponse($code);
        $claims = $this->verifier->verify((string) ($tokens['id_token'] ?? ''), $nonce);

        if (! isset($claims['email'])) {
            $claims = [...$this->profileOf($claims['sub'], (string) ($tokens['access_token'] ?? '')), ...$claims];
        }

        return $this->mapUserToObject($claims);
    }

    /** @return array<string, mixed> */
    public function getAccessTokenResponse($code)
    {
        $fields = $this->getTokenFields($code);
        $request = $this->client()->asForm();

        if (! in_array('client_secret_post', $this->discovery->document()['token_endpoint_auth_methods_supported'] ?? [], true)) {
            unset($fields['client_secret']);
            $request = $request->withBasicAuth(rawurlencode($this->settings->clientId), rawurlencode($this->settings->clientSecret));
        }

        return (array) $request->post($this->getTokenUrl(), $fields)->throw()->json();
    }

    protected function getAuthUrl($state)
    {
        $endpoint = $this->discovery->endpoint('authorization_endpoint');
        $separator = str_contains($endpoint, '?') ? '&' : '?';

        return $endpoint.$separator.http_build_query($this->getCodeFields($state), '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed> */
    protected function getCodeFields($state = null)
    {
        return [...parent::getCodeFields($state), 'nonce' => $this->request->session()->get(self::NONCE_KEY)];
    }

    protected function getTokenUrl()
    {
        return $this->discovery->endpoint('token_endpoint');
    }

    /** @return array<string, mixed> */
    protected function getUserByToken($token)
    {
        return (array) $this->client()->withToken($token)->get($this->discovery->endpoint('userinfo_endpoint'))->throw()->json();
    }

    /** @param  array<string, mixed>  $user */
    protected function mapUserToObject(array $user)
    {
        return (new User)->setRaw($user)->map([
            'id' => $user['sub'],
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
        ]);
    }

    /** @return array<string, mixed> */
    private function profileOf(string $subject, #[SensitiveParameter] string $accessToken): array
    {
        $profile = $this->getUserByToken($accessToken);

        if (($profile['sub'] ?? null) !== $subject) {
            throw new OidcException('The profile belongs to a different subject');
        }

        return $profile;
    }

    private function client(): PendingRequest
    {
        return $this->http->timeout(self::TIMEOUT_SECONDS)->acceptJson();
    }
}
