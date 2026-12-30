<?php

declare(strict_types=1);

namespace App\Modules\SelfCheck;

use Carbon\CarbonImmutable;

/**
 * Something about the monitor itself that an owner has to know.
 */
final readonly class Finding
{
    public const string DEBUG = 'debug';

    public const string SCHEDULER = 'scheduler';

    public const string QUEUE = 'queue';

    public const string CHECKS = 'checks';

    /** Its time is the end of the certificate, and no time means that the certificate cannot be read. */
    public const string MAIL_CERTIFICATE = 'mail_certificate';

    public const string CHANNEL = 'channel';

    public function __construct(public string $key, public ?CarbonImmutable $since = null) {}
}
