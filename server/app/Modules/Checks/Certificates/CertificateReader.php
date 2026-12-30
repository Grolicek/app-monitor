<?php

declare(strict_types=1);

namespace App\Modules\Checks\Certificates;

use App\Modules\Checks\CheckFailure;
use Carbon\CarbonImmutable;

interface CertificateReader
{
    /**
     * End of the validity of the certificate that the server presents for this host name.
     *
     * @throws CheckFailure
     */
    public function expiresAt(string $host, int $port, int $timeoutSeconds): CarbonImmutable;
}
