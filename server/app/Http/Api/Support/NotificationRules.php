<?php

declare(strict_types=1);

namespace App\Http\Api\Support;

use App\Core\Enums\Severity;
use Illuminate\Validation\Rule;

/** The rules of the personal mail settings, which an owner sends inside a member and a person sends alone. */
final class NotificationRules
{
    /** @return array<string, list<mixed>> */
    public static function under(string $prefix = ''): array
    {
        return [
            "{$prefix}isEnabled" => ['sometimes', 'boolean'],
            "{$prefix}minimumSeverity" => ['sometimes', Rule::enum(Severity::class)],
            ...self::projectList("{$prefix}projectIds"),
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function projectList(string $field): array
    {
        return [
            $field => ['sometimes', 'nullable', 'list', 'max:500'],
            "{$field}.*" => ['integer', 'distinct', 'max_digits:18'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{isEnabled?: bool, minimumSeverity?: string, projectIds?: list<int>|null}
     */
    public static function typed(array $input): array
    {
        if (isset($input['isEnabled'])) {
            $input['isEnabled'] = (bool) $input['isEnabled'];
        }

        if (isset($input['projectIds'])) {
            $input['projectIds'] = self::ids($input['projectIds']);
        }

        return $input;
    }

    /**
     * @param  list<mixed>|null  $ids
     * @return list<int>|null
     */
    public static function ids(?array $ids): ?array
    {
        return $ids === null ? null : array_map(intval(...), $ids);
    }
}
