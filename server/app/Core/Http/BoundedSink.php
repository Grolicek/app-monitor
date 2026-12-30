<?php

declare(strict_types=1);

namespace App\Core\Http;

use php_user_filter;
use RuntimeException;

/** Keeps the first bytes of an answer and drops the rest, so a hostile server cannot fill the memory or the disk. */
final class BoundedSink extends php_user_filter
{
    private const string FILTER = 'monitor.bounded';

    private int $remaining = 0;

    /**
     * @return resource
     */
    public static function open(int $maximumBytes)
    {
        if (! in_array(self::FILTER, stream_get_filters(), true)) {
            stream_filter_register(self::FILTER, self::class);
        }

        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new RuntimeException('A temporary stream cannot be opened.');
        }

        stream_filter_append($stream, self::FILTER, STREAM_FILTER_WRITE, $maximumBytes);

        return $stream;
    }

    public function onCreate(): bool
    {
        $this->remaining = (int) $this->params;

        return true;
    }

    /**
     * @param  resource  $in
     * @param  resource  $out
     * @param  int  $consumed
     */
    public function filter($in, $out, &$consumed, bool $closing): int
    {
        while ($bucket = stream_bucket_make_writeable($in)) {
            $consumed += $bucket->datalen;
            $bucket->data = substr($bucket->data, 0, $this->remaining);
            $bucket->datalen = strlen($bucket->data);
            $this->remaining -= $bucket->datalen;
            stream_bucket_append($out, $bucket);
        }

        return PSFS_PASS_ON;
    }
}
