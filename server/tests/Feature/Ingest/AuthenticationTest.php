<?php

declare(strict_types=1);

use App\Models\Environment;
use Tests\Feature\Ingest\Machine;

beforeEach(function (): void {
    $this->machine = Machine::create($this);
});

it('signs in the official agent', function (): void {
    config(['app.url' => 'https://monitor.test/']);

    $this->machine->post('/api/agent-auth', '{}')
        ->assertOk()
        ->assertJson(['expires_in' => 3600, 'refresh_in' => 3000, 'ingest_url' => 'https://monitor.test/api/ingest/nightwatch'])
        ->assertJsonPath('token', fn (string $token): bool => ! str_contains($token, $this->machine->token)
            && ! str_contains($token, $this->machine->environment->token_hash));
});

it('stops an agent with a wrong token', function (string $token): void {
    $this->machine->post('/api/agent-auth', '{}', $token)
        ->assertUnauthorized()
        ->assertJson(['stop' => true, 'refresh_in' => 300]);
})->with(['wrong', '', "a\0b", str_repeat('x', 5000)]);

it('refuses every machine path without a token', function (string $path): void {
    $this->postJson($path, [])->assertUnauthorized();
})->with([
    '/api/agent-auth', '/api/ingest/nightwatch', '/api/deployments', '/api/v1/ingest/events',
    '/api/v1/ingest/heartbeat', '/api/v1/ingest/health', '/api/v1/ingest/queues', '/api/v1/ingest/schedule',
]);

it('sends an agent with an expired session back to sign in', function (): void {
    $session = $this->machine->post('/api/agent-auth', '{}')->json('token');
    $this->travel(3601)->seconds();

    $this->machine->post('/api/ingest/nightwatch', ['records' => []], $session)
        ->assertUnauthorized()
        ->assertJson(['stop' => true, 'refresh_in' => 5]);
});

it('refuses a changed session', function (Closure $change): void {
    $session = $this->machine->post('/api/agent-auth', '{}')->json('token');

    $this->machine->post('/api/ingest/nightwatch', ['records' => []], $change($session))->assertUnauthorized();
})->with([
    'later expiry' => [fn (string $session): string => preg_replace('/^(session\.\d+)\.\d+/', '$1.99999999999', $session)],
    'other environment' => [fn (string $session): string => preg_replace('/^session\.\d+/', 'session.'.Environment::factory()->create()->id, $session)],
    'cut signature' => [fn (string $session): string => substr($session, 0, -1)],
]);

it('accepts a session only for the agent path', function (): void {
    $session = $this->machine->post('/api/agent-auth', '{}')->json('token');

    $this->machine->post('/api/v1/ingest/heartbeat', ['service' => 'api'], $session)->assertUnauthorized();
});

it('ends the token and its sessions when the token changes', function (): void {
    $session = $this->machine->post('/api/agent-auth', '{}')->json('token');
    $this->machine->environment->update(['token_hash' => Environment::hashToken('another')]);

    $this->machine->post('/api/agent-auth', '{}')->assertUnauthorized();
    $this->machine->post('/api/ingest/nightwatch', ['records' => []], $session)->assertUnauthorized();
    $this->machine->post('/api/agent-auth', '{}', 'another')->assertOk();
});

it('refuses the token of a deleted project', function (): void {
    $this->machine->post('/api/agent-auth', '{}')->assertOk();
    $this->machine->environment->project->delete();

    $this->machine->post('/api/agent-auth', '{}')->assertUnauthorized();
});

it('limits the requests of one environment and tells the agent when to return', function (): void {
    config(['monitor.ingest.requests_per_minute' => 2]);
    $other = Machine::create($this);

    $this->machine->post('/api/v1/ingest/heartbeat', ['service' => 'api'])->assertAccepted();
    $this->machine->post('/api/v1/ingest/heartbeat', ['service' => 'api'])->assertAccepted();
    $response = $this->machine->post('/api/v1/ingest/heartbeat', ['service' => 'api'])
        ->assertTooManyRequests()
        ->assertJson(['stop' => true]);

    expect((int) $response->headers->get('Retry-After'))->toBeBetween(1, 60)
        ->and($response->json('refresh_in'))->toBe((int) $response->headers->get('Retry-After'));

    $this->machine->post('/api/agent-auth', '{}')->assertOk();
    $other->post('/api/v1/ingest/heartbeat', ['service' => 'api'])->assertAccepted();
    $this->travel(61)->seconds();
    $this->machine->post('/api/v1/ingest/heartbeat', ['service' => 'api'])->assertAccepted();
});

it('remembers when the environment was heard', function (): void {
    $this->freezeSecond();
    $this->machine->post('/api/v1/ingest/heartbeat', ['service' => 'api'])->assertAccepted();

    expect($this->machine->environment->refresh()->last_event_at->equalTo(now()))->toBeTrue();
});
