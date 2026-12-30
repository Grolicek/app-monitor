<?php

declare(strict_types=1);

namespace App\Modules\Ingest\Reading;

/**
 * Finds the readable records in a batch that is no valid JSON. Every record starts with its type, optionally after its
 * version, so the text splits at these starts and each byte is read a fixed number of times.
 */
final class BatchRepair
{
    private const string RECORD_START = '/(?<=[\[,])\s*\{\s*"(?:v"\s*:\s*\d{1,9}\s*,\s*"t|t)"\s*:\s*"/';

    /**
     * @return list<array<string, mixed>>
     */
    public function records(string $json, int $maximumDepth): array
    {
        preg_match_all(self::RECORD_START, $json, $matches, PREG_OFFSET_CAPTURE);
        $starts = array_column($matches[0], 1);
        $records = [];

        foreach ($starts as $index => $start) {
            $end = $starts[$index + 1] ?? strlen($json);
            $record = $this->record(substr($json, $start, $end - $start), $maximumDepth);

            if ($record !== null) {
                $records[] = $record;
            }
        }

        return $records;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function record(string $piece, int $maximumDepth): ?array
    {
        $candidate = trim($piece, ", \t\r\n");
        $record = json_decode($candidate, true, $maximumDepth, JSON_INVALID_UTF8_SUBSTITUTE);

        if (! is_array($record)) {
            $record = json_decode($this->firstObject($candidate), true, $maximumDepth, JSON_INVALID_UTF8_SUBSTITUTE);
        }

        return is_array($record) ? $record : null;
    }

    /**
     * Cut the text behind the brace that closes its first object.
     */
    private function firstObject(string $text): string
    {
        $length = strlen($text);
        $depth = 0;

        for ($position = 0; $position < $length; $position++) {
            $position += strcspn($text, '"{}', $position);
            $character = $text[$position] ?? '';

            if ($character === '"') {
                $position = $this->endOfString($text, $position);
            } elseif ($character === '{') {
                $depth++;
            } elseif ($character === '}') {
                $depth--;
            }

            if ($character === '}' && $depth === 0) {
                return substr($text, 0, $position + 1);
            }
        }

        return '';
    }

    private function endOfString(string $text, int $start): int
    {
        $length = strlen($text);

        for ($position = $start + 1; $position < $length; $position++) {
            $position += strcspn($text, '"\\', $position);

            if (($text[$position] ?? '"') === '"') {
                return $position;
            }

            $position++;
        }

        return $length;
    }
}
