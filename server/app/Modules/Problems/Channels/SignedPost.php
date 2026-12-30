<?php

declare(strict_types=1);

namespace App\Modules\Problems\Channels;

use App\Core\Http\SafeAddress;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use InvalidArgumentException;

final readonly class SignedPost
{
    public function __construct(private SafeAddress $addresses) {}

    /**
     * @param  array<string, string>  $headers
     */
    public function send(string $url, string $body, array $headers): void
    {
        try {
            $response = $this->addresses->client($url)
                ->withHeaders($headers)
                ->withBody($body, 'application/json')
                ->post($url);
        } catch (InvalidArgumentException $exception) {
            throw new DeliveryFailed($exception->getMessage());
        } catch (ConnectionException|RequestException) {
            throw DeliveryFailed::unreachable();
        }

        if (! $response->successful()) {
            throw DeliveryFailed::forStatus($response->status());
        }
    }
}
