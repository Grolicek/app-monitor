<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Sources\Records;

use App\Core\Data\IncomingEvent;
use App\Modules\Ingest\Reading\Fields;

interface RecordReader
{
    /**
     * Translate one record, or return null when a required part is missing.
     */
    public function read(Fields $record): ?IncomingEvent;
}
