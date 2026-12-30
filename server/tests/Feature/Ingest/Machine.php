<?php

declare(strict_types=1);

namespace Tests\Feature\Ingest;

use App\Models\Environment;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final readonly class Machine
{
    private function __construct(private TestCase $test, public Environment $environment, public string $token) {}

    public static function create(TestCase $test): self
    {
        $token = 'env_'.bin2hex(random_bytes(20));
        $environment = Environment::factory()->create(['token_hash' => Environment::hashToken($token)]);

        return new self($test, $environment, $token);
    }

    /**
     * @param  array<array-key, mixed>|string  $body
     * @param  array<string, string>  $headers
     */
    public function post(string $path, array|string $body, ?string $token = null, array $headers = []): TestResponse
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        $server['HTTP_AUTHORIZATION'] = 'Bearer '.($token ?? $this->token);

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
        }

        return $this->test->call('POST', $path, [], [], [], $server, is_array($body) ? json_encode($body) : $body);
    }

    /**
     * @param  list<mixed>  $records
     */
    public function sendRecords(array $records): TestResponse
    {
        $token = $this->post('/api/agent-auth', '{}')->assertOk()->json('token');

        return $this->post('/api/ingest/nightwatch', gzencode(json_encode(['records' => $records])), $token, ['Content-Encoding' => 'gzip']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function record(string $type, array $overrides = []): array
    {
        $fields = match ($type) {
            'request' => [
                'route_methods' => ['GET', 'HEAD'], 'route_domain' => '', 'route_path' => '/orders/{order}', 'method' => 'GET',
                'url' => 'https://shop.test/orders/5', 'status_code' => 200, 'duration' => 120_000,
            ],
            'job-attempt' => ['name' => 'App\\Jobs\\Import', 'connection' => 'redis', 'queue' => 'default', 'status' => 'processed', 'duration' => 5000, 'attempt' => 1],
            'scheduled-task' => ['name' => 'php artisan report', 'cron' => '* * * * *', 'timezone' => 'UTC', 'repeat_seconds' => 0, 'status' => 'processed', 'duration' => 9000],
            'exception' => ['class' => 'DomainException', 'message' => 'Order 7 has no customer', 'file' => 'app/Orders.php', 'line' => 8, 'trace' => '[]', 'handled' => false],
            default => [],
        };

        return ['v' => 1, 't' => $type, 'timestamp' => microtime(true) - 1, 'deploy' => '', 'server' => 'web-1', 'trace_id' => 'trace-1', 'user' => '', ...$fields, ...$overrides];
    }
}
