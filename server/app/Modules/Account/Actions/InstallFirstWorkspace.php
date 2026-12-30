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
    public function handle(string $workspaceName, string $name, string $email, #[SensitiveParameter] string $password): ?User
    {
        return DB::transaction(function () use ($workspaceName, $name, $email, $password): ?User {
            DB::select('select pg_advisory_xact_lock(?)', [self::INSTALL_LOCK]);

            if (! $this->isRequired()) {
                return null;
            }

            $user = User::query()->create(['name' => $name, 'email' => mb_strtolower($email), 'password' => $password]);
            $workspace = Workspace::query()->create(['name' => $workspaceName, 'slug' => $this->slug->for($workspaceName)]);
            $workspace->memberships()->create(['user_id' => $user->id, 'role' => MemberRole::Owner]);

            return $user;
        });
    }
}
