<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\IssueTracker;
use App\Core\Data\IssueReference;
use Illuminate\Http\Client\Response;

final readonly class GitLabIssueTracker implements DescribesFields, IssueTracker
{
    public function __construct(private TrackerClient $client) {}

    public static function key(): string
    {
        return 'gitlab';
    }

    public static function rules(): array
    {
        return [
            'baseUrl' => ['required', 'url:http,https', 'max:500'],
            'project' => ['required', 'string', 'max:300', 'regex:#^[\w.\-]+(/[\w.\-]+)*$#'],
            'token' => ['required', 'string', 'max:500'],
            'fixRef' => ['nullable', 'string', 'max:200'],
            'fixTriggerToken' => ['nullable', 'string', 'max:500'],
        ];
    }

    public static function fields(): array
    {
        return [
            'token' => ['type' => 'secret'],
            'fixRef' => ['type' => 'text'],
            'fixTriggerToken' => ['type' => 'secret'],
        ];
    }

    public function create(array $config, string $title, string $body): IssueReference
    {
        return $this->reference($this->send($config, 'POST', 'issues', ['title' => $title, 'description' => $body]));
    }

    public function comment(array $config, string $externalId, string $body): void
    {
        $this->send($config, 'POST', "issues/{$this->segment($externalId)}/notes", ['body' => $body]);
    }

    public function reopen(array $config, string $externalId): void
    {
        $this->send($config, 'PUT', "issues/{$this->segment($externalId)}", ['state_event' => 'reopen']);
    }

    public function find(array $config, string $externalId): ?IssueReference
    {
        $response = $this->send($config, 'GET', "issues/{$this->segment($externalId)}", acceptedFailures: [404]);

        return $response->status() === 404 ? null : $this->reference($response);
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $body
     * @param  list<int>  $acceptedFailures
     */
    private function send(array $config, string $method, string $path, array $body = [], array $acceptedFailures = []): Response
    {
        return $this->client->send(
            $method,
            GitLabApi::projectUrl($config, $path),
            ['PRIVATE-TOKEN' => (string) $config['token']],
            $body,
            $acceptedFailures,
        );
    }

    private function reference(Response $response): IssueReference
    {
        return new IssueReference(
            externalId: (string) $response->json('iid'),
            url: WebAddress::from($response->json('web_url')),
            isOpen: $response->json('state') !== 'closed',
        );
    }

    private function segment(string $externalId): string
    {
        return rawurlencode($externalId);
    }
}
