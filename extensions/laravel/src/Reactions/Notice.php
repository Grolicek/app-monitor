<?php

declare(strict_types=1);

namespace Monitor\Laravel\Reactions;

use Monitor\Laravel\Reactions\Events\ProblemEvent;
use Monitor\Laravel\Reactions\Events\ProblemOpened;
use Monitor\Laravel\Reactions\Events\ProblemReopened;
use Monitor\Laravel\Reactions\Events\ProblemResolved;
use Monitor\Laravel\Reactions\Events\ProblemWorsened;

/**
 * Reads the body of a webhook, of which only the event and the id and title of the problem are required.
 */
final class Notice
{
    /** @var array<string, class-string<ProblemEvent>> */
    private const array EVENTS = [
        'opened' => ProblemOpened::class,
        'worsened' => ProblemWorsened::class,
        'reopened' => ProblemReopened::class,
        'resolved' => ProblemResolved::class,
    ];

    public static function read(string $body): ?ProblemEvent
    {
        $notice = json_decode($body, true, 16);

        if (! is_array($notice) || ! is_string($notice['event'] ?? null) || ! is_array($notice['problem'] ?? null)) {
            return null;
        }

        $event = self::EVENTS[$notice['event']] ?? null;
        $problem = $notice['problem'];
        $place = is_array($notice['place'] ?? null) ? $notice['place'] : [];

        if ($event === null || ! is_int($problem['id'] ?? null) || ! is_string($problem['title'] ?? null)) {
            return null;
        }

        return new $event(
            new Problem(
                id: $problem['id'],
                title: $problem['title'],
                kind: self::text($problem, 'kind'),
                severity: self::text($problem, 'severity'),
                state: self::text($problem, 'state'),
                occurrences: is_int($problem['occurrences'] ?? null) ? $problem['occurrences'] : null,
                url: self::text($problem, 'url'),
            ),
            new Place(
                project: self::text($place, 'project'),
                environment: self::text($place, 'environment'),
                service: self::text($place, 'service'),
            ),
        );
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function text(array $values, string $key): ?string
    {
        return is_string($values[$key] ?? null) ? $values[$key] : null;
    }
}
