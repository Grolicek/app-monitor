<?php

declare(strict_types=1);

namespace App\Modules\Setup\Suggestions;

final readonly class MailSuggestions implements SuggestsValues
{
    private const string SECTION = 'mail';

    private const array SERVER_OF_GOOGLE = ['host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'starttls'];

    public function __construct(private MailDomain $mail) {}

    public function suggest(Asker $asker): array
    {
        $email = $asker->user->email;
        $domain = $asker->mailDomain();

        return [
            new Suggestion(self::SECTION, 'fromAddress', $email, Place::Address),
            new Suggestion(self::SECTION, 'mailbox', $email, Place::Address),
            new Suggestion(self::SECTION, 'username', $email, Place::Address),
            ...($domain === null ? [] : $this->server($domain)),
        ];
    }

    /** @return list<Suggestion> */
    private function server(string $domain): array
    {
        if ($this->mail->usesMicrosoft($domain)) {
            return $this->found(['driver' => 'graph', 'tenant' => $this->mail->microsoftTenant($domain) ?? $domain]);
        }

        $server = $this->mail->usesGoogle($domain) ? self::SERVER_OF_GOOGLE : $this->mail->outgoingServer($domain);

        return $server === null ? [] : $this->found(['driver' => 'smtp', ...$server]);
    }

    /**
     * @param  array<string, string|int>  $values
     * @return list<Suggestion>
     */
    private function found(array $values): array
    {
        return array_map(fn (string $field): Suggestion => new Suggestion(self::SECTION, $field, $values[$field], Place::Dns), array_keys($values));
    }
}
