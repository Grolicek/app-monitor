<?php

declare(strict_types=1);

namespace App\Modules\Account\Actions;

use App\Core\Enums\MemberRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class InstallFirstWorkspace
{
    private const int INSTALL_LOCK = 7_204_113;

    public function __construct(private WorkspaceSlug $slug) {}

    public function isRequired(): bool
    {
        return User::query()->doesntExist();
    }

    /**
     * Create the workspace with its owner, or return null when a user already exists.
     */
    public function handle(string $workspaceName, string $name, string $email, #[SensitiveParameter] string $password, ?string $language = null, ?string $timezone = null): ?User
    {
        return DB::transaction(function () use ($workspaceName, $name, $email, $password, $language, $timezone): ?User {
            DB::select('select pg_advisory_xact_lock(?)', [self::INSTALL_LOCK]);

            if (! $this->isRequired()) {
                return null;
            }

            $locale = config('monitor.defaults.locale');
            $user = new User(['name' => $name, 'email' => mb_strtolower($email), 'password' => $password, 'locale' => $language ?? $locale]);
            $user->forceFill(['is_administrator' => true])->save();
            $workspace = Workspace::query()->create([
                'name' => $workspaceName,
                'slug' => $this->slug->for($workspaceName),
                'locale' => $locale,
                'timezone' => $timezone ?? config('monitor.defaults.timezone'),
            ]);
            $workspace->memberships()->create(['user_id' => $user->id, 'role' => MemberRole::Owner]);

            return $user;
        });
    }
}
