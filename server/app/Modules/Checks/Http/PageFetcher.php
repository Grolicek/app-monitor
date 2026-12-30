<?php

declare(strict_types=1);

namespace App\Modules\Checks\Http;

use App\Core\Http\BoundedSink;
use App\Core\Http\SafeAddress;
use App\Modules\Checks\CheckFailure;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

final readonly class PageFetcher
{
    private const int MAXIMUM_REDIRECTS = 5;

    private const int MAXIMUM_BODY_BYTES = 1_000_000;

    public function __construct(private SafeAddress $safeAddress) {}

    /**
     * Follow redirects one by one and verify every address on the way.
     *
     * @throws CheckFailure
     */
    public function fetch(string $url, int $timeoutSeconds, string $accept = '*/*', bool $followRedirects = true): FetchedPage
    {
        $startedAt = hrtime(true);

        for ($redirects = 0; $redirects <= self::MAXIMUM_REDIRECTS; $redirects++) {
            $elapsedSeconds = (hrtime(true) - $startedAt) / 1e9;
            $response = $this->request($url, max(1.0, $timeoutSeconds - $elapsedSeconds), $accept);
            $location = $response->header('Location');

            if (! $followRedirects || ! $response->redirect() || $location === '') {
                return new FetchedPage(
                    $response->status(),
                    $response->body(),
                    (int) round((hrtime(true) - $startedAt) / 1e6),
                );
            }

            $url = $this->resolve($url, $location);
        }

        throw new CheckFailure(__('The address redirects too many times.'));
    }

    private function request(string $url, float $timeoutSeconds, string $accept): Response
    {
        try {
            return $this->safeAddress->client($url)
                ->withUserAgent('monitor')
                ->accept($accept)
                ->connectTimeout($timeoutSeconds)
                ->timeout($timeoutSeconds)
                ->sink(BoundedSink::open(self::MAXIMUM_BODY_BYTES))
                ->get($url);
        } catch (InvalidArgumentException $exception) {
            throw new CheckFailure($exception->getMessage());
        } catch (ConnectionException $exception) {
            throw new CheckFailure($this->reason($exception->getMessage()));
        }
    }

    private function resolve(string $url, string $location): string
    {
        try {
            return (string) UriResolver::resolve(new Uri($url), new Uri($location));
        } catch (InvalidArgumentException) {
            throw new CheckFailure(__('The address redirects to an invalid address.'));
        }
    }

    private function reason(string $message): string
    {
        preg_match('/cURL error (\d+)/', $message, $matches);

        return match ((int) ($matches[1] ?? 0)) {
            6 => __('The host name cannot be resolved.'),
            7 => __('The connection was refused.'),
            28 => __('No answer arrived in time.'),
            35, 51, 58, 60, 83 => __('The secure connection failed, for example because of an invalid certificate.'),
            default => __('The connection failed.'),
        };
    }
}
