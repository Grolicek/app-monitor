<?php

declare(strict_types=1);

namespace App\Modules\Account\Directory;

/** One entry of the directory, already read as plain values. */
final readonly class DirectoryPerson
{
    /** @param  list<string>  $groups  The names of the groups that the entry itself lists. */
    public function __construct(
        public string $id,
        public string $dn,
        public string $username,
        public string $name,
        public ?string $email,
        public array $groups,
        public bool $isDisabled,
    ) {}
}
