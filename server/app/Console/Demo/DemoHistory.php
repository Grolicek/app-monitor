<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Models\AuditEntry;
use App\Models\Membership;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The invented places where the people of the demo are signed in, and what they changed. */
final class DemoHistory
{
    private const array DEVICES = [
        DemoPeople::OWNER_EMAIL => [
            ['192.0.2.14', 3, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0'],
            ['198.51.100.7', 47, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'],
        ],
        DemoPeople::COLLEAGUE_EMAIL => [
            ['192.0.2.31', 34, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36'],
            ['203.0.113.80', 52, 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36'],
        ],
    ];

    public function write(Workspace $workspace, CarbonImmutable $now): void
    {
        $memberships = $workspace->memberships()->with('user')->get()->keyBy('user.email')->all();

        foreach (self::DEVICES as $email => $devices) {
            $this->signIn($memberships[$email], $devices, $now);
        }

        $this->audit($workspace, $memberships, $now);
    }

    /**
     * Removes what the demo wrote and what happened in it since.
     */
    public function forget(Workspace $workspace): void
    {
        DB::table((string) config('session.table'))->whereIn('user_id', $workspace->memberships()->select('user_id'))->delete();
        AuditEntry::query()->where('workspace_id', $workspace->id)->delete();
    }

    /** @param  list<array{string, int, string}>  $devices */
    private function signIn(Membership $membership, array $devices, CarbonImmutable $now): void
    {
        foreach ($devices as [$ip, $minutesAgo, $userAgent]) {
            DB::table((string) config('session.table'))->insert([
                'id' => Str::random(40),
                'user_id' => $membership->user_id,
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'payload' => '',
                'last_activity' => $now->subMinutes($minutesAgo)->getTimestamp(),
            ]);
        }
    }

    /** @param  array<string, Membership>  $memberships */
    private function audit(Workspace $workspace, array $memberships, CarbonImmutable $now): void
    {
        $change = fn (string $field, mixed $before, mixed $after): array => ['field' => $field, 'before' => $before, 'after' => $after];
        $entries = [
            ['member.added', DemoPeople::COLLEAGUE_EMAIL, [$change('role', null, 'viewer')], $now->subDays(62)],
            ['member.changed', DemoPeople::COLLEAGUE_EMAIL, [$change('role', 'viewer', 'member')], $now->subDays(58)],
            ['member.invited', 'lucia@example.com', [$change('role', null, 'member')], $now->subDays(45)],
            ['member.blocked', 'tomas@example.com', [], $now->subDays(40)],
            ['account.changed', 'lucia@example.com', [$change('source', 'local', 'sso')], $now->subDays(12)],
            ['member.changed', 'lucia@example.com', [$change('role', 'viewer', 'member')], $now->subDays(9)],
            ['member.invited', 'eva@example.com', [$change('role', null, 'member')], $now->subDay()],
        ];
        $owner = $memberships[DemoPeople::OWNER_EMAIL]->user;

        foreach ($entries as [$action, $email, $changes, $time]) {
            $membership = $memberships[$email];
            (new AuditEntry)->forceFill([
                'workspace_id' => $workspace->id,
                'actor_id' => $owner->id,
                'actor_name' => $owner->name,
                'action' => $action,
                'subject_type' => 'membership',
                'subject_id' => (string) $membership->id,
                'subject_name' => $membership->user->name,
                'person_id' => $membership->user_id,
                'changes' => $changes,
                'ip' => '192.0.2.14',
                'created_at' => $time,
            ])->save();
        }
    }
}
