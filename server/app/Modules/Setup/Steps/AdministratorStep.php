<?php

declare(strict_types=1);

namespace App\Modules\Setup\Steps;

use App\Core\Enums\ServiceStatus;
use App\Modules\System\Administrators;

final readonly class AdministratorStep implements SetupStep
{
    public function __construct(private Administrators $administrators) {}

    public static function key(): string
    {
        return 'administrator';
    }

    public static function isRequired(): bool
    {
        return true;
    }

    public function isDone(): bool
    {
        return $this->administrators->local()->exists();
    }

    public function check(): StepCheck
    {
        $names = $this->administrators->local()->orderBy('id')->limit(3)->pluck('name');

        return $names->isEmpty()
            ? new StepCheck(ServiceStatus::Critical, __('No administrator has a password of this server. When the directory or the provider is down, nobody can enter.'))
            : new StepCheck(ServiceStatus::Ok, __('Can always enter with a password of this server: :names', ['names' => $names->implode(', ')]));
    }
}
