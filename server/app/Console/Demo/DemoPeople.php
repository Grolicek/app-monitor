<?php

declare(strict_types=1);

namespace App\Console\Demo;

use App\Core\Enums\MemberRole;
use App\Core\Enums\Severity;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;

/**
 * The invented members of the demo with different access and mail settings.
 */
final class DemoPeople
{
    public const string OWNER_EMAIL = 'demo@example.com';

    public const string COLLEAGUE_EMAIL = 'marek@example.com';

    public function owner(Workspace $workspace, CarbonImmutable $now, #[SensitiveParameter] string $password): User
    {
        $owner = $this->account('Dana Novak', self::OWNER_EMAIL, $password);
        $workspace->memberships()->create(['user_id' => $owner->id, 'role' => MemberRole::Owner, 'last_seen_at' => $now->subMinutes(2)]);

        return $owner;
    }

    /**
     * Adds only the people that the workspace does not have.
     */
    public function addOthers(Workspace $workspace, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($workspace, $now): void {
            foreach ($this->others($now) as $person) {
                if (! $workspace->memberships()->whereRelation('user', 'email', $person['email'])->exists()) {
                    $this->add($workspace, $person, $now);
                }
            }
        });
    }

    /** @return list<array{name: string, email: string, membership: array<string, mixed>, projects?: list<string>, mailProjects?: list<string>, hasTwoFactor?: bool}> */
    private function others(CarbonImmutable $now): array
    {
        return [
            [
                'name' => 'Marek Horvath', 'email' => self::COLLEAGUE_EMAIL, 'hasTwoFactor' => true,
                'membership' => ['role' => MemberRole::Member, 'last_seen_at' => $now->subMinutes(34), 'is_notified' => true, 'notified_severity' => Severity::Critical],
            ],
            [
                'name' => 'Lucia Kovacova', 'email' => 'lucia@example.com', 'projects' => ['shop'], 'mailProjects' => ['shop'],
                'membership' => ['role' => MemberRole::Member, 'last_seen_at' => $now->subHours(5), 'is_notified' => true, 'notified_severity' => Severity::Warning],
            ],
            [
                'name' => 'Peter Blaho', 'email' => 'peter@example.com', 'hasTwoFactor' => true,
                'membership' => ['role' => MemberRole::Viewer, 'last_seen_at' => $now->subDays(3)],
            ],
            [
                'name' => 'Eva Kralova', 'email' => 'eva@example.com', 'projects' => ['booking', 'warehouse'],
                'membership' => ['role' => MemberRole::Member, 'invited_at' => $now->subDay()],
            ],
            [
                'name' => 'Tomas Urban', 'email' => 'tomas@example.com',
                'membership' => ['role' => MemberRole::Member, 'last_seen_at' => $now->subDays(41), 'blocked_at' => $now->subDays(40)],
            ],
        ];
    }

    /** @param  array{name: string, email: string, membership: array<string, mixed>, projects?: list<string>, mailProjects?: list<string>, hasTwoFactor?: bool}  $person */
    private function add(Workspace $workspace, array $person, CarbonImmutable $now): void
    {
        $user = $this->account($person['name'], $person['email'], Str::random(40));
        $user->forceFill([
            'invited_at' => $person['membership']['invited_at'] ?? null,
            ...(($person['hasTwoFactor'] ?? false) ? ['two_factor_secret' => encrypt(Str::random(32)), 'two_factor_confirmed_at' => $now->subDays(60)] : []),
        ])->save();

        /** @var Membership $membership */
        $membership = $workspace->memberships()->create([
            ...$person['membership'],
            'user_id' => $user->id,
            'sees_all_projects' => ! isset($person['projects']),
            'is_notified_of_all_projects' => ! isset($person['mailProjects']),
        ]);
        $membership->projects()->sync($this->projectIds($workspace, $person['projects'] ?? []));
        $membership->notificationProjects()->sync($this->projectIds($workspace, $person['mailProjects'] ?? []));
    }

    /**
     * @param  list<string>  $slugs
     * @return list<int>
     */
    private function projectIds(Workspace $workspace, array $slugs): array
    {
        return array_values($workspace->projects()->whereIn('slug', $slugs)->pluck('id')->all());
    }

    private function account(string $name, string $email, #[SensitiveParameter] string $password): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        if ($user->exists && $user->memberships()->exists()) {
            throw new RuntimeException("The account {$email} belongs to another workspace.");
        }

        $user->forceFill([
            'name' => $name,
            'password' => $password,
            'invited_at' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return $user;
    }
}
