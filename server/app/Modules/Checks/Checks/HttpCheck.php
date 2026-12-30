<?php

declare(strict_types=1);

namespace App\Modules\Checks\Checks;

use App\Core\Contracts\Check;
use App\Core\Contracts\DescribesFields;
use App\Core\Data\CheckResult;
use App\Core\Enums\ServiceStatus;
use App\Modules\Checks\Http\PageFetcher;

final readonly class HttpCheck implements Check, DescribesFields
{
    private const int DEFAULT_STATUS = 200;

    public const int DEFAULT_TIMEOUT_SECONDS = 10;

    public function __construct(private PageFetcher $fetcher) {}

    public static function key(): string
    {
        return 'http';
    }

    public static function rules(): array
    {
        return [
            'url' => ['required', 'url:http,https', 'max:2000'],
            'expectedStatus' => ['nullable', 'integer', 'between:100,599'],
            'expectedText' => ['nullable', 'string', 'max:500'],
            'timeoutSeconds' => ['nullable', 'integer', 'between:1,30'],
        ];
    }

    public static function fields(): array
    {
        return [
            'expectedStatus' => ['default' => self::DEFAULT_STATUS],
            'timeoutSeconds' => ['default' => self::DEFAULT_TIMEOUT_SECONDS],
        ];
    }

    public function run(array $config): CheckResult
    {
        $expectedStatus = (int) ($config['expectedStatus'] ?? self::DEFAULT_STATUS);
        $expectedText = (string) ($config['expectedText'] ?? '');
        $expectsRedirect = $expectedStatus >= 300 && $expectedStatus < 400;
        $page = $this->fetcher->fetch(
            (string) $config['url'],
            (int) ($config['timeoutSeconds'] ?? self::DEFAULT_TIMEOUT_SECONDS),
            followRedirects: ! $expectsRedirect,
        );
        $details = ['statusCode' => $page->status];

        if ($page->status !== $expectedStatus) {
            return new CheckResult(
                ServiceStatus::Critical,
                __('Answered with status :status, expected :expected.', ['status' => $page->status, 'expected' => $expectedStatus]),
                $page->durationMilliseconds,
                $details,
            );
        }

        if ($expectedText !== '' && ! str_contains($page->body, $expectedText)) {
            return new CheckResult(
                ServiceStatus::Critical,
                __('Answered with status :status, but the expected text is missing.', ['status' => $page->status]),
                $page->durationMilliseconds,
                $details,
            );
        }

        return new CheckResult(
            ServiceStatus::Ok,
            __('Answered with status :status in :duration ms.', ['status' => $page->status, 'duration' => $page->durationMilliseconds]),
            $page->durationMilliseconds,
            $details,
        );
    }
}
