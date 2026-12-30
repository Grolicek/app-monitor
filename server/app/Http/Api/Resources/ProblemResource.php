<?php

declare(strict_types=1);

namespace App\Http\Api\Resources;

use App\Http\Api\Support\Format;
use App\Models\Problem;
use App\Models\ProblemActivity;

final class ProblemResource
{
    private const array CONTEXT_TEXTS = ['message', 'exceptionClass', 'file'];

    /** @return array<string, mixed> */
    public static function summary(Problem $problem): array
    {
        return [
            'id' => $problem->id,
            'title' => $problem->title,
            'kind' => $problem->kind->value,
            'severity' => $problem->severity->value,
            'state' => $problem->state->value,
            'occurrences' => $problem->occurrences,
            'regressions' => $problem->regressions,
            'firstSeenAt' => Format::time($problem->first_seen_at),
            'lastSeenAt' => Format::time($problem->last_seen_at),
            'openedAt' => Format::time($problem->opened_at),
            'place' => PlaceResource::of($problem->environment),
            'service' => $problem->service === null ? null : ['id' => $problem->service->id, 'name' => $problem->service->name],
            'owner' => AccountResource::person($problem->owner),
            'issue' => $problem->issue === null ? null : [
                'url' => $problem->issue->url,
                'externalId' => $problem->issue->external_id,
                'isOpen' => $problem->issue->is_open,
            ],
            'affected' => (int) $problem->getAttribute('children_count'),
        ];
    }

    /**
     * @param  list<array{startsAt: string|null, count: int}>  $histogram
     * @param  array{act: bool, createIssue: bool, proposeFix: bool}  $can
     * @return array<string, mixed>
     */
    public static function detail(Problem $problem, array $histogram, array $can): array
    {
        return [
            ...self::summary($problem),
            'release' => $problem->release,
            'mutedUntil' => Format::time($problem->muted_until),
            'resolvedAt' => Format::time($problem->resolved_at),
            'context' => (object) self::context($problem->context),
            'histogram' => $histogram,
            'children' => array_values($problem->children->map(self::summary(...))->all()),
            'parent' => $problem->parent === null ? null : self::summary($problem->parent),
            'activities' => array_values($problem->activities->map(self::activity(...))->all()),
            'can' => $can,
        ];
    }

    /** @return array<string, mixed> */
    private static function activity(ProblemActivity $activity): array
    {
        return [
            'id' => $activity->id,
            'type' => $activity->type->value,
            'user' => AccountResource::person($activity->user),
            'data' => (object) $activity->data,
            'createdAt' => Format::time($activity->created_at),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private static function context(array $context): array
    {
        $shown = [];

        foreach (self::CONTEXT_TEXTS as $key) {
            if (is_string($context[$key] ?? null) && $context[$key] !== '') {
                $shown[$key] = $context[$key];
            }
        }

        if (is_numeric($context['line'] ?? null)) {
            $shown['line'] = (int) $context['line'];
        }

        if (is_array($context['trace'] ?? null) && $context['trace'] !== []) {
            $shown['trace'] = array_values(array_map(self::frame(...), array_filter($context['trace'], is_array(...))));
        }

        if (is_array($context['facts'] ?? null) && $context['facts'] !== []) {
            $shown['facts'] = array_values(array_map(self::fact(...), array_filter($context['facts'], is_array(...))));
        }

        return $shown;
    }

    /**
     * @param  array<string, mixed>  $frame
     * @return array<string, mixed>
     */
    private static function frame(array $frame): array
    {
        $code = is_array($frame['code'] ?? null) ? array_filter($frame['code'], is_string(...)) : [];

        return [
            'file' => self::text($frame['file'] ?? null),
            'source' => self::text($frame['source'] ?? null),
            'code' => $code === [] ? null : (object) $code,
            'isApplication' => (bool) ($frame['isApplication'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $fact
     * @return array{label: string, value: string}
     */
    private static function fact(array $fact): array
    {
        return ['label' => self::text($fact['label'] ?? null), 'value' => self::text($fact['value'] ?? null)];
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
