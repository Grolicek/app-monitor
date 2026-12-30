<?php

declare(strict_types=1);

namespace App\Modules\Mail\Graph;

use SensitiveParameter;

final readonly class GraphSettings
{
    private const string LOGIN_URL = 'https://login.microsoftonline.com';

    private const string GRAPH_URL = 'https://graph.microsoft.com';

    public function __construct(
        public string $tenant,
        public string $clientId,
        #[SensitiveParameter] public string $clientSecret,
        public string $certificate,
        #[SensitiveParameter] public string $certificateKey,
        #[SensitiveParameter] public string $certificatePassphrase,
        public string $mailbox,
        public string $loginUrl,
        public string $graphUrl,
        public bool $savesToSentItems,
    ) {}

    /**
     * @param  array<string, mixed>  $config  one entry of mail.mailers
     */
    public static function fromConfig(#[SensitiveParameter] array $config): self
    {
        $text = fn (string $key): string => trim((string) ($config[$key] ?? ''));
        $url = fn (string $key, string $default): string => rtrim($text($key) === '' ? $default : $text($key), '/');

        return new self(
            tenant: $text('tenant'),
            clientId: $text('client_id'),
            clientSecret: $text('client_secret'),
            certificate: $text('certificate'),
            certificateKey: $text('certificate_key'),
            certificatePassphrase: (string) ($config['certificate_passphrase'] ?? ''),
            mailbox: $text('mailbox'),
            loginUrl: $url('login_url', self::LOGIN_URL),
            graphUrl: $url('graph_url', self::GRAPH_URL),
            savesToSentItems: filter_var($config['save_to_sent_items'] ?? false, FILTER_VALIDATE_BOOL),
        );
    }

    public static function ofMailer(string $mailer): ?self
    {
        $config = config("mail.mailers.{$mailer}");

        return is_array($config) && ($config['transport'] ?? null) === 'graph' ? self::fromConfig($config) : null;
    }

    public function usesCertificate(): bool
    {
        return $this->certificate !== '';
    }

    /**
     * The names of the settings that still need a value.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return array_keys(array_filter([
            'MAIL_GRAPH_TENANT' => $this->tenant === '',
            'MAIL_GRAPH_CLIENT_ID' => $this->clientId === '',
            'MAIL_GRAPH_CLIENT_SECRET' => $this->clientSecret === '' && ! $this->usesCertificate(),
            'MAIL_GRAPH_MAILBOX' => $this->mailbox === '',
            'MAIL_GRAPH_LOGIN_URL' => ! str_starts_with($this->loginUrl, 'https://'),
            'MAIL_GRAPH_URL' => ! str_starts_with($this->graphUrl, 'https://'),
        ]));
    }

    public function tokenUrl(): string
    {
        return "{$this->loginUrl}/".rawurlencode($this->tenant).'/oauth2/v2.0/token';
    }

    public function sendUrl(): string
    {
        return "{$this->graphUrl}/v1.0/users/".rawurlencode($this->mailbox).'/sendMail';
    }
}
