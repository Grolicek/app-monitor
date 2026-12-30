<?php

declare(strict_types=1);

use App\Modules\Updates\ForeignText;
use App\Modules\Updates\UpdateWindow;
use App\Modules\Updates\Version;
use Carbon\CarbonImmutable;

it('orders versions by the rules of semantic versioning', function (): void {
    $ascending = ['1.0.0-alpha', '1.0.0-alpha.1', '1.0.0-alpha.beta', '1.0.0-beta.2', '1.0.0-beta.11', '1.0.0-rc.1', '1.0.0', '1.0.1', '1.9.0', '1.10.0', '2.0.0'];

    foreach ($ascending as $position => $text) {
        foreach ($ascending as $otherPosition => $other) {
            expect(Version::parse($text)->isNewerThan(Version::parse($other)))->toBe($position > $otherPosition, "{$text} and {$other}");
        }
    }

    expect(Version::parse('1.0.0+build.2')->isNewerThan(Version::parse('1.0.0+build.1')))->toBeFalse();
});

it('refuses what is no version', function (string $text): void {
    expect(Version::parse($text))->toBeNull();
})->with(['', 'dev', 'latest', 'v1.0.0', '1.0', '1.0.0.0', '01.0.0', '1.0.0-', '1.0.0-01', "1.0.0\n", '1.0.0;id', '9999999999.0.0', '1.0.0-'.str_repeat('a', 80)]);

it('opens and closes the window', function (array $window, string $time, bool $isOpen): void {
    expect((new UpdateWindow(...$window))->isOpen(CarbonImmutable::parse($time)))->toBe($isOpen);
})->with([
    'before' => [['03:00', 2, [], 'UTC'], '2027-01-04T02:59:59Z', false],
    'at the start' => [['03:00', 2, [], 'UTC'], '2027-01-04T03:00:00Z', true],
    'at the end' => [['03:00', 2, [], 'UTC'], '2027-01-04T05:00:00Z', false],
    'in the time zone' => [['03:00', 2, [], 'Europe/Bratislava'], '2027-01-04T02:30:00Z', true],
    'after midnight of a chosen day' => [['23:00', 3, [1], 'UTC'], '2027-01-05T01:59:00Z', true],
    'after midnight of another day' => [['23:00', 3, [2], 'UTC'], '2027-01-05T01:00:00Z', false],
    'Sunday into Monday' => [['23:00', 3, [7], 'UTC'], '2027-01-04T00:30:00Z', true],
    'the whole day' => [['03:00', 24, [], 'UTC'], '2027-01-04T02:59:00Z', true],
    'a start that the clock skips' => [['02:30', 1, [], 'Europe/Bratislava'], '2027-03-28T01:45:00Z', true],
    'its end' => [['02:30', 1, [], 'Europe/Bratislava'], '2027-03-28T02:30:00Z', false],
    'an hour that comes twice, first' => [['02:30', 1, [], 'Europe/Bratislava'], '2027-10-31T00:45:00Z', false],
    'an hour that comes twice, second' => [['02:30', 1, [], 'Europe/Bratislava'], '2027-10-31T01:45:00Z', true],
    'real hours when the clock goes back' => [['01:00', 3, [], 'Europe/Bratislava'], '2027-10-31T01:59:00Z', true],
]);

it('finds the next start', function (array $window, string $time, string $expected): void {
    expect((new UpdateWindow(...$window))->nextStart(CarbonImmutable::parse($time))->toIso8601ZuluString())->toBe($expected);
})->with([
    'today' => [['03:00', 2, [], 'UTC'], '2027-01-04T01:00:00Z', '2027-01-04T03:00:00Z'],
    'tomorrow while open' => [['03:00', 2, [], 'UTC'], '2027-01-04T03:30:00Z', '2027-01-05T03:00:00Z'],
    'the same day of the next week' => [['03:00', 2, [1], 'UTC'], '2027-01-04T04:00:00Z', '2027-01-11T03:00:00Z'],
    'across the clock change' => [['03:00', 2, [], 'Europe/Bratislava'], '2027-03-27T12:00:00Z', '2027-03-28T01:00:00Z'],
    'a day ahead in the time zone' => [['00:30', 1, [2], 'Europe/Bratislava'], '2027-01-04T23:00:00Z', '2027-01-04T23:30:00Z'],
]);

it('keeps notes harmless', function (string $notes, string $expected): void {
    expect(ForeignText::notes($notes))->toBe($expected);
})->with([
    ["## New\r\n- **Fast**\n- a < b", "## New\n- **Fast**\n- a < b"],
    ['<script>alert(1)</script>ok', 'alert(1)ok'],
    ['<<b>script>x', 'script>x'],
    ['<img src=x onerror=alert(1)', 'img src=x onerror=alert(1)'],
    ['[a](javascript:alert) [b](https://example.com)', 'a [b](https://example.com)'],
    ['![p](https://example.com/p.png)', '[p](https://example.com/p.png)'],
    ['<https://example.com>', 'https://example.com'],
    ["a\x00\x1b[31mb", 'a[31mb'],
]);
