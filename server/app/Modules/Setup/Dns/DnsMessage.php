<?php

declare(strict_types=1);

namespace App\Modules\Setup\Dns;

use UnexpectedValueException;

/**
 * Writes a question and reads its answer. The answer may come from anybody, so every length is checked.
 */
final class DnsMessage
{
    private const int HEADER_BYTES = 12;

    private const int INTERNET = 1;

    private const int OPTIONS_TYPE = 41;

    private const int LARGEST_ANSWER_BYTES = 1232;

    private const int MOST_POINTERS = 20;

    private const int MOST_RECORDS = 40;

    private int $position = 0;

    private function __construct(private readonly string $bytes) {}

    public static function question(int $id, string $name, DnsType $type): string
    {
        $labels = implode('', array_map(fn (string $label): string => chr(strlen($label)).$label, explode('.', $name)));

        return pack('n6', $id, 0x0100, 1, 0, 0, 1)
            .$labels."\0".pack('n2', $type->value, self::INTERNET)
            ."\0".pack('n2Nn', self::OPTIONS_TYPE, self::LARGEST_ANSWER_BYTES, 0, 0);
    }

    /**
     * @return list<DnsRecord>|null Null when these bytes do not answer the question.
     */
    public static function answer(string $bytes, int $id, string $name, DnsType $type): ?array
    {
        try {
            return (new self($bytes))->read($id, $name, $type);
        } catch (UnexpectedValueException) {
            return null;
        }
    }

    /** @return list<DnsRecord>|null */
    private function read(int $id, string $name, DnsType $type): ?array
    {
        [$receivedId, $flags, $questions, $answers] = [$this->number(), $this->number(), $this->number(), $this->number()];
        $this->position = self::HEADER_BYTES;
        $isAnswer = ($flags & 0x8000) !== 0;

        if ($receivedId !== $id || ! $isAnswer || $questions !== 1) {
            return null;
        }

        if ($this->name() !== strtolower($name) || $this->number() !== $type->value || $this->number() !== self::INTERNET) {
            return null;
        }

        $records = [];

        for ($count = 0; $count < min($answers, self::MOST_RECORDS); $count++) {
            $record = $this->record($type);

            if ($record !== null) {
                $records[] = $record;
            }
        }

        return $records;
    }

    private function record(DnsType $wanted): ?DnsRecord
    {
        $this->name();
        $type = $this->number();
        $class = $this->number();
        $this->take(4);
        $length = $this->number();
        $end = $this->position + $length;

        if ($end > strlen($this->bytes)) {
            throw new UnexpectedValueException('The record is cut off');
        }

        $record = $type === $wanted->value && $class === self::INTERNET ? $this->content($wanted, $length) : null;
        $this->position = $end;

        return $record;
    }

    private function content(DnsType $type, int $length): ?DnsRecord
    {
        return match ($type) {
            DnsType::A => $length === 4 ? DnsRecord::to((string) inet_ntop($this->take(4))) : null,
            DnsType::Cname => DnsRecord::to($this->name()),
            DnsType::Mx => $this->withPriority(),
            DnsType::Srv => $this->service(),
        };
    }

    private function withPriority(): ?DnsRecord
    {
        $priority = $this->number();

        return DnsRecord::to($this->name(), $priority);
    }

    private function service(): ?DnsRecord
    {
        [$priority, $weight, $port] = [$this->number(), $this->number(), $this->number()];

        return DnsRecord::to($this->name(), $priority, $weight, $port);
    }

    /**
     * A name may point back into the message, and a hostile one could point in a circle.
     */
    private function name(): string
    {
        $labels = [];
        $continueAt = null;
        $pointers = 0;

        while (($length = ord($this->take(1))) !== 0) {
            if ($length >= 0xC0) {
                $target = (($length & 0x3F) << 8) | ord($this->take(1));
                $continueAt ??= $this->position;
                $this->position = $target;

                if (++$pointers > self::MOST_POINTERS) {
                    throw new UnexpectedValueException('The name points in a circle');
                }

                continue;
            }

            $labels[] = $this->label($length);
        }

        $this->position = $continueAt ?? $this->position;

        return strtolower(implode('.', $labels));
    }

    /**
     * A dot inside a label would read like two labels, so it becomes a character that no host name has.
     */
    private function label(int $length): string
    {
        return str_replace('.', '?', $this->take($length));
    }

    private function number(): int
    {
        $bytes = $this->take(2);

        return (ord($bytes[0]) << 8) | ord($bytes[1]);
    }

    private function take(int $length): string
    {
        if ($this->position + $length > strlen($this->bytes)) {
            throw new UnexpectedValueException('The message is cut off');
        }

        $bytes = substr($this->bytes, $this->position, $length);
        $this->position += $length;

        return $bytes;
    }
}
