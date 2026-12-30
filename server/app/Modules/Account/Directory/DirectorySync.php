<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use App\Core\Enums\AccountSource;
use App\Models\User;
use App\Modules\Account\Sessions\AccountSessions;
use App\Modules\System\Audit\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Brings the accounts of the directory up to date and ends the access of people who left it. */
final readonly class DirectorySync
{
    private const int CHUNK = 500;

    public function __construct(private Directory $directory, private DirectoryAccounts $accounts, private AccountSessions $sessions) {}

    /**
     * Every answer is read before anything changes, so a directory that fails half way blocks nobody.
     *
     * @return array{updated: int, blocked: int}
     *
     * @throws DirectoryException
     */
    public function run(): array
    {
        $ids = $this->people()->pluck('directory_id')->all();

        if ($ids === []) {
            return ['updated' => 0, 'blocked' => 0];
        }

        $found = $this->directory->findMany($ids);
        $this->ensurePlausible($ids, $found);
        $counts = ['updated' => 0, 'blocked' => 0];

        $this->people()->chunkById(self::CHUNK, function (Collection $users) use ($ids, $found, &$counts): void {
            foreach ($users as $user) {
                $person = $found[$user->directory_id] ?? null;

                if ($person !== null) {
                    $wasDisabled = $user->isDisabledByDirectory();
                    $this->accounts->refresh($user, $person);
                    $counts['updated']++;

                    if ($person->isDisabled && ! $wasDisabled) {
                        $this->block($user);
                        $counts['blocked']++;
                    }
                } elseif (in_array($user->directory_id, $ids, true) && ! $user->isDisabledByDirectory()) {
                    $this->block($user);
                    $counts['blocked']++;
                }
            }
        });

        return $counts;
    }

    private function block(User $user): void
    {
        $user->forceFill(['directory_disabled_at' => $user->directory_disabled_at ?? now(), 'directory_synced_at' => now()])->save();
        $this->sessions->endAll($user);
        AuditLog::record('account.disabled_by_directory', $user);
    }

    /**
     * A wrong place or filter looks like a directory that lost everybody, and that never blocks a whole company.
     *
     * @param  list<string>  $ids
     * @param  array<string, DirectoryPerson>  $found
     */
    private function ensurePlausible(array $ids, array $found): void
    {
        if ($found === [] && (count($ids) > 1 || ! $this->directory->hasPeople())) {
            throw DirectoryException::misconfigured(__('The directory knows none of the present people. Check the place and the filter for people. Nobody was blocked.'));
        }
    }

    /** @return Builder<User> */
    private function people(): Builder
    {
        return User::query()->where('source', AccountSource::Directory)->whereNotNull('directory_id')->orderBy('id');
    }
}
