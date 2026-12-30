<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

use App\Core\Data\TestOutcome;
use SensitiveParameter;

/** Tries settings of the directory before they are saved. */
final readonly class DirectoryTest
{
    private const int SHOWN_PEOPLE = 3;

    public function __construct(private DirectoryConnector $connector) {}

    /** @param  array<string, mixed>  $config */
    public function run(#[SensitiveParameter] array $config, ?string $username = null): TestOutcome
    {
        $settings = DirectorySettings::fromArray($config);
        $directory = new Directory($this->connector, $settings);

        try {
            return $username === null || trim($username) === ''
                ? $this->lookAround($directory)
                : $this->lookUp($directory, $settings, $username);
        } catch (DirectoryException $exception) {
            return TestOutcome::failed($exception->getMessage());
        }
    }

    private function lookAround(Directory $directory): TestOutcome
    {
        $people = $directory->sample(self::SHOWN_PEOPLE);

        if ($people === []) {
            return TestOutcome::failed(__('The directory answers, but it shows nobody. Check the place and the filter for people.'));
        }

        return TestOutcome::passed(__('The directory answers and shows its people.'), [
            ['label' => __('For example'), 'value' => implode(', ', array_map(fn (DirectoryPerson $person): string => $person->name, $people))],
        ]);
    }

    private function lookUp(Directory $directory, DirectorySettings $settings, string $username): TestOutcome
    {
        $person = $directory->find($username);

        if ($person === null) {
            return TestOutcome::failed(__('The directory answers, but it has nobody with this user name.'));
        }

        $role = $directory->roleOf($person);
        $details = [
            ['label' => __('Name'), 'value' => $person->name],
            ['label' => __('User name'), 'value' => $person->username],
            ['label' => __('Email address'), 'value' => $person->email ?? __('Missing')],
            ['label' => __('Role of a new account'), 'value' => $role === null ? __('None, so this person cannot enter alone') : __("roles.{$role->value}")],
        ];

        $fault = match (true) {
            $person->isDisabled => __('This person was found, but the account is disabled in the directory.'),
            $person->email === null => __('This person was found, but without an email address nobody can have an account.'),
            $settings->createsAccounts && $role === null => __('This person was found, but is in no group that may enter.'),
            default => null,
        };

        return $fault === null ? TestOutcome::passed(__('This person was found.'), $details) : TestOutcome::failed($fault, $details);
    }
}
