<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

final readonly class SignOnSuggestions implements SuggestsValues
{
    private const string SECTION = 'sso';

    public function __construct(private MailDomain $mail) {}

    public function suggest(Asker $asker): array
    {
        $domain = $asker->mailDomain();

        if ($domain === null) {
            return [];
        }

        if ($this->mail->usesMicrosoft($domain)) {
            $tenant = $this->mail->microsoftTenant($domain);

            return $tenant === null ? [] : $this->provider('Microsoft', "https://login.microsoftonline.com/{$tenant}/v2.0");
        }

        return $this->mail->usesGoogle($domain) ? $this->provider('Google', 'https://accounts.google.com') : [];
    }

    /** @return list<Suggestion> */
    private function provider(string $label, string $issuer): array
    {
        return [new Suggestion(self::SECTION, 'label', $label, Place::Dns), new Suggestion(self::SECTION, 'issuer', $issuer, Place::Dns)];
    }
}
