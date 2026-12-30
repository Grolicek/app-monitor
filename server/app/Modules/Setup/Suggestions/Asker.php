<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

use App\Models\User;
use Illuminate\Http\Request;

/** Everything that is known about the person who asks and about the browser. */
final readonly class Asker
{
    private const string DOMAIN = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/D';

    private function __construct(
        public User $user,
        public string $address,
        public ?string $timezone,
        public ?string $locale,
    ) {}

    public static function of(Request $request): self
    {
        /** @var User $user */
        $user = $request->user();
        $timezone = $request->query('timezone');

        return new self($user, self::addressOf($request), is_string($timezone) ? $timezone : null, $user->locale);
    }

    /**
     * The domain of the email address, when it can exist in the public DNS.
     */
    public function mailDomain(): ?string
    {
        $domain = strtolower(substr((string) strrchr($this->user->email, '@'), 1));

        return strlen($domain) <= 253 && preg_match(self::DOMAIN, $domain) === 1 ? $domain : null;
    }

    /**
     * A proxy may hide the protocol, which the browser knows. It is believed only for the host of this request.
     */
    private static function addressOf(Request $request): string
    {
        $origin = $request->query('origin');
        $isSameHost = is_string($origin)
            && preg_match('~^https?://[^/?#@\s]+$~iD', $origin) === 1
            && strcasecmp((string) parse_url($origin, PHP_URL_HOST), $request->getHost()) === 0;

        return $isSameHost ? $origin : $request->getSchemeAndHttpHost();
    }
}
