<?php

declare(strict_types=1);

namespace App\Modules\System\Audit;

use App\Models\AuditEntry;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Remembers who changed what. Names are kept as text, so an entry stays readable after its records are gone.
 */
final class AuditLog
{
    private const string SECRET_NAME = '/(secret|password|passphrase|token|key|recovery_?codes|watchdogUrl)$/i';

    private const int LONGEST_NAME = 255;

    private const int LONGEST_VALUE = 500;

    /**
     * @param  bool  $isByServer  Nobody asked for it, even when a person happens to be signed in.
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes  The value before and after of each field. A secret is recorded as changed only.
     */
    public static function record(string $action, ?Model $subject = null, array $changes = [], ?Workspace $workspace = null, bool $isByServer = false): void
    {
        $actor = $isByServer ? null : Auth::user();
        $isPerson = $actor instanceof User;

        AuditEntry::query()->create([
            'workspace_id' => $workspace?->id,
            'actor_id' => $isPerson ? $actor->id : null,
            'actor_name' => $isPerson ? self::short($actor->name) : null,
            'action' => $action,
            'subject_type' => $subject === null ? null : Str::snake(class_basename($subject)),
            'subject_id' => $subject === null ? null : (string) $subject->getKey(),
            'subject_name' => $subject === null ? null : self::nameOf($subject),
            'person_id' => self::personOf($subject),
            'changes' => self::readable($changes),
            'ip' => $isByServer || app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]);
    }

    private static function nameOf(Model $subject): string
    {
        if ($subject instanceof Membership) {
            return self::short($subject->user->name);
        }

        $name = $subject->getAttributes()['name'] ?? null;

        return self::short(is_string($name) ? $name : (string) $subject->getKey());
    }

    /**
     * The person an entry is about, unless the person was deleted just before.
     */
    private static function personOf(?Model $subject): ?int
    {
        return match (true) {
            $subject instanceof Membership => $subject->user_id,
            $subject instanceof User && $subject->exists => $subject->id,
            default => null,
        };
    }

    /**
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    private static function readable(array $changes): array
    {
        $rows = [];

        foreach ($changes as $field => [$before, $after]) {
            $isSecret = preg_match(self::SECRET_NAME, $field) === 1;
            $rows[] = [
                'field' => $field,
                'before' => $isSecret ? null : self::plain($before),
                'after' => $isSecret ? null : self::plain($after),
            ];
        }

        return $rows;
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format(DATE_ATOM),
            is_string($value) => Str::limit($value, self::LONGEST_VALUE),
            is_array($value) => array_map(self::plain(...), $value),
            default => $value,
        };
    }

    private static function short(string $name): string
    {
        return mb_substr($name, 0, self::LONGEST_NAME);
    }
}
