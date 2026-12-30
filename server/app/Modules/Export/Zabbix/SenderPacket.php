<?php

declare(strict_types=1);

namespace App\Modules\Export\Zabbix;

use RuntimeException;

/** Frame of the Zabbix sender protocol, which is a mark, a version byte and two little endian lengths before the JSON. */
final class SenderPacket
{
    public const int HEADER_BYTES = 13;

    private const string MARK = "ZBXD\x01";

    private const int MAXIMUM_ANSWER_BYTES = 65_536;

    public static function encode(string $json): string
    {
        return self::MARK.pack('VV', strlen($json), 0).$json;
    }

    public static function answerLength(string $header): int
    {
        if (strlen($header) !== self::HEADER_BYTES || ! str_starts_with($header, self::MARK)) {
            throw new RuntimeException('The receiver did not answer with the Zabbix protocol.');
        }

        $lengths = unpack('Vdata/Vreserved', $header, strlen(self::MARK));

        if ($lengths === false || $lengths['data'] > self::MAXIMUM_ANSWER_BYTES) {
            throw new RuntimeException('The answer of the receiver is too long.');
        }

        return $lengths['data'];
    }
}
