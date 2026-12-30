<?php

declare(strict_types=1);

namespace App\Modules\Issues\Trackers;

use App\Core\Contracts\DescribesFields;
use App\Core\Contracts\IssueTracker;
use App\Core\Data\IssueReference;
use Illuminate\Http\Client\Response;

final readonly class GitHubIssueTracker implements DescribesFields, IssueTracker
{
    public function __construct(private TrackerClient $client) {}

    public static function key(): string
    {
        return 'github';
    }

    public static function rules(): array
    {
        return [
            'baseUrl' => ['nullable', 'url:http,https', 'max:500'],
            'repository' => ['required', 'string', 'max:200', 'regex:#^[\w.\-]+/[\w.\-]+$#'],
            'token' => ['required', 'string', 'max:500'],
            'fixRef' => ['nullable', 'string', 'max:200'],
            'fixWorkflow' => ['nullable', 'string', 'max:200', 'regex:/^[\w.\-]+$/'],
        ];
    }

    public static function fields(): array
    {
        return [
            'baseUrl' => ['type' => 'url', 'default' => GitHubApi::DEFAULT_BASE_URL],
            'token' => ['type' => 'secret'],
        ];
    }

    public function create(array $config, string $title, string $body): IssueReference
    {
        return $this->reference($this->send($config, 'POST', 'issues', ['title' => $title, 'body' => $body]));
    }

    public function comment(array $config, string $externalId, string $body): void
    {
        $this->send($config, 'POST', "issues/{$this->segment($externalId)}/comments", ['body' => $body]);
    }

    public function reopen(array $config, string $externalId): void
    {
        $this->send($config, 'PATCH', "issues/{$this->segment($externalId)}", ['state' => 'open', 'state_reason' => 'reopened']);
    }

    public function find(array $config, string $externalId): ?IssueReference
    {
        $response = $this->send($config, 'GET', "issues/{$this->segment($externalId)}", acceptedFailures: [404, 410]);

        return $response->failed() ? null : $this->reference($response);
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
            GitHubApi::repositoryUrl($config, $path),
            GitHubApi::headers($config),
            $body,
            $acceptedFailures,
        );
    }

    private function reference(Response $response): IssueReference
    {
        return new IssueReference(
            externalId: (string) $response->json('number'),
            url: WebAddress::from($response->json('html_url')),
            isOpen: $response->json('state') !== 'closed',
        );
    }

    private function segment(string $externalId): string
    {
        return rawurlencode($externalId);
    }
}
