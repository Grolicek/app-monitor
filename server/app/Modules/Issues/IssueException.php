<?php

declare(strict_types=1);

namespace App\Modules\Issues;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A failure with a message that is safe to show to a person. */
final class IssueException extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(422, $message);
    }
}
