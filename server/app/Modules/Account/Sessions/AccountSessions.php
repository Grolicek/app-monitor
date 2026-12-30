<?php

declare(strict_types=1);

namespace App\Modules\Account\Sessions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The places where a person is signed in. The real id of a session would open it, so it never leaves this class.
 */
final class AccountSessions
{
    private const int LONGEST_LIST = 100;

    private const int ID_LENGTH = 32;

    /** @return list<array{id: string, ip: string|null, browser: string|null, system: string|null, lastActiveAt: string, isCurrent: bool}> */
    public function list(User $user, ?string $currentId = null): array
    {
        if (! $this->areStored()) {
            return [];
        }

        $sessions = [];

        foreach ($this->activeOf($user)->orderByDesc('last_activity')->limit(self::LONGEST_LIST)->get(['id', 'ip_address', 'user_agent', 'last_activity']) as $row) {
            $device = Device::of($row->user_agent);
            $sessions[] = [
                'id' => $this->publicId($row->id),
                'ip' => $row->ip_address,
                'browser' => $device->browser,
                'system' => $device->system,
                'lastActiveAt' => CarbonImmutable::createFromTimestampUTC($row->last_activity)->toIso8601ZuluString(),
                'isCurrent' => $row->id === $currentId,
            ];
        }

        return $sessions;
    }

    /**
     * Whether this public id names the given session.
     */
    public function isSame(string $publicId, ?string $sessionId): bool
    {
        return $sessionId !== null && hash_equals($this->publicId($sessionId), $publicId);
    }

    public function end(User $user, string $publicId): bool
    {
        if (! $this->areStored()) {
            return false;
        }

        foreach ($this->of($user)->pluck('id') as $id) {
            if ($this->isSame($publicId, $id)) {
                $this->forgetRememberedDevices($user);

                return $this->of($user)->where('id', $id)->delete() > 0;
            }
        }

        return false;
    }

    public function endAll(User $user, ?string $exceptId = null): void
    {
        $this->forgetRememberedDevices($user);

        if ($this->areStored()) {
            $this->of($user)->when($exceptId !== null, fn (Builder $query) => $query->where('id', '!=', $exceptId))->delete();
        }
    }

    /**
     * A remembered device would open a new session by itself. All of them share one token.
     */
    private function forgetRememberedDevices(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private function publicId(string $id): string
    {
        return substr(hash_hmac('sha256', $id, 'session|'.config('app.key')), 0, self::ID_LENGTH);
    }

    private function areStored(): bool
    {
        return config('session.driver') === 'database';
    }

    private function activeOf(User $user): Builder
    {
        return $this->of($user)->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp());
    }

    private function of(User $user): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table'))->where('user_id', $user->id);
    }
}
