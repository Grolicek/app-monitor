<?php

declare(strict_types=1);

namespace App\Modules\Live;

use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Support\Str;

/**
 * Issues the access tokens of the hub, which closes a stream when its token ends.
 */
final readonly class LiveTokens
{
    public const int SUBSCRIBER_SECONDS = 180;

    private const int PUBLISHER_SECONDS = 60;

    private const string ISSUER = 'monitor';

    private const string AUDIENCE = 'https://monitor.invalid/live';

    private const string DETAIL_TYPE = 'https://mercure.rocks/authorization-detail';

    public function __construct(private LiveKeys $keys) {}

    public static function topic(int $workspaceId): string
    {
        return "workspaces/{$workspaceId}";
    }

    public function forPublisher(): string
    {
        return $this->issue($this->keys->publisher, 'server', 'publish', ['*'], self::PUBLISHER_SECONDS);
    }

    /**
     * Null for a person without a workspace, because a token has to name what it opens.
     */
    public function forSubscriber(User $user): ?string
    {
        $topics = $user->activeMemberships()->pluck('workspace_id')->map(self::topic(...))->values()->all();

        if ($topics === []) {
            return null;
        }

        return $this->issue($this->keys->subscriber, "user-{$user->id}", 'subscribe', $topics, self::SUBSCRIBER_SECONDS);
    }

    /**
     * @param  list<string>  $topics
     */
    private function issue(string $key, string $subject, string $action, array $topics, int $seconds): string
    {
        $now = now()->getTimestamp();

        return JWT::encode([
            'iss' => self::ISSUER,
            'aud' => self::AUDIENCE,
            'sub' => $subject,
            'client_id' => self::ISSUER,
            'iat' => $now,
            'exp' => $now + $seconds,
            'jti' => (string) Str::uuid(),
            'authorization_details' => [[
                'type' => self::DETAIL_TYPE,
                'actions' => [$action],
                'topics' => array_map(static fn (string $topic): array => ['match' => $topic], $topics),
            ]],
        ], $key, 'HS256', head: ['typ' => 'at+jwt']);
    }
}
