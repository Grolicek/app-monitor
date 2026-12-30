<?php

declare(strict_types=1);

namespace App\Modules\Account\Support;

use App\Core\Enums\MemberRole;

/**
 * What an owner changes about a member. A missing value leaves its part as it is.
 */
final readonly class MemberChange
{
    /**
     * @param  list<int>|null  $projectIds  Null means every project, and it counts only together with $changesProjects.
     * @param  array{isEnabled?: bool, minimumSeverity?: string, projectIds?: list<int>|null}|null  $notifications
     */
    public function __construct(
        public ?MemberRole $role = null,
        public bool $changesProjects = false,
        public ?array $projectIds = null,
        public ?bool $isBlocked = null,
        public ?array $notifications = null,
    ) {}
}
