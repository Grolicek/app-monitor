<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

use App\Core\Http\BoundedSink;
use App\Core\Http\SafeAddress;
use App\Modules\Issues\IssueException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriComparator;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

final readonly class TrackerClient
{
    private const int CONNECT_SECONDS = 5;

    private const int TIMEOUT_SECONDS = 15;

    private const int MAXIMUM_ANSWER_BYTES = 2_000_000;

    private const int MAXIMUM_MOVES = 3;

    public function __construct(private SafeAddress $safeAddress) {}

    /**
     * A redirect is refused, because it would hand the token to an address nobody chose.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     * @param  list<int>  $acceptedFailures
     */
    public function send(string $method, string $url, array $headers, array $body = [], array $acceptedFailures = []): Response
    {
        return $this->accept($this->request($method, $url, $headers, $body), $acceptedFailures);
    }

    /**
     * Reach an existing issue and follow it when it moved to another place of the same tracker.
     *
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     * @param  list<int>  $acceptedFailures
     */
    public function sendToIssue(
        string $interfaceUrl,
        string $method,
        string $url,
        array $headers,
        array $body = [],
        array $acceptedFailures = [],
    ): Response {
        $response = $this->request($method, $url, $headers, $body);

        for ($moves = 0; $moves < self::MAXIMUM_MOVES && $response->redirect(); $moves++) {
            $url = $this->newPlace($interfaceUrl, $url, $response->header('Location'));

            if ($url === null) {
                break;
            }

            $response = $this->request($method, $url, $headers, $body);
        }

        return $this->accept($response, $acceptedFailures);
    }

    private function newPlace(string $interfaceUrl, string $currentUrl, string $location): ?string
    {
        if ($location === '') {
            return null;
        }

        try {
            $interface = new Uri($interfaceUrl);
            $target = UriResolver::resolve(new Uri($currentUrl), new Uri($location));
        } catch (MalformedUriException) {
            return null;
        }

        $isSameTracker = ! UriComparator::isCrossOrigin($interface, $target)
            && $target->getUserInfo() === ''
            && str_starts_with($target->getPath(), rtrim($interface->getPath(), '/').'/')
            && str_contains($target->getPath(), '/issues/');

        return $isSameTracker ? (string) $target : null;
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     */
    private function request(string $method, string $url, array $headers, array $body): Response
    {
        try {
            $client = $this->safeAddress->client($url);
        } catch (InvalidArgumentException) {
            throw new IssueException(__('The address of the tracker is not allowed.'));
        }

        try {
            return $client
                ->withHeaders($headers)
                ->withUserAgent('monitor')
                ->acceptJson()
                ->connectTimeout(self::CONNECT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->sink(BoundedSink::open(self::MAXIMUM_ANSWER_BYTES))
                ->send($method, $url, $body === [] ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw new IssueException(__('The tracker could not be reached.'));
        }
    }

    /**
     * @param  list<int>  $acceptedFailures
     */
    private function accept(Response $response, array $acceptedFailures): Response
    {
        if ($response->successful() || in_array($response->status(), $acceptedFailures, true)) {
            return $response;
        }

        throw new IssueException($this->reason($response->status()));
    }

    private function reason(int $status): string
    {
        return match (true) {
            $status >= 300 && $status < 400 => __('The address of the tracker redirects. Enter the final address.'),
            $status === 401 => __('The tracker refused the token.'),
            $status === 403 => __('The token is not allowed to do this, or the tracker limits its requests.'),
            $status === 404 => __('The tracker does not know this project, or the token cannot see it.'),
            $status === 410 => __('Issues are turned off in this project, or the issue was deleted.'),
            $status === 429 => __('The tracker received too many requests. Try again later.'),
            default => __('The tracker answered with status :status.', ['status' => $status]),
        };
    }
}
