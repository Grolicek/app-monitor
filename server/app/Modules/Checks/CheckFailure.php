<?php

declare(strict_types=1);

namespace App\Modules\Checks;

use RuntimeException;

/** A measurement that failed, with a message that is safe to show. */
final class CheckFailure extends RuntimeException {}
