<?php

declare(strict_types=1);

namespace App\Modules\Problems\Channels;

use App\Core\Contracts\Channel;
use App\Core\Contracts\DescribesFields;
use App\Core\Data\ProblemMessage;
use App\Core\Enums\NotificationReason;
use App\Core\Enums\Severity;
use Illuminate\Support\Str;

final readonly class NextcloudTalkChannel implements Channel, DescribesFields
{
    private const int MAXIMUM_LENGTH = 30_000;

    public function __construct(private SignedPost $post) {}

    public static function key(): string
    {
        return 'nextcloud_talk';
    }

    public static function rules(): array
    {
        return [
            'baseUrl' => ['required', 'string', 'url:http,https', 'max:2000'],
            'roomToken' => ['required', 'string', 'alpha_num:ascii', 'max:64'],
            'botSecret' => ['required', 'string', 'min:16', 'max:255'],
        ];
    }

    public static function fields(): array
    {
        return [
            'baseUrl' => ['type' => 'url'],
            'roomToken' => ['type' => 'text'],
            'botSecret' => ['type' => 'secret'],
        ];
    }

    public function send(array $config, ProblemMessage $message): void
    {
        $text = mb_strimwidth($this->text($message), 0, self::MAXIMUM_LENGTH, '…');
        $random = Str::random(64);
        $url = rtrim($config['baseUrl'], '/')
            .'/ocs/v2.php/apps/spreed/api/v1/bot/'.rawurlencode($config['roomToken']).'/message';

        $this->post->send($url, json_encode(['message' => $text], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), [
            'Accept' => 'application/json',
            'OCS-APIRequest' => 'true',
            'X-Nextcloud-Talk-Bot-Random' => $random,
            'X-Nextcloud-Talk-Bot-Signature' => hash_hmac('sha256', $random.$text, $config['botSecret']),
        ]);
    }

    private function text(ProblemMessage $message): string
    {
        $reason = __("notifications.reason.{$message->reason->value}", locale: $message->locale);
        $lines = [
            $this->symbol($message)." **{$reason}: {$this->plain($message->title)}**",
            $this->plain($message->summary),
        ];

        if ($message->facts !== []) {
            $lines[] = '';
        }

        foreach ($message->facts as $fact) {
            $lines[] = "- {$this->plain($fact['label'])}: {$this->plain($fact['value'])}";
        }

        foreach ($message->items as $item) {
            $lines[] = '';
            $lines[] = "- [{$this->plain($item['title'])}]({$item['url']})";
            $lines[] = "  {$this->plain($item['place'])}, {$this->plain($item['note'])}";
        }

        if ($message->url !== null) {
            $lines[] = '';
            $lines[] = '['.__('notifications.open', locale: $message->locale)."]({$message->url})";
        }

        return implode("\n", $lines);
    }

    private function symbol(ProblemMessage $message): string
    {
        return match (true) {
            $message->reason === NotificationReason::Resolved => '🟢',
            $message->severity === Severity::Critical => '🔴',
            $message->severity === Severity::Warning => '🟠',
            default => '🔵',
        };
    }

    /**
     * Monitored applications control these texts, so they may neither format the message nor mention people.
     */
    private function plain(string $text): string
    {
        $oneLine = (string) preg_replace('/\s+/u', ' ', mb_scrub($text));
        $escaped = (string) preg_replace('/([\\\\`*_\[\]<>~|])/u', '\\\\$1', $oneLine);

        return str_replace('@', "@\u{2060}", $escaped);
    }
}
