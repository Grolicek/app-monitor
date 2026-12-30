<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

/**
 * What is known about the cause of a problem.
 */
final readonly class Explanation
{
    /**
     * @param  string|null  $fingerprint  The problem behind it.
     * @param  bool  $isAwaited  The applications named a cause that has not arrived yet.
     */
    public function __construct(public ?string $fingerprint = null, public bool $isAwaited = false) {}
}
