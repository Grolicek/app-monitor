<?php

declare(strict_types=1);

namespace App\Modules\Problems\Channels;

use App\Core\Contracts\Channel;
use App\Core\Contracts\DescribesFields;
use App\Core\Data\ProblemMessage;

final readonly class WebhookChannel implements Channel, DescribesFields
{
    public function __construct(private SignedPost $post) {}

    public static function key(): string
    {
        return 'webhook';
    }

    public static function rules(): array
    {
        return [
            'url' => ['required', 'string', 'url:http,https', 'max:2000'],
            'secret' => ['required', 'string', 'min:16', 'max:255'],
        ];
    }

    public static function fields(): array
    {
        return [
            'url' => ['type' => 'url'],
            'secret' => ['type' => 'secret'],
        ];
    }

    public function send(array $config, ProblemMessage $message): void
    {
        $body = json_encode($this->body($message), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $timestamp = (string) now()->getTimestamp();

        $this->post->send($config['url'], $body, [
            'X-Monitor-Timestamp' => $timestamp,
            'X-Monitor-Signature' => hash_hmac('sha256', $timestamp.'.'.$body, $config['secret']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ProblemMessage $message): array
    {
        return [
            'event' => $message->reason->value,
            'title' => $message->title,
            'summary' => $message->summary,
            'problem' => $message->problemId === null ? null : [
                'id' => $message->problemId,
                'title' => $message->title,
                'kind' => $message->kind?->value,
                'severity' => $message->severity?->value,
                'state' => $message->state?->value,
                'occurrences' => $message->occurrences,
                'url' => $message->url,
                'facts' => $message->facts,
            ],
            'place' => $message->place,
            'items' => $message->items,
        ];
    }
}
