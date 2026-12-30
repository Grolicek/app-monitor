<?php

declare(strict_types=1);

namespace App\Modules\System\Sections;

use App\Core\Contracts\ConvertsSettings;
use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\SystemSection;
use App\Core\Contracts\TestsSettings;
use App\Core\Data\TestOutcome;
use App\Modules\Mail\TestMessage;
use Closure;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class MailSection implements ConvertsSettings, DescribesFields, SystemSection, TestsSettings
{
    private const string SMTP = 'mail.mailers.smtp';

    private const string GRAPH = 'mail.mailers.graph';

    private const int TIMEOUT_SECONDS = 15;

    private const array SENDING_DRIVERS = ['smtp', 'graph'];

    public function __construct(private TestMessage $message) {}

    public static function key(): string
    {
        return 'mail';
    }

    public static function rules(): array
    {
        $forSmtp = new RequiredWhen(['driver' => 'smtp']);
        $forGraph = new RequiredWhen(['driver' => 'graph']);
        $forCertificate = new RequiredWhen(['driver' => 'graph', 'authentication' => 'certificate']);

        return [
            'driver' => ['required', Rule::in(['none', ...self::SENDING_DRIVERS])],
            'fromAddress' => ['nullable', new RequiredWhen(['driver' => self::SENDING_DRIVERS]), 'email', 'max:255'],
            'fromName' => ['nullable', 'string', 'max:100'],
            'host' => ['nullable', $forSmtp, 'string', 'max:255', 'regex:/^[A-Za-z0-9._:\-\[\]]+$/'],
            'port' => ['nullable', $forSmtp, 'integer', 'between:1,65535'],
            'encryption' => ['nullable', $forSmtp, Rule::in(['none', 'starttls', 'tls'])],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:1000'],
            'tenant' => ['nullable', $forGraph, 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-]+$/'],
            'clientId' => ['nullable', $forGraph, 'string', 'max:255'],
            'authentication' => ['nullable', $forGraph, Rule::in(['secret', 'certificate'])],
            'clientSecret' => ['nullable', new RequiredWhen(['driver' => 'graph', 'authentication' => 'secret']), 'string', 'max:1000'],
            'certificate' => ['nullable', $forCertificate, 'string', 'max:50000', 'regex:/-----BEGIN CERTIFICATE-----/'],
            'certificateKey' => ['nullable', 'string', 'max:50000', 'regex:/-----BEGIN [A-Z ]*PRIVATE KEY-----/'],
            'certificatePassphrase' => ['nullable', 'string', 'max:1000'],
            'mailbox' => ['nullable', 'email', 'max:255'],
            'savesToSentItems' => ['boolean'],
        ];
    }

    public static function fields(): array
    {
        return [
            'driver' => ['default' => 'none'],
            'fromAddress' => ['default' => 'hello@example.com'],
            'host' => ['default' => '127.0.0.1'],
            'port' => ['default' => 2525],
            'encryption' => ['default' => 'starttls', 'isAddress' => true],
            'password' => ['sentTo' => ['host', 'port', 'encryption']],
            'tenant' => ['isAddress' => true],
            'authentication' => ['default' => 'secret'],
            'clientSecret' => ['sentTo' => ['tenant']],
            'certificate' => ['type' => 'secret', 'sentTo' => []],
            'certificateKey' => ['type' => 'secret', 'sentTo' => []],
            'certificatePassphrase' => ['type' => 'secret', 'sentTo' => []],
            'savesToSentItems' => ['default' => false],
        ];
    }

    public static function configPaths(): array
    {
        return [
            'fromAddress' => 'mail.from.address',
            'fromName' => 'mail.from.name',
            'host' => self::SMTP.'.host',
            'port' => self::SMTP.'.port',
            'username' => self::SMTP.'.username',
            'password' => self::SMTP.'.password',
            'tenant' => self::GRAPH.'.tenant',
            'clientId' => self::GRAPH.'.client_id',
            'clientSecret' => self::GRAPH.'.client_secret',
            'certificate' => self::GRAPH.'.certificate',
            'certificateKey' => self::GRAPH.'.certificate_key',
            'certificatePassphrase' => self::GRAPH.'.certificate_passphrase',
            'mailbox' => self::GRAPH.'.mailbox',
            'savesToSentItems' => self::GRAPH.'.save_to_sent_items',
        ];
    }

    public static function toConfig(array $values): array
    {
        $driver = $values['driver'] ?? 'none';
        $config = ['mail.default' => $driver === 'none' ? 'log' : $driver];

        if ($driver === 'smtp') {
            $config = [...$config, ...self::smtp($values)];
        }

        if ($driver === 'graph') {
            $config = [...$config, ...self::graph($values)];
        }

        if (blank($values['fromName'] ?? null)) {
            $config['mail.from.name'] = config('app.name');
        }

        return $config;
    }

    public static function fromConfig(Closure $server): array
    {
        $smtp = (new ConfigurationUrlParser)->parseConfiguration(array_filter([
            'url' => $server(self::SMTP.'.url'),
            'host' => $server(self::SMTP.'.host'),
            'port' => $server(self::SMTP.'.port'),
            'username' => $server(self::SMTP.'.username'),
            'password' => $server(self::SMTP.'.password'),
        ], filled(...)));
        $usesTls = $server(self::SMTP.'.scheme') === 'smtps' || (int) ($smtp['port'] ?? 0) === 465;
        $driver = $server('mail.default');
        $senderName = $server('mail.from.name');
        $mailbox = $server(self::GRAPH.'.mailbox');

        return [
            'driver' => in_array($driver, self::SENDING_DRIVERS, true) ? $driver : 'none',
            'fromName' => $senderName === $server('monitor.defaults.name') ? null : $senderName,
            'host' => $smtp['host'] ?? null,
            'port' => $smtp['port'] ?? null,
            'username' => $smtp['username'] ?? null,
            'password' => $smtp['password'] ?? null,
            'encryption' => $usesTls ? 'tls' : 'starttls',
            'mailbox' => $mailbox === $server('mail.from.address') ? null : $mailbox,
            'authentication' => filled($server(self::GRAPH.'.certificate')) ? 'certificate' : 'secret',
        ];
    }

    public function test(array $input): TestOutcome
    {
        $validator = Validator::make($input, ['to' => ['required', 'email', 'max:255']], attributes: ['to' => __('fields.recipient')]);

        if ($validator->fails()) {
            return TestOutcome::failed((string) $validator->errors()->first());
        }

        $address = (string) $input['to'];
        $reason = $this->message->send($address, (string) config('mail.default'));

        return $reason === null
            ? TestOutcome::passed(__('The message for :address left the server.', ['address' => $address]))
            : TestOutcome::failed($reason);
    }

    /**
     * A server that offers no encryption never receives the password unless somebody chose that.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function smtp(array $values): array
    {
        $encryption = $values['encryption'] ?? 'starttls';

        return [
            self::SMTP.'.url' => null,
            self::SMTP.'.timeout' => self::TIMEOUT_SECONDS,
            self::SMTP.'.scheme' => $encryption === 'tls' ? 'smtps' : 'smtp',
            self::SMTP.'.auto_tls' => $encryption !== 'none',
            self::SMTP.'.require_tls' => $encryption === 'starttls',
            ...(blank($values['username'] ?? null) ? [self::SMTP.'.password' => null] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function graph(array $values): array
    {
        $usesCertificate = ($values['authentication'] ?? 'secret') === 'certificate';

        return [
            ...($usesCertificate ? [self::GRAPH.'.client_secret' => null] : [self::GRAPH.'.certificate' => null, self::GRAPH.'.certificate_key' => null]),
            ...(blank($values['mailbox'] ?? null) ? [self::GRAPH.'.mailbox' => $values['fromAddress'] ?? null] : []),
        ];
    }
}
