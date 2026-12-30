<?php

declare(strict_types=1);

namespace App\Modules\Problems\Detectors;

use App\Models\Environment;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;

/**
 * Collects labelled values in the language and the timezone of the workspace. Applications send some of them freely, so
 * a value that is missing or no plain text is left out.
 */
final class Facts
{
    /** @var list<array{label: string, value: string}> */
    private array $facts = [];

    private function __construct(private readonly string $timezone, private readonly string $locale) {}

    public static function of(Environment $environment): self
    {
        $workspace = $environment->project->workspace;

        return new self($workspace->timezone, $workspace->locale);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public function text(string $name, mixed $value, array $replace = []): self
    {
        $text = is_bool($value) ? var_export($value, true) : self::scalarText($value);

        if ($text !== '') {
            $this->facts[] = ['label' => __("problems.fact.{$name}", $replace, $this->locale), 'value' => $text];
        }

        return $this;
    }

    public function time(string $name, ?CarbonInterface $moment): self
    {
        $format = __('problems.time_format', [], $this->locale);

        return $this->text($name, $moment?->toImmutable()->setTimezone($this->timezone)->locale($this->locale)->isoFormat($format));
    }

    public function duration(string $name, int|float $seconds): self
    {
        $interval = CarbonInterval::milliseconds((int) round($seconds * 1000))->cascade()->locale($this->locale);
        $isShort = $seconds < 10;

        return $this->text($name, $isShort
            ? $this->number($seconds).' s'
            : $interval->forHumans(['parts' => 2, 'minimumUnit' => 'second']));
    }

    public function percent(string $name, float $percent): self
    {
        return $this->text($name, __('problems.percent', ['value' => $this->number($percent)], $this->locale));
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    public function all(): array
    {
        return $this->facts;
    }

    private static function scalarText(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function number(int|float $number): string
    {
        $text = rtrim(rtrim(number_format($number, 1, '.', ''), '0'), '.');

        return str_replace('.', __('problems.decimal_mark', [], $this->locale), $text);
    }
}
