<?php

declare(strict_types=1);

namespace App\Modules\System\Console;

use App\Models\User;
use App\Modules\System\Administrators;
use App\Modules\System\LocalAccess;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class AdministratorCommand extends Command
{
    protected $signature = 'monitor:administrator
        {email : Address of the person}
        {--revoke : Take the right away}
        {--local : Let the person choose a password of this server through a link shown here}';

    protected $description = 'Give a person the right over the whole installation, or take it away';

    public function handle(Administrators $administrators, LocalAccess $access): int
    {
        $email = mb_strtolower((string) $this->argument('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error("There is no account with the address {$email}.");

            return self::FAILURE;
        }

        if ($user->isPending()) {
            $this->components->error('This person has not accepted the invitation yet.');

            return self::FAILURE;
        }

        if (! $this->option('revoke')) {
            $administrators->grant($user);
            $this->components->info("{$user->email} is an administrator.");

            if ($this->option('local')) {
                $this->line('This link sets a new password and works once.');
                $this->line($access->open($user));
            } elseif ($user->isDisabledByDirectory()) {
                $this->components->warn('The directory keeps this person out. Run the command again with --local.');
            }

            return self::SUCCESS;
        }

        try {
            $administrators->revoke($user);
        } catch (ValidationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info("{$user->email} is no administrator.");

        return self::SUCCESS;
    }
}
