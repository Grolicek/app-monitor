<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Account\Actions\InstallFirstWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

final class InstallCommand extends Command
{
    protected $signature = 'monitor:install
        {--workspace= : Name of the first workspace}
        {--name= : Name of the owner}
        {--email= : Email of the owner}
        {--password= : Password of the owner, asked for when it is missing}';

    protected $description = 'Create the first workspace and its owner';

    public function handle(InstallFirstWorkspace $installer): int
    {
        if (! $installer->isRequired()) {
            $this->components->error('A user already exists, so the setup is finished.');

            return self::FAILURE;
        }

        $input = [
            'workspace' => $this->option('workspace') ?? text('Name of the workspace', required: true),
            'name' => $this->option('name') ?? text('Your name', required: true),
            'email' => $this->option('email') ?? text('Your email', required: true),
            'password' => $this->option('password') ?? password('Your password', required: true),
        ];
        $validator = Validator::make($input, [
            'workspace' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:200', Password::min(10)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        if ($installer->handle($input['workspace'], $input['name'], $input['email'], $input['password']) === null) {
            $this->components->error('A user already exists, so the setup is finished.');

            return self::FAILURE;
        }

        $this->components->info('The workspace is ready. Sign in at '.url('/login'));

        return self::SUCCESS;
    }
}
